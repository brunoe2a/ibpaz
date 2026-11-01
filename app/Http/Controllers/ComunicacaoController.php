<?php

namespace App\Http\Controllers;

use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Services\ConfiguracaoDeComunicacao;
use App\Services\RecodificadorDeImagem;
use App\Support\TextoRico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComunicacaoController extends Controller
{
    public function __construct(private readonly ConfiguracaoDeComunicacao $configuracao) {}

    public function aniversariantes(Request $request): Response
    {
        $hoje = now('America/Cuiaba');

        $membros = Membro::query()
            ->visiveisPara($request->user())
            ->where('status', StatusMembro::Ativo)
            ->aniversariantesDoMes((int) $hoje->month)
            ->get(['id', 'nome', 'email', 'data_nascimento', 'email_optout_em'])
            ->sortBy(fn (Membro $membro): int => (int) $membro->data_nascimento?->day);

        $enviados = DB::table('parabens_enviados')
            ->where('ano', $hoje->year)
            ->whereIn('membro_id', $membros->pluck('id'))
            ->pluck('enviado_em', 'membro_id');

        return inertia('Comunicacao/Aniversariantes', [
            'mes' => $hoje->translatedFormat('F'),
            'ligado' => $this->configuracao->parabens()['ligado'],
            'membros' => $membros->values()->map(fn (Membro $membro): array => [
                'id' => $membro->id,
                'nome' => $membro->nome,
                'dia' => $membro->data_nascimento?->day,
                'situacao' => match (true) {
                    $enviados->has($membro->id) => 'Enviado',
                    blank($membro->email) => 'Sem e-mail',
                    $membro->email_optout_em !== null => 'Não quer receber',
                    default => 'Aguardando',
                },
            ])->all(),
        ]);
    }

    public function configuracoes(): Response
    {
        return inertia('Comunicacao/Configuracoes', [
            'parabens' => $this->configuracao->parabens(),
            'lembretes' => $this->configuracao->lembretes(),
        ]);
    }

    public function salvarConfiguracoes(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'parabens.ligado' => ['required', 'boolean'],
            'parabens.assunto' => ['required', 'string', 'max:200'],
            'parabens.corpo' => ['required', 'string', 'max:20000'],
            'lembretes' => ['required', 'array'],
            'lembretes.*.ligado' => ['required', 'boolean'],
            'lembretes.*.antecedencia' => ['required', 'integer', 'min:0', 'max:30'],
            'lembretes.*.canais' => ['array'],
            'lembretes.*.canais.*' => [Rule::in(['portal', 'email', 'whatsapp'])],
        ]);

        $this->configuracao->salvar('parabens', [
            ...$dados['parabens'],
            'corpo' => TextoRico::limpar($dados['parabens']['corpo']) ?? '',
        ]);
        $this->configuracao->salvar('lembretes', $dados['lembretes']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configurações salvas.']);

        return back();
    }

    /**
     * Imagem do editor. Passa pelo recodificador, ganha nome aleatorio e fica numa rota
     * publica estavel: e-mail nao abre URL assinada depois que ela expira.
     */
    public function enviarImagem(Request $request, RecodificadorDeImagem $recodificador): JsonResponse
    {
        $request->validate(['imagem' => ['required', 'image', 'max:5120']]);

        $jpeg = $recodificador->recodificar($request->file('imagem')->getRealPath(), 1200, 82);

        if ($jpeg === null) {
            return response()->json(['message' => 'Não foi possível ler esta imagem.'], 422);
        }

        $nome = Str::uuid()->toString();
        Storage::put($this->caminho($nome), $jpeg['bytes']);

        return response()->json(['url' => route('comunicacao.imagem', $nome)]);
    }

    public function imagem(string $nome): StreamedResponse
    {
        abort_unless(Storage::exists($this->caminho($nome)), 404);

        return Storage::response($this->caminho($nome), headers: [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function caminho(string $nome): string
    {
        return trim((string) config('ibpaz.storage.prefixo'), '/')."/comunicacao/{$nome}.jpg";
    }
}
