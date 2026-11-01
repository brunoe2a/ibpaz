<?php

namespace App\Http\Controllers;

use App\Enums\CargoEclesiastico;
use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\FormaEntrada;
use App\Enums\Sexo;
use App\Enums\StatusMembro;
use App\Exceptions\AcessoAoPortalIndisponivel;
use App\Exports\MembrosExport;
use App\Http\Requests\AlterarStatusMembroRequest;
use App\Http\Requests\MembroRequest;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\PgParticipante;
use App\Models\TransferenciaSaida;
use App\Models\User;
use App\Models\Visitante;
use App\Services\AcessoAoPortal;
use App\Services\ArquivoDoSistema;
use App\Services\CadastroDeFamiliares;
use App\Services\ConverterVisitanteEmMembro;
use App\Services\Ebd\EstatisticasDaEbd;
use App\Services\GerenciarStatusDoMembro;
use App\Services\ReconhecimentoFacial;
use App\Services\VinculoDeConjuge;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class MembroController extends Controller
{
    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
        private readonly GerenciarStatusDoMembro $status,
        private readonly VinculoDeConjuge $conjuges,
        private readonly CadastroDeFamiliares $familiares,
        private readonly AcessoAoPortal $portal,
        private readonly ReconhecimentoFacial $reconhecimento,
        private readonly ConverterVisitanteEmMembro $conversao,
    ) {}

    public function index(Request $request): Response
    {
        $filtros = $this->filtrosDaListagem($request);

        $membros = $this->consultaFiltrada($request, $filtros)
            ->with('congregacao:id,nome')
            ->orderBy('nome')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Membro $membro): array => [
                'id' => $membro->id,
                'nome' => $membro->nome,
                'foto_url' => $this->arquivos->url($membro->foto),
                'celular' => $membro->celular,
                'congregacao_nome' => $membro->congregacao?->nome,
                'conjuge_nome_exibicao' => $membro->nomeDoConjuge(),
                'forma_entrada_rotulo' => $membro->forma_entrada->rotulo(),
                'forma_entrada_tom' => $membro->forma_entrada->tom(),
                'status' => $membro->status->value,
                'status_rotulo' => $membro->status->rotulo(),
                'status_tom' => $membro->status->tom(),
                'idade' => $membro->idade(),
            ]);

        return inertia('Membros/Index', [
            'membros' => $membros,
            'filtros' => $filtros,
            'congregacoes' => $this->congregacoesParaSelect(),
            'opcoes' => [
                'status' => StatusMembro::paraSelect(),
                'formas_entrada' => FormaEntrada::paraSelect(),
            ],
            'estatisticas' => $this->estatisticas($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return inertia('Membros/Form', [
            'membro' => null,
            'congregacoes' => $this->congregacoesParaSelect(),
            'congregacao_padrao' => Congregacao::sede()?->id,
            'opcoes' => $this->opcoesDaFicha($request),
            // Atalho "novo membro por transferencia" (Etapa 05) chega por aqui.
            'forma_entrada_sugerida' => $request->query('forma_entrada'),
            'visitante_origem' => $this->fichaDoVisitante($this->visitanteDoAtalho($request, $request->query('visitante'))),
        ]);
    }

    public function show(Request $request, Membro $membro): Response
    {
        $this->garantirAcesso($request, $membro);

        $membro->load([
            'congregacao:id,nome',
            'filhos',
            'conjuge:id,nome',
            'historicoStatus.registradoPor:id,name',
            'participacoesEmDepartamentos.departamento:id,nome',
            'candidaturasAoBatismo.turma:id,nome',
            'transferenciasDeSaida',
            'usuario:id,membro_id',
            'rosto:id,membro_id',
        ]);

        // Ficha completa e dado sensivel: quem abriu fica registrado.
        activity('membro')
            ->performedOn($membro)
            ->causedBy($request->user())
            ->log('Ficha completa visualizada');

        return inertia('Membros/Show', [
            'membro' => $this->fichaCompleta($membro),
            'portal' => [
                'liberado' => $membro->usuario !== null,
                'tem_email' => filled($membro->email),
            ],
            'reconhecimento' => [
                'autorizado' => $membro->consentimento_facial_em !== null,
                'autorizado_em' => $membro->consentimento_facial_em?->format('Y-m-d'),
                'adulto' => $membro->ehAdulto(),
                'preparado' => $membro->rosto !== null,
            ],
            'historico' => $membro->historicoStatus->map(fn ($linha): array => [
                'id' => $linha->id,
                'status_anterior' => $linha->status_anterior?->rotulo(),
                'status_novo' => $linha->status_novo->rotulo(),
                'status_tom' => $linha->status_novo->tom(),
                'data' => $linha->data->format('Y-m-d'),
                'motivo' => $linha->motivo,
                'registrado_por' => $linha->registradoPor?->name,
            ]),
            'departamentos' => $membro->participacoesEmDepartamentos->map(fn ($p): array => [
                'id' => $p->id,
                'departamento_id' => $p->departamento_id,
                'nome' => $p->departamento?->nome,
                'funcao' => $p->funcao,
                'data_entrada' => $p->data_entrada->format('Y-m-d'),
                'data_saida' => $p->data_saida?->format('Y-m-d'),
                'ativo' => $p->estaAtivo(),
            ]),
            // A vida da pessoa na igreja, reunida: candidatura ao batismo e
            // transferências saem das próprias tabelas, sem cópia de dado.
            'ebd' => app(EstatisticasDaEbd::class)->historicoDoMembro($membro),
            'link_gabinete' => $request->user()->can('gabinete.visualizar'),
            'pgs' => $membro->participacoesEmPg()->with('grupo:id,nome')->latest('entrada')->get()
                ->map(fn (PgParticipante $p): array => [
                    'id' => $p->id,
                    'nome' => $p->grupo?->nome,
                    'entrada' => $p->entrada->toDateString(),
                    'saida' => $p->saida?->toDateString(),
                ])->all(),
            'batismos' => $membro->candidaturasAoBatismo->map(fn (CandidatoBatismo $candidato): array => [
                'id' => $candidato->id,
                'turma_nome' => $candidato->turma?->nome,
                'status_rotulo' => $candidato->status->rotulo(),
                'status_tom' => $candidato->status->tom(),
                'batismo_data' => $candidato->batismo_data?->format('Y-m-d'),
                'batismo_local' => $candidato->batismo_local,
            ])->all(),
            'transferencias' => $membro->transferenciasDeSaida->map(fn (TransferenciaSaida $saida): array => [
                'id' => $saida->id,
                'igreja_destino' => $saida->igreja_destino,
                'cidade_destino' => $saida->cidade_destino,
                'estado_destino' => $saida->estado_destino,
                'data' => $saida->data->format('Y-m-d'),
            ])->all(),
            'opcoes' => ['status' => StatusMembro::paraSelect()],
        ]);
    }

    public function edit(Request $request, Membro $membro): Response
    {
        $this->garantirAcesso($request, $membro);
        $membro->load('filhos');

        return inertia('Membros/Form', [
            'membro' => $this->fichaCompleta($membro),
            'congregacoes' => $this->congregacoesParaSelect(),
            'congregacao_padrao' => $membro->congregacao_id,
            'opcoes' => $this->opcoesDaFicha($request, $membro),
            'forma_entrada_sugerida' => null,
            'visitante_origem' => null,
        ]);
    }

    public function store(MembroRequest $request): RedirectResponse
    {
        $dados = $request->validated();
        $filhos = $dados['filhos'] ?? [];
        // O cônjuge é gravado depois: o vínculo é recíproco e precisa do id
        // desta ficha, que só existe após o `save()`.
        $conjugeId = $dados['conjuge_membro_id'] ?? null;
        $visitante = $this->visitanteDoAtalho($request, $dados['visitante_id'] ?? null);
        $naoMembro = (bool) ($dados['conjuge_nao_membro'] ?? false);
        unset($dados['filhos'], $dados['foto'], $dados['remover_foto'], $dados['conjuge_membro_id'], $dados['conjuge_nao_membro'], $dados['visitante_id']);

        $membro = DB::transaction(function () use ($request, $dados, $filhos, $conjugeId, $naoMembro, $visitante): Membro {
            $membro = new Membro($dados);
            $membro->status = StatusMembro::Ativo;

            if ($request->hasFile('foto')) {
                $membro->foto = $this->arquivos->guardar($request->file('foto'), 'membros');
            }

            $membro->save();
            $this->sincronizarFilhos($membro, $filhos, $request->user());
            $conjugeId ??= $naoMembro ? null : $this->conjugeDigitado($membro, null, $request->user());
            $this->conjuges->sincronizar($membro, $conjugeId === null ? null : (int) $conjugeId);
            $this->status->registrarEntrada($membro, $request->user());

            if ($visitante !== null) {
                $this->conversao->concluir($visitante, $membro);
            }

            return $membro;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Membro cadastrado com sucesso.']);

        return redirect()->route('membros.show', $membro);
    }

    public function update(MembroRequest $request, Membro $membro): RedirectResponse
    {
        $this->garantirAcesso($request, $membro);

        $dados = $request->validated();
        $filhos = $dados['filhos'] ?? [];
        $conjugeId = $dados['conjuge_membro_id'] ?? null;
        $naoMembro = (bool) ($dados['conjuge_nao_membro'] ?? false);
        unset($dados['filhos'], $dados['foto'], $dados['remover_foto'], $dados['conjuge_membro_id'], $dados['conjuge_nao_membro']);

        DB::transaction(function () use ($request, $membro, $dados, $filhos, $conjugeId, $naoMembro): void {
            $nomeAnterior = $membro->conjuge_nome;
            $membro->fill($dados);

            if ($request->boolean('remover_foto')) {
                $this->arquivos->apagar($membro->foto);
                $membro->foto = null;
            }

            if ($request->hasFile('foto')) {
                $membro->foto = $this->arquivos->substituir(
                    $request->file('foto'),
                    $membro->foto,
                    'membros',
                );
            }

            if ($membro->isDirty('foto')) {
                $this->reconhecimento->descartarRosto($membro);
            }

            $membro->save();
            $this->sincronizarFilhos($membro, $filhos, $request->user());
            $conjugeId ??= $naoMembro ? null : $this->conjugeDigitado($membro, $nomeAnterior, $request->user());
            $this->conjuges->sincronizar($membro, $conjugeId === null ? null : (int) $conjugeId);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha atualizada com sucesso.']);

        return redirect()->route('membros.show', $membro);
    }

    public function liberarPortal(Request $request, Membro $membro): RedirectResponse
    {
        $this->garantirAcesso($request, $membro);

        try {
            $senha = $this->portal->liberar($membro, $request->user());
        } catch (AcessoAoPortalIndisponivel $erro) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $erro->getMessage()]);

            return back();
        }

        if ($senha === null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Portal liberado na conta que esta pessoa já usa.']);

            return back();
        }

        Inertia::flash('senha_temporaria', ['usuario' => $membro->nome, 'senha' => $senha]);

        return back();
    }

    public function alterarStatus(AlterarStatusMembroRequest $request, Membro $membro): RedirectResponse
    {
        $this->garantirAcesso($request, $membro);

        $dados = $request->validated();

        $this->status->alterar(
            $membro,
            StatusMembro::from($dados['status']),
            Carbon::parse($dados['data_mudanca']),
            $dados['motivo'] ?? null,
            $request->user(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Status atualizado e registrado no histórico.',
        ]);

        return back();
    }

    public function destroy(Request $request, Membro $membro): RedirectResponse
    {
        abort_unless($request->user()->can('membros.deletar'), 403);
        $this->garantirAcesso($request, $membro);

        $membro->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Membro removido do cadastro.']);

        return redirect()->route('membros.index');
    }

    /** Ficha impressa, fiel ao papel, com o aviso de uso exclusivo. */
    public function fichaPdf(Request $request, Membro $membro): HttpResponse
    {
        $this->garantirAcesso($request, $membro);
        $membro->load(['congregacao:id,nome', 'filhos']);

        activity('membro')
            ->performedOn($membro)
            ->causedBy($request->user())
            ->log('Ficha impressa em PDF');

        $pdf = Pdf::loadView('pdf.ficha-membro', ['membro' => $membro])
            ->setPaper('a4');

        return $pdf->download('ficha-membro-'.$membro->id.'.pdf');
    }

    /** Exporta a listagem **com os filtros aplicados** — nao a base inteira. */
    public function exportarExcel(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->can('membros.visualizar'), 403);

        $filtros = $this->filtrosDaListagem($request);
        $consulta = $this->consultaFiltrada($request, $filtros)->with('congregacao:id,nome');

        return Excel::download(new MembrosExport($consulta), 'membros-ibpaz.xlsx');
    }

    // ------------------------------------------------------------- Internos

    /**
     * @return array<string, string>
     */
    private function filtrosDaListagem(Request $request): array
    {
        return [
            'busca' => trim((string) $request->query('busca', '')),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
            'status' => (string) $request->query('status', ''),
            'forma_entrada' => (string) $request->query('forma_entrada', ''),
            'aniversariantes' => (string) $request->query('aniversariantes', ''),
        ];
    }

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<Membro>
     */
    private function consultaFiltrada(Request $request, array $filtros): Builder
    {
        return Membro::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->when($filtros['busca'] !== '', function (Builder $query) use ($filtros): void {
                $termo = '%'.$filtros['busca'].'%';
                $query->where(function (Builder $q) use ($termo): void {
                    $q->where('nome', 'like', $termo)
                        ->orWhere('celular', 'like', $termo)
                        ->orWhere('email', 'like', $termo);
                });
            })
            ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when($filtros['forma_entrada'] !== '', fn (Builder $q) => $q->where('forma_entrada', $filtros['forma_entrada']))
            ->when($filtros['aniversariantes'] === 'mes', fn (Builder $q) => $q->aniversariantesDoMes((int) now()->month));
    }

    /**
     * @return array<string, int>
     */
    private function estatisticas(Request $request): array
    {
        $base = fn (): Builder => Membro::query()->visiveisPara($request->user());
        $anoAtual = now()->year;

        return [
            'ativos' => (clone $base())->where('status', StatusMembro::Ativo)->count(),
            'batizados_no_ano' => (clone $base())
                ->where('forma_entrada', FormaEntrada::Batismo)
                ->whereYear('batismo_data', $anoAtual)
                ->count(),
            'novos_no_ano' => (clone $base())->whereYear('created_at', $anoAtual)->count(),
            'aniversariantes_do_mes' => (clone $base())->aniversariantesDoMes((int) now()->month)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opcoesDaFicha(Request $request, ?Membro $emEdicao = null): array
    {
        // Candidatos a conjuge: membros presentes que o usuario enxerga, menos
        // a propria pessoa — ninguem e conjuge de si mesmo.
        $conjuges = Membro::query()
            ->visiveisPara($request->user())
            ->presentes()
            ->when(
                $emEdicao !== null,
                fn (Builder $q) => $q->whereKeyNot($emEdicao?->getKey()),
            );

        return [
            'sexos' => Sexo::paraSelect(),
            'estados_civis' => EstadoCivil::paraSelect(),
            'escolaridades' => Escolaridade::paraSelect(),
            'formas_entrada' => FormaEntrada::paraSelect(),
            'status' => StatusMembro::paraSelect(),
            'cargos' => CargoEclesiastico::paraSelect(),
            'membros' => Membro::opcoesDeSelect($conjuges),
            'pgs' => PequenoGrupo::opcoesDaFicha($request->user()),
        ];
    }

    /** Passa pelo escopo: id de visitante de outra congregacao nao chega aqui. */
    private function visitanteDoAtalho(Request $request, mixed $id): ?Visitante
    {
        if ($id === null || $id === '') {
            return null;
        }

        $visitante = Visitante::query()->visiveisPara($request->user())->find((int) $id);

        abort_if($visitante === null || ! $visitante->podeVirarMembro(), 404);

        return $visitante;
    }

    /** @return array<string, mixed>|null */
    private function fichaDoVisitante(?Visitante $visitante): ?array
    {
        return $visitante === null ? null : [
            ...$visitante->only(['id', 'nome', 'celular', 'email', 'bairro', 'cidade', 'congregacao_id']),
            'sexo' => $visitante->sexo?->value,
            'data_nascimento' => $visitante->data_nascimento?->format('Y-m-d'),
        ];
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoesParaSelect(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    /**
     * A ficha inteira, no formato que o formulario e o perfil consomem.
     *
     * @return array<string, mixed>
     */
    private function fichaCompleta(Membro $membro): array
    {
        return [
            ...$membro->only($membro->getFillable()),
            'id' => $membro->id,
            'status' => $membro->status->value,
            'status_rotulo' => $membro->status->rotulo(),
            'status_tom' => $membro->status->tom(),
            'forma_entrada' => $membro->forma_entrada->value,
            'forma_entrada_rotulo' => $membro->forma_entrada->rotulo(),
            'cargo' => $membro->cargo?->value,
            'sexo' => $membro->sexo?->value,
            'sexo_rotulo' => $membro->sexo?->rotulo(),
            'estado_civil' => $membro->estado_civil?->value,
            'estado_civil_rotulo' => $membro->estado_civil?->rotulo(),
            'escolaridade' => $membro->escolaridade?->value,
            'conjuge_escolaridade' => $membro->conjuge_escolaridade?->value,
            'data_recebimento' => $membro->data_recebimento?->format('Y-m-d'),
            'data_nascimento' => $membro->data_nascimento?->format('Y-m-d'),
            'batismo_data' => $membro->batismo_data?->format('Y-m-d'),
            'data_casamento' => $membro->data_casamento?->format('Y-m-d'),
            'idade' => $membro->idade(),
            'foto_url' => $this->arquivos->url($membro->foto),
            'congregacao_nome' => $membro->congregacao?->nome,
            'conjuge_nome_exibicao' => $membro->nomeDoConjuge(),
            'filhos' => $membro->relationLoaded('filhos')
                ? $membro->filhos->map(fn ($filho): array => [
                    'filho_membro_id' => $filho->filho_membro_id,
                    'nome' => $filho->nome,
                    'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
                ])->all()
                : [],
        ];
    }

    /**
     * Os filhos vem do formulario como lista completa — sincronizar e
     * substituir. Nao ha id estavel do lado da tela, e um repeater com 2 filhos
     * significa exatamente 2 filhos.
     *
     * @param  array<int, array{nome: string, data_nascimento?: string|null, filho_membro_id?: int|string|null, cadastro?: array{sexo?: string|null, celular?: string|null, email?: string|null}|null}>  $filhos
     */
    private function sincronizarFilhos(Membro $membro, array $filhos, User $usuario): void
    {
        $membro->filhos()->delete();

        foreach ($filhos as $filho) {
            $fichaDoFilho = $filho['filho_membro_id'] ?? null;

            if ($fichaDoFilho === null && isset($filho['cadastro']) && $usuario->can('membros.cadastrar')) {
                $fichaDoFilho = $this->familiares->filho($membro, [
                    'nome' => $filho['nome'],
                    'data_nascimento' => $filho['data_nascimento'] ?? null,
                    'cadastro' => $filho['cadastro'],
                ], $usuario);
            }

            $membro->filhos()->create([
                'filho_membro_id' => $fichaDoFilho,
                'nome' => $filho['nome'],
                'data_nascimento' => $filho['data_nascimento'] ?? null,
            ]);
        }
    }

    /**
     * Nome digitado sem escolher ninguem na lista vira ficha vinculada.
     *
     * So quando o nome mudou: salvar uma ficha antiga, ou desfazer um vinculo,
     * nao pode criar membro a partir do texto que ja estava la. Quem so edita
     * nao cadastra ninguem: o nome fica como texto.
     */
    private function conjugeDigitado(Membro $membro, ?string $nomeAnterior, User $usuario): ?int
    {
        $nome = trim((string) $membro->conjuge_nome);

        if ($membro->estado_civil !== EstadoCivil::Casado || $nome === '' || $nome === trim((string) $nomeAnterior)
            || $usuario->cannot('membros.cadastrar')) {
            return null;
        }

        return $this->familiares->conjuge($membro, $usuario);
    }

    /**
     * Impede que alguem preso a uma congregacao abra a ficha de outra pelo id.
     *
     * O scope `visiveisPara` cuida das listagens; as rotas de detalhe recebem o
     * model direto pelo route model binding e precisam desta checagem.
     */
    private function garantirAcesso(Request $request, Membro $membro): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $membro->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
