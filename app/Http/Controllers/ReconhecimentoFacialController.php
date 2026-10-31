<?php

namespace App\Http\Controllers;

use App\Models\Membro;
use App\Services\ReconhecimentoFacial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Prepara os membros que autorizaram o reconhecimento facial e registra esse
 * consentimento na ficha.
 *
 * O descritor sai da foto da ficha, calculado no navegador. Por isso a foto
 * passa por rota própria: vinda direto do S3, ela seria de outra origem e o
 * canvas não deixaria ler os pixels.
 */
class ReconhecimentoFacialController extends Controller
{
    public function __construct(
        private readonly ReconhecimentoFacial $reconhecimento,
    ) {}

    public function index(Request $request): Response
    {
        $membros = Membro::query()
            ->visiveisPara($request->user())
            ->whereNotNull('consentimento_facial_em')
            ->presentes()
            ->withExists('rosto')
            ->orderBy('nome')
            ->get(['id', 'nome', 'foto', 'congregacao_id']);

        $lista = [];

        foreach ($membros as $membro) {
            $lista[] = [
                'id' => $membro->id,
                'nome' => $membro->nome,
                'tem_foto' => $membro->foto !== null,
                'preparado' => (bool) $membro->getAttribute('rosto_exists'),
                'foto_url' => $membro->foto === null ? null : route('reconhecimento-facial.foto', $membro),
            ];
        }

        return Inertia::render('Albuns/Reconhecimento', ['membros' => $lista]);
    }

    public function foto(Request $request, Membro $membro): StreamedResponse
    {
        $this->garantirAcesso($request, $membro);
        abort_if($membro->consentimento_facial_em === null || $membro->foto === null, 404);

        return Storage::disk((string) config('filesystems.default'))->response($membro->foto, null, [
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }

    public function guardarRosto(Request $request, Membro $membro): JsonResponse
    {
        $this->garantirAcesso($request, $membro);
        abort_if($membro->consentimento_facial_em === null, 403);

        $tamanho = ReconhecimentoFacial::TAMANHO_DO_DESCRITOR;

        $dados = $request->validate([
            'descritor' => ['required', 'array', "size:{$tamanho}"],
            'descritor.*' => ['required', 'numeric', 'between:-2,2'],
        ]);

        $this->reconhecimento->guardarRosto($membro, array_map(floatval(...), array_values($dados['descritor'])));

        return response()->json(['preparado' => true]);
    }

    public function registrarConsentimento(Request $request, Membro $membro): RedirectResponse
    {
        $this->garantirAcesso($request, $membro);

        $dados = $request->validate(['autorizado' => ['required', 'boolean']]);

        if ($dados['autorizado']) {
            $this->reconhecimento->registrarConsentimento($membro, $request->user());
        } else {
            $this->reconhecimento->revogarConsentimento($membro, $request->user());
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $dados['autorizado']
                ? 'Consentimento registrado.'
                : 'Consentimento revogado. Os dados de reconhecimento foram apagados.',
        ]);

        return back();
    }

    private function garantirAcesso(Request $request, Membro $membro): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $membro->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
