<?php

namespace App\Http\Controllers;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\FormaEntrada;
use App\Enums\Sexo;
use App\Enums\StatusCandidato;
use App\Enums\StatusMembro;
use App\Enums\StatusTurmaBatismo;
use App\Exceptions\ConflitoDeCpf;
use App\Http\Requests\CandidatoBatismoRequest;
use App\Http\Requests\RegistrarBatismoRequest;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\TurmaBatismo;
use App\Models\Visitante;
use App\Services\RegistrarBatismo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Candidatos ao batismo — a "FICHA DE BATISMO" e o caminho ate virar membro.
 */
class BatismoController extends Controller
{
    public function __construct(
        private readonly RegistrarBatismo $registrarBatismo,
    ) {}

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
            'status' => (string) $request->query('status', ''),
            'turma_batismo_id' => (string) $request->query('turma_batismo_id', ''),
        ];

        $candidatos = CandidatoBatismo::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->with(['turma:id,nome', 'congregacao:id,nome'])
            ->when($filtros['busca'] !== '', fn ($q) => $q->where('nome', 'like', '%'.$filtros['busca'].'%'))
            ->when($filtros['status'] !== '', fn ($q) => $q->where('status', $filtros['status']))
            ->when($filtros['turma_batismo_id'] !== '', fn ($q) => $q->where('turma_batismo_id', $filtros['turma_batismo_id']))
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (CandidatoBatismo $candidato): array => [
                'id' => $candidato->id,
                'nome' => $candidato->nome,
                'celular' => $candidato->celular,
                'turma_nome' => $candidato->turma?->nome,
                'congregacao_nome' => $candidato->congregacao?->nome,
                'status' => $candidato->status->value,
                'status_rotulo' => $candidato->status->rotulo(),
                'status_tom' => $candidato->status->tom(),
                'deseja_ser_membro' => $candidato->deseja_ser_membro,
                'membro_id' => $candidato->membro_id,
                'batismo_data' => $candidato->batismo_data?->format('Y-m-d'),
            ]);

        return inertia('Batismo/Index', [
            'candidatos' => $candidatos,
            // Membros que ainda nao tem candidatura viva — o atalho "inscrever
            // membro ja cadastrado" so oferece quem pode ser inscrito.
            'membros_sem_candidatura' => Membro::opcoesDeSelect(
                Membro::query()
                    ->visiveisPara($request->user())
                    ->presentes()
                    ->whereNotIn(
                        'id',
                        CandidatoBatismo::query()->whereNotNull('membro_id')->select('membro_id'),
                    ),
            ),
            'turmas' => $this->turmasResumidas($request),
            'filtros' => $filtros,
            'congregacoes' => $this->congregacoes(),
            'opcoes' => [
                'status' => StatusCandidato::paraSelect(),
                'status_turma' => StatusTurmaBatismo::paraSelect(),
            ],
            'estatisticas' => $this->estatisticas($request),
        ]);
    }

    public function create(Request $request): Response
    {
        $membro = $this->membroDoAtalho($request);
        $visitante = $membro === null ? $this->visitanteDoAtalho($request) : null;

        return inertia('Batismo/Form', [
            // Inscrição de quem já é membro: a ficha vem preenchida do cadastro
            // dele. É o ponto todo do vínculo — a mesma pessoa não é digitada
            // duas vezes.
            'candidato' => match (true) {
                $membro !== null => $this->fichaAPartirDoMembro($membro),
                $visitante !== null => $this->fichaAPartirDoVisitante($visitante),
                default => null,
            },
            'membro_vinculado' => $membro === null ? null : [
                'id' => $membro->id,
                'nome' => $membro->nome,
            ],
            'congregacoes' => $this->congregacoes(),
            'congregacao_padrao' => ($membro ?? $visitante)->congregacao_id ?? Congregacao::sede()?->id,
            'turmas' => $this->turmasParaSelect($request),
            'opcoes' => $this->opcoesDaFicha($request),
        ]);
    }

    /**
     * Membro indicado no atalho "inscrever membro já cadastrado".
     *
     * Passa pelo mesmo recorte das listagens: ninguém inscreve alguém de outra
     * congregação escrevendo o id na URL.
     */
    private function visitanteDoAtalho(Request $request): ?Visitante
    {
        $id = $request->query('visitante_id');

        if ($id === null || $id === '') {
            return null;
        }

        $visitante = Visitante::query()->visiveisPara($request->user())->find((int) $id);

        return $visitante?->podeVirarMembro() ? $visitante : null;
    }

    /**
     * Do visitante vem o pouco que ele informou. A candidatura guarda o vinculo, e
     * `RegistrarBatismo` faz a conversao quando nasce o membro.
     *
     * @return array<string, mixed>
     */
    private function fichaAPartirDoVisitante(Visitante $visitante): array
    {
        return [
            'id' => null,
            'visitante_id' => $visitante->id,
            'congregacao_id' => $visitante->congregacao_id,
            'status' => StatusCandidato::Inscrito->value,
            'nome' => $visitante->nome,
            'sexo' => $visitante->sexo?->value,
            'data_nascimento' => $visitante->data_nascimento?->format('Y-m-d'),
            'celular' => $visitante->celular,
            'email' => $visitante->email,
            'bairro' => $visitante->bairro,
            'cidade' => $visitante->cidade,
            'deseja_ser_membro' => true,
            'filhos' => [],
        ];
    }

    private function membroDoAtalho(Request $request): ?Membro
    {
        $id = $request->query('membro_id');

        if ($id === null || $id === '') {
            return null;
        }

        return Membro::query()
            ->visiveisPara($request->user())
            ->find((int) $id);
    }

    /**
     * A ficha de batismo pré-preenchida com o cadastro do membro.
     *
     * Os campos comuns são exatamente os mesmos das duas fichas físicas — a
     * lista mora em `CamposDaFicha` justamente para não divergir aqui.
     *
     * @return array<string, mixed>
     */
    private function fichaAPartirDoMembro(Membro $membro): array
    {
        $membro->loadMissing('filhos');

        $ficha = [];

        foreach (CandidatoBatismo::camposComuns() as $campo) {
            $ficha[$campo] = $membro->{$campo};
        }

        return [
            ...$ficha,
            'id' => null,
            'membro_id' => $membro->id,
            'congregacao_id' => $membro->congregacao_id,
            'status' => StatusCandidato::Inscrito->value,
            'sexo' => $membro->sexo?->value,
            'estado_civil' => $membro->estado_civil?->value,
            'escolaridade' => $membro->escolaridade?->value,
            'conjuge_escolaridade' => $membro->conjuge_escolaridade?->value,
            'data_nascimento' => $membro->data_nascimento?->format('Y-m-d'),
            'data_casamento' => $membro->data_casamento?->format('Y-m-d'),
            'batismo_data' => null,
            // Já é membro: a pergunta "deseja se tornar membro" não se aplica.
            'deseja_ser_membro' => true,
            'filhos' => $membro->filhos->map(fn ($filho): array => [
                'nome' => $filho->nome,
                'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
            ])->all(),
        ];
    }

    public function edit(Request $request, CandidatoBatismo $candidato): Response
    {
        $this->garantirAcesso($request, $candidato);
        $candidato->load('filhos');

        $candidato->loadMissing('membro:id,nome');

        return inertia('Batismo/Form', [
            'candidato' => $this->ficha($candidato),
            'membro_vinculado' => $candidato->membro === null ? null : [
                'id' => $candidato->membro->id,
                'nome' => $candidato->membro->nome,
            ],
            'congregacoes' => $this->congregacoes(),
            'congregacao_padrao' => $candidato->congregacao_id,
            'turmas' => $this->turmasParaSelect($request),
            'opcoes' => $this->opcoesDaFicha($request),
        ]);
    }

    public function store(CandidatoBatismoRequest $request): RedirectResponse
    {
        $dados = $request->validated();
        $filhos = $dados['filhos'] ?? [];
        unset($dados['filhos']);

        DB::transaction(function () use ($dados, $filhos): void {
            $candidato = CandidatoBatismo::create($dados);
            $this->sincronizarFilhos($candidato, $filhos);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Candidato inscrito com sucesso.']);

        return redirect()->route('batismo.index');
    }

    public function update(CandidatoBatismoRequest $request, CandidatoBatismo $candidato): RedirectResponse
    {
        $this->garantirAcesso($request, $candidato);

        $dados = $request->validated();
        $filhos = $dados['filhos'] ?? [];
        unset($dados['filhos']);

        DB::transaction(function () use ($candidato, $dados, $filhos): void {
            $candidato->update($dados);
            $this->sincronizarFilhos($candidato, $filhos);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha do candidato atualizada.']);

        return redirect()->route('batismo.index');
    }

    /**
     * Registrar batismo de um candidato.
     *
     * Se ele respondeu "sim" em "deseja se tornar membro", a ficha de membro
     * nasce copiada da ficha de batismo — sem redigitacao.
     */
    public function registrar(RegistrarBatismoRequest $request, CandidatoBatismo $candidato): RedirectResponse
    {
        $this->garantirAcesso($request, $candidato);

        $dados = $request->validated();

        try {
            $membro = $this->registrarBatismo->registrar(
                $candidato,
                $dados['batismo_local'],
                Carbon::parse($dados['batismo_data']),
                $request->user(),
            );
        } catch (ConflitoDeCpf $conflito) {
            // O CPF do candidato já pertence a outra ficha de membro — estado
            // legítimo (ver comentário da migration da Task 2), não um erro de
            // sistema. Volta para a tela com a mensagem pronta em vez de 500.
            return back()->withErrors(['cpf' => $conflito->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $membro === null
                ? 'Batismo registrado. O candidato optou por não se tornar membro.'
                : "Batismo registrado e {$membro->nome} já consta como membro.",
        ]);

        return back();
    }

    public function destroy(Request $request, CandidatoBatismo $candidato): RedirectResponse
    {
        abort_unless($request->user()->can('batismo.deletar'), 403);
        $this->garantirAcesso($request, $candidato);

        $candidato->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Candidato removido.',
        ]);

        return back();
    }

    /** Ficha do candidato em PDF, com o rodape LGPD da ficha fisica. */
    public function fichaPdf(Request $request, CandidatoBatismo $candidato): HttpResponse
    {
        $this->garantirAcesso($request, $candidato);
        $candidato->load(['congregacao:id,nome', 'filhos', 'turma:id,nome']);

        activity('candidato-batismo')
            ->performedOn($candidato)
            ->causedBy($request->user())
            ->log('Ficha de batismo impressa em PDF');

        return Pdf::loadView('pdf.ficha-batismo', ['candidato' => $candidato])
            ->setPaper('a4')
            ->download('ficha-batismo-'.$candidato->id.'.pdf');
    }

    // ------------------------------------------------------------- Internos

    /**
     * @param  array<int, array{nome: string, data_nascimento?: string|null}>  $filhos
     */
    private function sincronizarFilhos(CandidatoBatismo $candidato, array $filhos): void
    {
        $candidato->filhos()->delete();

        foreach ($filhos as $filho) {
            $candidato->filhos()->create([
                'nome' => $filho['nome'],
                'data_nascimento' => $filho['data_nascimento'] ?? null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function ficha(CandidatoBatismo $candidato): array
    {
        return [
            ...$candidato->only($candidato->getFillable()),
            'id' => $candidato->id,
            'status' => $candidato->status->value,
            'sexo' => $candidato->sexo->value,
            'estado_civil' => $candidato->estado_civil?->value,
            'escolaridade' => $candidato->escolaridade?->value,
            'conjuge_escolaridade' => $candidato->conjuge_escolaridade?->value,
            'data_nascimento' => $candidato->data_nascimento?->format('Y-m-d'),
            'data_casamento' => $candidato->data_casamento?->format('Y-m-d'),
            'batismo_data' => $candidato->batismo_data?->format('Y-m-d'),
            'membro_id' => $candidato->membro_id,
            'filhos' => $candidato->relationLoaded('filhos')
                ? $candidato->filhos->map(fn ($filho): array => [
                    'nome' => $filho->nome,
                    'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
                ])->all()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opcoesDaFicha(Request $request): array
    {
        return [
            'sexos' => Sexo::paraSelect(),
            'estados_civis' => EstadoCivil::paraSelect(),
            'escolaridades' => Escolaridade::paraSelect(),
            'formas_entrada' => FormaEntrada::paraSelect(),
            'status' => StatusCandidato::paraSelect(),
            'pgs' => PequenoGrupo::opcoesDaFicha($request->user()),
            'membros' => Membro::opcoesDeSelect(
                Membro::query()->visiveisPara($request->user())->presentes(),
            ),
        ];
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function turmasParaSelect(Request $request): array
    {
        return TurmaBatismo::query()
            ->when(
                ! $request->user()->veTodasCongregacoes(),
                fn ($q) => $q->where('congregacao_id', $request->user()->congregacao_id),
            )
            ->orderByDesc('data_inicio')
            ->get(['id', 'nome'])
            ->map(fn ($turma): array => ['value' => (string) $turma->id, 'label' => $turma->nome])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function turmasResumidas(Request $request): array
    {
        return TurmaBatismo::query()
            ->when(
                ! $request->user()->veTodasCongregacoes(),
                fn ($q) => $q->where('congregacao_id', $request->user()->congregacao_id),
            )
            ->withCount('candidatos')
            ->orderByDesc('data_inicio')
            ->get()
            ->map(fn ($turma): array => [
                'id' => $turma->id,
                'nome' => $turma->nome,
                'professor' => $turma->professor,
                'data_inicio' => $turma->data_inicio?->format('Y-m-d'),
                'data_fim' => $turma->data_fim?->format('Y-m-d'),
                'status' => $turma->status->value,
                'status_rotulo' => $turma->status->rotulo(),
                'status_tom' => $turma->status->tom(),
                'candidatos_count' => $turma->candidatos_count,
            ])
            ->all();
    }

    /**
     * @return array<string, int|float|null>
     */
    private function estatisticas(Request $request): array
    {
        $base = fn () => CandidatoBatismo::query()->visiveisPara($request->user());
        $emAndamento = array_map(
            fn (StatusCandidato $status): string => $status->value,
            array_filter(StatusCandidato::cases(), fn (StatusCandidato $s): bool => $s->emAndamento()),
        );

        return [
            'ativos' => (clone $base())->whereIn('status', $emAndamento)->count(),
            'batizados_no_ano' => (clone $base())
                ->where('status', StatusCandidato::Batizado)
                ->whereYear('batismo_data', now()->year)
                ->count(),
            'viraram_membros' => (clone $base())->whereNotNull('membro_id')->count(),
            'membros_por_batismo' => Membro::query()
                ->visiveisPara($request->user())
                ->where('forma_entrada', FormaEntrada::Batismo)
                ->where('status', StatusMembro::Ativo)
                ->count(),
        ];
    }

    private function garantirAcesso(Request $request, CandidatoBatismo $candidato): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $candidato->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
