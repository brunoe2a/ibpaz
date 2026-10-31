<?php

namespace App\Http\Controllers;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusVinculoFoto;
use App\Http\Requests\AlbumRequest;
use App\Http\Requests\RostosDaFotoRequest;
use App\Models\Album;
use App\Models\AlbumFoto;
use App\Models\AlbumFotoMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\FotosDoAlbum;
use App\Services\ReconhecimentoFacial;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Galeria de fotos, do lado da equipe.
 *
 * O envio é por `fetch`, uma foto de cada vez, com resposta JSON: a tela precisa
 * saber o que aconteceu com cada foto, e um POST do Inertia recarregaria a
 * página no meio da fila.
 */
class AlbumController extends Controller
{
    public function __construct(
        private readonly FotosDoAlbum $fotos,
        private readonly ReconhecimentoFacial $reconhecimento,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $busca = trim((string) $request->query('busca', ''));

        $albuns = Album::query()
            ->visiveisPara($usuario, $request->integer('congregacao_id') ?: null)
            ->with(['congregacao:id,nome', 'evento:id,nome'])
            ->withCount('fotos')
            ->withMin('fotos', 'id')
            ->when($busca !== '', fn ($consulta) => $consulta->where('titulo', 'like', "%{$busca}%"))
            ->orderByRaw('data IS NULL')
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Album $album): array => [
                ...$this->resumo($album),
                'total_fotos' => $album->fotos_count,
                'congregacao_nome' => $album->congregacao?->nome,
                'evento_nome' => $album->evento?->nome,
            ]);

        return Inertia::render('Albuns/Index', [
            'albuns' => $albuns,
            'filtros' => ['busca' => $busca],
            'congregacoes' => $this->congregacoes(),
            'url_galeria_publica' => route('galeria.index'),
        ]);
    }

    public function store(AlbumRequest $request): RedirectResponse
    {
        $album = Album::query()->create($request->dadosDoAlbum());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Álbum criado.']);

        return redirect()->route('albuns.show', $album);
    }

    public function show(Request $request, Album $album): Response
    {
        $this->garantirAcesso($request, $album);

        $album->loadCount('fotos')->loadMin('fotos', 'id')->load('evento:id,nome');

        $fotos = $album->fotos()
            ->with(['vinculos' => fn ($vinculos) => $vinculos
                ->where('status', '!=', StatusVinculoFoto::Recusado->value)
                ->with('membro:id,nome'),
            ])
            ->paginate(48)
            ->through(fn (AlbumFoto $foto): array => $this->fotoParaTela($album, $foto));

        return Inertia::render('Albuns/Show', [
            'album' => [
                ...$this->resumo($album),
                'congregacao_id' => $album->congregacao_id,
                'descricao' => $album->descricao,
                'capa_foto_id' => $album->capa_foto_id,
                'total_fotos' => $album->fotos_count,
                'evento' => $album->evento === null ? null : [
                    'id' => $album->evento->id,
                    'nome' => $album->evento->nome,
                ],
            ],
            'fotos' => $fotos,
            // A fila de análise precisa de todas, e a página só traz 48.
            'fotos_sem_analise' => $this->arquivosSemAnalise($album),
            'sugestoes_pendentes' => $this->sugestoesPendentes($album),
            'membros_com_rosto' => $this->membrosComRosto($album),
            'membros' => Membro::opcoesDeSelect(
                Membro::query()->where('congregacao_id', $album->congregacao_id)->presentes(),
            ),
            'congregacoes' => $this->congregacoes(),
        ]);
    }

    public function update(AlbumRequest $request, Album $album): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        $album->update($request->dadosDoAlbum());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Álbum atualizado.']);

        return back();
    }

    public function destroy(Request $request, Album $album): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        $this->fotos->apagarDoAlbum($album);
        $album->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Álbum removido.']);

        return redirect()->route('albuns.index');
    }

    public function enviarFoto(Request $request, Album $album): JsonResponse
    {
        $this->garantirAcesso($request, $album);

        $request->validate([
            'foto' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ]);

        $foto = $this->fotos->guardar($album, $request->file('foto'), $request->user());

        if ($foto === null) {
            return response()->json(['message' => 'Não foi possível abrir esta foto.'], 422);
        }

        return response()->json([
            'id' => $foto->id,
            'url' => route('albuns.fotos.arquivo', [$album, $foto, 'grande']),
        ], 201);
    }

    public function arquivo(Request $request, Album $album, AlbumFoto $foto, string $tamanho): StreamedResponse
    {
        $this->garantirAcesso($request, $album);

        return $this->fotos->responder($foto, $tamanho, false);
    }

    public function definirCapa(Request $request, Album $album, AlbumFoto $foto): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        $album->update(['capa_foto_id' => $foto->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Capa do álbum definida.']);

        return back();
    }

    public function removerFoto(Request $request, Album $album, AlbumFoto $foto): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        if ($album->capa_foto_id === $foto->id) {
            $album->update(['capa_foto_id' => null]);
        }

        $this->fotos->apagar($foto);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto removida.']);

        return back();
    }

    public function analisarRostos(RostosDaFotoRequest $request, Album $album, AlbumFoto $foto): JsonResponse
    {
        $this->garantirAcesso($request, $album);

        return response()->json([
            'sugestoes' => $this->reconhecimento->analisar($foto, $request->rostos()),
        ]);
    }

    public function marcarMembro(Request $request, Album $album, AlbumFoto $foto): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        $dados = $request->validate([
            'membro_id' => [
                'required', 'integer',
                new PertenceAMesmaCongregacao('membros', $album->congregacao_id, 'Este membro é de outra congregação.'),
            ],
        ]);

        AlbumFotoMembro::query()->updateOrCreate(
            ['album_foto_id' => $foto->id, 'membro_id' => (int) $dados['membro_id']],
            [
                'origem' => OrigemVinculoFoto::Manual,
                'status' => StatusVinculoFoto::Confirmado,
                'distancia' => null,
                'caixa' => null,
                'revisado_por' => $request->user()->id,
                'revisado_em' => now(),
            ],
        );

        return back();
    }

    public function revisarVinculo(Request $request, Album $album, AlbumFoto $foto, AlbumFotoMembro $vinculo): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        $dados = $request->validate([
            'status' => ['required', Rule::in([StatusVinculoFoto::Confirmado->value, StatusVinculoFoto::Recusado->value])],
        ]);

        $vinculo->update([
            'status' => $dados['status'],
            'revisado_por' => $request->user()->id,
            'revisado_em' => now(),
        ]);

        return back();
    }

    public function confirmarSugestoes(Request $request, Album $album): RedirectResponse
    {
        $this->garantirAcesso($request, $album);

        $total = AlbumFotoMembro::query()
            ->where('status', StatusVinculoFoto::Sugerido->value)
            ->whereIn('album_foto_id', $album->fotos()->select('id'))
            ->update([
                'status' => StatusVinculoFoto::Confirmado->value,
                'revisado_por' => $request->user()->id,
                'revisado_em' => now(),
            ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$total} marcação(ões) confirmada(s)."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function resumo(Album $album): array
    {
        $capa = $album->idDaCapa();

        return [
            'id' => $album->id,
            'titulo' => $album->titulo,
            'data' => $album->data?->format('Y-m-d'),
            'publico' => $album->publico,
            'url_publica' => $album->publico ? route('galeria.album', $album->slug) : null,
            'capa_url' => $capa === null ? null : route('albuns.fotos.arquivo', [$album->id, $capa, 'miniatura']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fotoParaTela(Album $album, AlbumFoto $foto): array
    {
        return [
            'id' => $foto->id,
            'miniatura_url' => route('albuns.fotos.arquivo', [$album, $foto, 'miniatura']),
            'grande_url' => route('albuns.fotos.arquivo', [$album, $foto, 'grande']),
            'largura' => $foto->largura,
            'altura' => $foto->altura,
            'analisada' => $foto->analisada_em !== null,
            'vinculos' => $foto->vinculos->map(fn (AlbumFotoMembro $vinculo): array => [
                'id' => $vinculo->id,
                'membro_id' => $vinculo->membro_id,
                'nome' => $vinculo->membro?->nome,
                'status' => $vinculo->status->value,
                'status_rotulo' => $vinculo->status->rotulo(),
                'status_tom' => $vinculo->status->tom(),
                'origem' => $vinculo->origem->value,
                'caixa' => $vinculo->caixa,
            ])->all(),
        ];
    }

    /**
     * @return list<array{id: int, url: string}>
     */
    private function arquivosSemAnalise(Album $album): array
    {
        $lista = [];

        foreach ($album->fotos()->whereNull('analisada_em')->pluck('id') as $id) {
            $lista[] = ['id' => $id, 'url' => route('albuns.fotos.arquivo', [$album->id, $id, 'grande'])];
        }

        return $lista;
    }

    private function sugestoesPendentes(Album $album): int
    {
        return AlbumFotoMembro::query()
            ->where('status', StatusVinculoFoto::Sugerido->value)
            ->whereIn('album_foto_id', $album->fotos()->select('id'))
            ->count();
    }

    /** Sem ninguém preparado, não adianta a tela gastar tempo procurando rostos. */
    private function membrosComRosto(Album $album): int
    {
        return $this->reconhecimento->rostosComparaveis($album->congregacao_id)->count();
    }

    /**
     * @return Collection<int, Congregacao>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    private function garantirAcesso(Request $request, Album $album): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $album->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
