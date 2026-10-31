<?php

namespace App\Http\Controllers;

use App\Enums\CategoriaVisitante;
use App\Enums\OrigemVisitante;
use App\Enums\Sexo;
use App\Enums\SituacaoVisitante;
use App\Enums\StatusMembro;
use App\Enums\TipoAcompanhamento;
use App\Http\Requests\VisitanteRequest;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Models\Visitante;
use App\Models\VisitanteAcompanhamento;
use App\Models\VisitanteVisita;
use App\Services\AcompanharVisitante;
use App\Support\QrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VisitanteController extends Controller
{
    public function __construct(private readonly AcompanharVisitante $acompanhar) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $filtros = [
            'busca' => (string) $request->query('busca', ''),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
            'aba' => (string) $request->query('aba', 'todos'),
        ];
        $congregacaoId = $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'];

        $visitantes = Visitante::query()
            ->visiveisPara($usuario, $congregacaoId)
            ->with('congregacao:id,nome')
            ->withCount('visitas')
            ->when($filtros['busca'] !== '', function (Builder $consulta) use ($filtros): void {
                $padrao = '%'.addcslashes($filtros['busca'], '\\%_').'%';
                $consulta->where(fn (Builder $busca) => $busca
                    ->where('nome', 'like', $padrao)
                    ->orWhere('celular', 'like', $padrao));
            })
            ->when($filtros['aba'] === 'contato', fn (Builder $consulta) => $consulta->precisandoDeContato())
            ->when($filtros['aba'] === 'congregados', fn (Builder $consulta) => $consulta
                ->where('categoria', CategoriaVisitante::Congregado)
                ->where('situacao', '!=', SituacaoVisitante::Membro))
            ->orderByDesc('ultima_visita_em')
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Visitante $visitante): array => [
                'id' => $visitante->id,
                'nome' => $visitante->nome,
                'celular' => $visitante->celular,
                'congregacao_nome' => $visitante->congregacao?->nome,
                'categoria_rotulo' => $visitante->categoria->rotulo(),
                'categoria_tom' => $visitante->categoria->tom(),
                'situacao_rotulo' => $visitante->situacao->rotulo(),
                'situacao_tom' => $visitante->situacao->tom(),
                'visitas_count' => $visitante->visitas_count,
                'ultima_visita_em' => $visitante->ultima_visita_em?->format('Y-m-d'),
            ]);

        return inertia('Visitantes/Index', [
            'visitantes' => $visitantes,
            'filtros' => $filtros,
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'congregacao_padrao' => $usuario->congregacao_id ?? Congregacao::sede()?->id,
            'estatisticas' => $this->estatisticas($request, $congregacaoId),
            'link_publico' => route('visitante.formulario'),
            'qr_publico' => QrCode::svgDataUri(route('visitante.formulario')),
        ]);
    }

    public function show(Request $request, Visitante $visitante): Response
    {
        $this->garantirAcesso($request, $visitante);

        $visitante->load([
            'congregacao:id,nome',
            'convidadoPor:id,nome',
            'responsavel:id,name',
            'visitas.registradoPor:id,name',
            'acompanhamentos.autor:id,name',
        ]);

        return inertia('Visitantes/Show', [
            'visitante' => [
                ...$visitante->only([
                    'id', 'nome', 'celular', 'email', 'bairro', 'cidade', 'como_conheceu',
                    'igreja_de_origem', 'aceita_contato', 'observacoes', 'congregacao_id',
                    'convidado_por_membro_id', 'membro_id',
                ]),
                'sexo' => $visitante->sexo?->value,
                'data_nascimento' => $visitante->data_nascimento?->format('Y-m-d'),
                'primeira_visita_em' => $visitante->primeira_visita_em?->format('Y-m-d'),
                'ultima_visita_em' => $visitante->ultima_visita_em?->format('Y-m-d'),
                'ultimo_contato_em' => $visitante->ultimo_contato_em?->format('Y-m-d'),
                'congregacao_nome' => $visitante->congregacao?->nome,
                'convidado_por_nome' => $visitante->convidadoPor?->nome,
                'responsavel_nome' => $visitante->responsavel?->name,
                'origem_rotulo' => $visitante->origem->rotulo(),
                'categoria' => $visitante->categoria->value,
                'categoria_rotulo' => $visitante->categoria->rotulo(),
                'categoria_tom' => $visitante->categoria->tom(),
                'situacao' => $visitante->situacao->value,
                'situacao_rotulo' => $visitante->situacao->rotulo(),
                'situacao_tom' => $visitante->situacao->tom(),
                'pode_virar_membro' => $visitante->podeVirarMembro(),
                'sugerir_congregado' => $this->sugereCongregado($visitante),
                'sugerir_sem_retorno' => $this->sugereSemRetorno($visitante),
            ],
            'linha_do_tempo' => $this->linhaDoTempo($visitante),
            'membros' => Membro::query()
                ->where('congregacao_id', $visitante->congregacao_id)
                ->where('status', StatusMembro::Ativo)
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn (Membro $membro): array => ['value' => (string) $membro->id, 'label' => $membro->nome])
                ->all(),
            'opcoes' => [
                'sexos' => Sexo::paraSelect(),
                'tipos_contato' => TipoAcompanhamento::paraSelect(),
            ],
            'hoje' => now('America/Cuiaba')->toDateString(),
        ]);
    }

    /** Cadastro rapido da recepcao: nome e celular bastam. */
    public function store(VisitanteRequest $request): RedirectResponse
    {
        $hoje = now('America/Cuiaba')->toDateString();

        $visitante = DB::transaction(function () use ($request, $hoje): Visitante {
            $visitante = Visitante::create([
                ...$request->validated(),
                'categoria' => CategoriaVisitante::Visitante,
                'situacao' => SituacaoVisitante::Novo,
                'origem' => OrigemVisitante::Recepcao,
                'primeira_visita_em' => $hoje,
                'ultima_visita_em' => $hoje,
            ]);

            $this->acompanhar->registrarVisita($visitante, $hoje, null, $request->user());

            return $visitante;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Visitante cadastrado.']);

        return redirect()->route('visitantes.show', $visitante);
    }

    public function update(VisitanteRequest $request, Visitante $visitante): RedirectResponse
    {
        $this->garantirAcesso($request, $visitante);

        $visitante->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cadastro atualizado.']);

        return back();
    }

    public function destroy(Request $request, Visitante $visitante): RedirectResponse
    {
        $this->garantirAcesso($request, $visitante);

        $visitante->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cadastro removido.']);

        return redirect()->route('visitantes.index');
    }

    public function registrarVisita(Request $request, Visitante $visitante): RedirectResponse
    {
        $this->garantirAcesso($request, $visitante);

        $dados = $request->validate([
            'data_visita' => ['required', 'date', 'before_or_equal:today'],
            'ocasiao' => ['nullable', 'string', 'max:255'],
        ]);

        $this->acompanhar->registrarVisita($visitante, $dados['data_visita'], $dados['ocasiao'] ?? null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Visita registrada.']);

        return back();
    }

    public function registrarContato(Request $request, Visitante $visitante): RedirectResponse
    {
        $this->garantirAcesso($request, $visitante);

        $dados = $request->validate([
            'data_contato' => ['required', 'date', 'before_or_equal:today'],
            'tipo' => ['required', Rule::enum(TipoAcompanhamento::class)],
            'resultado' => ['nullable', 'string', 'max:5000'],
            'proximo_contato_em' => ['nullable', 'date', 'after_or_equal:data_contato'],
        ]);

        $this->acompanhar->registrarContato($visitante, [
            'data' => $dados['data_contato'],
            'tipo' => $dados['tipo'],
            'resultado' => $dados['resultado'] ?? null,
            'proximo_contato_em' => $dados['proximo_contato_em'] ?? null,
        ], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contato registrado.']);

        return back();
    }

    /** Virar congregado e ato de alguem: o sistema so sugere. */
    public function tornarCongregado(Request $request, Visitante $visitante): RedirectResponse
    {
        $this->garantirAcesso($request, $visitante);
        abort_unless($visitante->podeVirarMembro(), 422);

        $visitante->update([
            'categoria' => CategoriaVisitante::Congregado,
            'congregado_em' => now('America/Cuiaba')->toDateString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$visitante->nome} agora é congregado."]);

        return back();
    }

    public function marcarSemRetorno(Request $request, Visitante $visitante): RedirectResponse
    {
        $this->garantirAcesso($request, $visitante);
        abort_unless($visitante->podeVirarMembro(), 422);

        $visitante->update(['situacao' => SituacaoVisitante::SemRetorno]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marcado como sem retorno.']);

        return back();
    }

    /** Quem se inscreveu em evento nao pediu para ser acompanhado: nasce sem aceitar contato. */
    public function aPartirDeInscricao(Request $request, Evento $evento, EventoInscricao $inscricao): RedirectResponse
    {
        abort_if($inscricao->evento_id !== $evento->id, 404);
        abort_if(
            ! $request->user()->veTodasCongregacoes() && $evento->congregacao_id !== $request->user()->congregacao_id,
            403,
        );

        if ($inscricao->membro_id !== null || $inscricao->visitante_id !== null || blank($inscricao->nome_visitante)) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Esta inscrição já está ligada a um cadastro.']);

            return back();
        }

        $visitante = DB::transaction(function () use ($inscricao, $evento): Visitante {
            $celular = $inscricao->telefone_visitante ?: null;
            $existente = $celular === null ? null : Visitante::query()
                ->where('congregacao_id', $evento->congregacao_id)
                ->where('celular', $celular)
                ->first();

            $visitante = $existente ?? Visitante::create([
                'congregacao_id' => $evento->congregacao_id,
                'nome' => $inscricao->nome_visitante,
                'celular' => $celular,
                'email' => $inscricao->email,
                'categoria' => CategoriaVisitante::Visitante,
                'situacao' => SituacaoVisitante::Novo,
                'origem' => OrigemVisitante::Evento,
                'aceita_contato' => false,
                'primeira_visita_em' => $evento->data_inicio->toDateString(),
                'ultima_visita_em' => $evento->data_inicio->toDateString(),
            ]);

            $inscricao->update(['visitante_id' => $visitante->id]);

            return $visitante;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$visitante->nome} entrou em visitantes."]);

        return back();
    }

    /** Cartaz do link publico, para a recepcao e o telao. */
    public function cartaz(): HttpResponse
    {
        $url = route('visitante.formulario');

        return Pdf::loadView('pdf.cartaz-visitante', [
            'url' => $url,
            'qr' => 'data:image/png;base64,'.base64_encode(QrCode::png($url, 700)),
        ])->setPaper('a4')->stream('cartaz-visitantes.pdf');
    }

    /** @return array<string, int> */
    private function estatisticas(Request $request, ?int $congregacaoId): array
    {
        $base = fn (): Builder => Visitante::query()->visiveisPara($request->user(), $congregacaoId);
        $hoje = now('America/Cuiaba');

        return [
            'novos_no_mes' => $base()->where('primeira_visita_em', '>=', $hoje->copy()->startOfMonth()->toDateString())->count(),
            'em_acompanhamento' => $base()->where('situacao', SituacaoVisitante::EmAcompanhamento)->count(),
            'congregados' => $base()
                ->where('categoria', CategoriaVisitante::Congregado)
                ->where('situacao', '!=', SituacaoVisitante::Membro)
                ->count(),
            'viraram_membro_no_ano' => $base()
                ->where('situacao', SituacaoVisitante::Membro)
                ->where('updated_at', '>=', $hoje->copy()->startOfYear()->utc())
                ->count(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function linhaDoTempo(Visitante $visitante): array
    {
        $visitas = $visitante->visitas->map(fn (VisitanteVisita $visita): array => [
            'chave' => "visita-{$visita->id}",
            'tipo' => 'visita',
            'titulo' => 'Visita'.($visita->ocasiao ? ": {$visita->ocasiao}" : ''),
            'data' => $visita->data->format('Y-m-d'),
            'texto' => null,
            'autor' => $visita->registradoPor?->name,
            'proximo_contato_em' => null,
        ]);

        $contatos = $visitante->acompanhamentos->map(fn (VisitanteAcompanhamento $contato): array => [
            'chave' => "contato-{$contato->id}",
            'tipo' => 'contato',
            'titulo' => $contato->tipo->rotulo(),
            'data' => $contato->data->format('Y-m-d'),
            'texto' => $contato->resultado,
            'autor' => $contato->autor?->name,
            'proximo_contato_em' => $contato->proximo_contato_em?->format('Y-m-d'),
        ]);

        return array_values($visitas->concat($contatos)->sortByDesc('data')->all());
    }

    private function sugereCongregado(Visitante $visitante): bool
    {
        return $visitante->categoria === CategoriaVisitante::Visitante
            && $visitante->podeVirarMembro()
            && $visitante->visitas->count() >= (int) config('ibpaz.visitantes.visitas_para_congregado');
    }

    private function sugereSemRetorno(Visitante $visitante): bool
    {
        $limite = now('America/Cuiaba')->subDays((int) config('ibpaz.visitantes.dias_sem_retorno'));

        return $visitante->podeVirarMembro()
            && $visitante->situacao !== SituacaoVisitante::SemRetorno
            && $visitante->ultima_visita_em !== null
            && $visitante->ultima_visita_em->lt($limite);
    }

    private function garantirAcesso(Request $request, Visitante $visitante): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $visitante->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
