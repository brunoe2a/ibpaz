<?php

namespace App\Http\Controllers\Ebd;

use App\Exports\TabelaExport;
use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\Crianca;
use App\Models\Departamento;
use App\Models\EbdAula;
use App\Models\EbdClasse;
use App\Models\EbdClasseProfessor;
use App\Models\EbdMatricula;
use App\Models\EbdPeriodo;
use App\Models\EbdPresenca;
use App\Models\Membro;
use App\Models\User;
use App\Models\Visitante;
use App\Rules\CongregacaoPermitida;
use App\Rules\PertenceAMesmaCongregacao;
use App\Services\Ebd\EscolaDominical;
use App\Services\Ebd\EstatisticasDaEbd;
use App\Services\PublicoDaComunicacao;
use App\Support\Permissoes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EbdController extends Controller
{
    public function __construct(
        private readonly EscolaDominical $ebd,
        private readonly EstatisticasDaEbd $estatisticas,
        private readonly PublicoDaComunicacao $publico,
    ) {}

    public function index(Request $request): Response
    {
        $this->garantirLider($request);
        $usuario = $request->user();
        $congregacao = $this->congregacaoDaTela($request);
        $hoje = now('America/Cuiaba');
        $ativo = EbdPeriodo::query()->where('congregacao_id', $congregacao)->where('status', 'ativo')->first();
        $ultimoDomingo = EbdAula::query()->whereIn('classe_id', EbdClasse::query()->where('congregacao_id', $congregacao)->select('id'))->max('data');
        $data = (string) $request->query('data', $ultimoDomingo === null ? $hoje->toDateString() : substr((string) $ultimoDomingo, 0, 10));
        $quadro = $congregacao === null ? [] : $this->estatisticas->quadro($congregacao, $data);
        $classes = EbdClasse::query()->where('congregacao_id', $congregacao)->orderBy('ordem')->orderBy('nome')->get();
        $periodos = EbdPeriodo::query()->where('congregacao_id', $congregacao)->orderBy('inicio')->get();

        return inertia('Ebd/Index', [
            'congregacao_id' => $congregacao,
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'periodo' => $ativo?->only(['id', 'nome']),
            'data' => $data,
            'quadro' => $quadro,
            'estatisticas' => [
                'matriculados' => $ativo === null ? 0 : EbdMatricula::query()->where('periodo_id', $ativo->id)->where('status', 'ativa')->count(),
                'presentes' => array_sum(array_column($quadro, 'presentes')),
                'frequencia' => $ativo === null ? null : $this->estatisticas->frequenciaDoPeriodo($ativo),
                'classes' => $classes->where('ativa', true)->count(),
            ],
            'grafico' => [
                'rotulos' => array_values($periodos->pluck('nome')->all()),
                'valores' => array_values($periodos->map(fn (EbdPeriodo $p): float => $this->estatisticas->frequenciaDoPeriodo($p) ?? 0.0)->all()),
            ],
            'comparacao' => $ativo === null ? [] : array_values($classes->map(fn (EbdClasse $c): array => [
                'classe' => $c->nome,
                'frequencia' => $this->estatisticas->frequenciaDoPeriodo($ativo, $c->id),
            ])->all()),
            'classes' => array_values($classes->map(fn (EbdClasse $c): array => $c->only(['id', 'nome', 'idade_minima', 'idade_maxima', 'ordem', 'ativa', 'setor_id', 'congregacao_id']))->all()),
        ]);
    }

    public function guardarClasse(Request $request): RedirectResponse
    {
        $this->garantirLider($request);
        EbdClasse::create($this->validarClasse($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Classe criada.']);

        return back();
    }

    public function atualizarClasse(Request $request, EbdClasse $classe): RedirectResponse
    {
        $this->garantirClasse($request, $classe);
        $classe->update($this->validarClasse($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Classe atualizada.']);

        return back();
    }

    public function periodos(Request $request): Response
    {
        $this->garantirLider($request);
        $congregacao = $this->congregacaoDaTela($request);

        return inertia('Ebd/Periodos', [
            'congregacao_id' => $congregacao,
            'periodos' => EbdPeriodo::query()->where('congregacao_id', $congregacao)->orderByDesc('inicio')->get()
                ->map(fn (EbdPeriodo $p): array => [
                    ...$p->only(['id', 'nome', 'status']),
                    'inicio' => $p->inicio->toDateString(),
                    'fim' => $p->fim->toDateString(),
                    'status_rotulo' => EbdPeriodo::ROTULOS_STATUS[$p->status],
                ])->all(),
        ]);
    }

    public function guardarPeriodo(Request $request): RedirectResponse
    {
        $this->garantirLider($request);

        EbdPeriodo::create($request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date', 'after:inicio'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Período criado.']);

        return back();
    }

    public function mudarPeriodo(Request $request, EbdPeriodo $periodo): RedirectResponse
    {
        $this->garantirPeriodo($request, $periodo);

        $dados = $request->validate(['status' => ['required', Rule::in(['ativo', 'encerrado'])]]);

        if ($dados['status'] === 'ativo') {
            $this->ebd->ativar($periodo);
        } else {
            $periodo->update(['status' => 'encerrado']);
        }

        return back();
    }

    public function classe(Request $request, EbdClasse $classe): Response
    {
        $this->garantirClasse($request, $classe);
        $periodo = $this->periodoDaTela($request, $classe);

        $matriculas = $periodo === null ? collect() : EbdMatricula::query()
            ->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)
            ->with(['membro:id,nome', 'visitante:id,nome', 'crianca:id,nome', 'presencas:id,matricula_id,status'])
            ->get()
            ->sortBy(fn (EbdMatricula $m): string => (string) $m->pessoaNome());

        return inertia('Ebd/Classe', [
            'classe' => $classe->only(['id', 'nome', 'congregacao_id']),
            'periodo' => $periodo?->only(['id', 'nome', 'status']),
            'periodos' => EbdPeriodo::query()->where('congregacao_id', $classe->congregacao_id)->orderByDesc('inicio')->get(['id', 'nome'])
                ->map(fn (EbdPeriodo $p): array => ['value' => (string) $p->id, 'label' => $p->nome])->all(),
            'alunos' => array_values($matriculas->map(fn (EbdMatricula $m): array => [
                'id' => $m->id,
                'nome' => $m->pessoaNome(),
                'status' => $m->status,
                'status_rotulo' => EbdMatricula::ROTULOS_STATUS[$m->status],
                'percentual' => $m->percentual(),
            ])->all()),
            'professores' => $periodo === null ? [] : EbdClasseProfessor::query()->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)
                ->with('membro:id,nome')->get()
                ->map(fn (EbdClasseProfessor $p): array => ['id' => $p->id, 'nome' => $p->membro?->nome, 'papel' => $p->papel])->all(),
            'aulas' => $periodo === null ? [] : EbdAula::query()->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)
                ->withCount(['presencas as presentes' => fn ($q) => $q->where('status', 'presente')])->orderByDesc('data')->get()
                ->map(fn (EbdAula $a): array => [
                    ...$a->only(['id', 'licao_numero', 'tema', 'oferta']),
                    'data' => $a->data->toDateString(),
                    'presentes' => (int) $a->getAttribute('presentes'),
                ])->all(),
            'frequencia' => $periodo === null ? null : $this->estatisticas->frequenciaDoPeriodo($periodo, $classe->id),
            'precisam_de_contato' => $periodo === null ? [] : array_values($this->ebd->precisamDeContato($classe->id, $periodo->id)
                ->map(fn (EbdMatricula $m): ?string => $m->pessoaNome())->all()),
            'outras_classes' => EbdClasse::query()->where('congregacao_id', $classe->congregacao_id)->whereKeyNot($classe->id)->where('ativa', true)->orderBy('ordem')->get()
                ->map(fn (EbdClasse $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all(),
            'membros' => Membro::query()->where('congregacao_id', $classe->congregacao_id)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Membro $m): array => ['value' => (string) $m->id, 'label' => $m->nome])->all(),
            'criancas' => Crianca::query()->where('congregacao_id', $classe->congregacao_id)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn (Crianca $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all(),
        ]);
    }

    public function matricular(Request $request, EbdClasse $classe): RedirectResponse
    {
        $this->garantirClasse($request, $classe);

        $dados = $request->validate([
            'periodo_id' => ['required', 'integer'],
            'tipo' => ['required', Rule::in(['membro', 'visitante', 'crianca'])],
            'pessoa_id' => ['required', 'integer'],
            'data_matricula' => ['nullable', 'date'],
        ]);

        $periodo = $this->periodoDaClasse($classe, (int) $dados['periodo_id']);
        $this->ebd->garantirEscrita($periodo, $request->user());
        abort_unless($this->pessoaDaCongregacao($dados['tipo'], (int) $dados['pessoa_id'], $classe->congregacao_id), 404);

        $this->ebd->matricular($classe, $periodo, $dados['tipo'], (int) $dados['pessoa_id'], $dados['data_matricula'] ?? now('America/Cuiaba')->toDateString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aluno matriculado.']);

        return back();
    }

    public function transferir(Request $request, EbdClasse $classe, EbdMatricula $matricula): RedirectResponse
    {
        $this->garantirMatricula($request, $classe, $matricula);

        $dados = $request->validate(['classe_id' => ['required', 'integer', new PertenceAMesmaCongregacao('ebd_classes', $classe->congregacao_id)]]);

        $destino = EbdClasse::query()->whereKey($dados['classe_id'])->sole();
        $this->ebd->transferir($matricula, $destino, now('America/Cuiaba')->toDateString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aluno transferido.']);

        return back();
    }

    public function desistir(Request $request, EbdClasse $classe, EbdMatricula $matricula): RedirectResponse
    {
        $this->garantirMatricula($request, $classe, $matricula);
        $this->ebd->encerrarMatricula($matricula, 'desistente');

        return back();
    }

    public function guardarProfessor(Request $request, EbdClasse $classe): RedirectResponse
    {
        $this->garantirClasse($request, $classe);

        $dados = $request->validate([
            'periodo_id' => ['required', 'integer'],
            'membro_id' => ['required', 'integer', new PertenceAMesmaCongregacao('membros', $classe->congregacao_id)],
            'papel' => ['required', Rule::in(['titular', 'auxiliar'])],
        ]);

        $periodo = $this->periodoDaClasse($classe, (int) $dados['periodo_id']);
        $this->ebd->garantirEscrita($periodo, $request->user());

        EbdClasseProfessor::query()->firstOrCreate(
            ['classe_id' => $classe->id, 'periodo_id' => $periodo->id, 'membro_id' => $dados['membro_id']],
            ['papel' => $dados['papel']],
        );

        return back();
    }

    public function removerProfessor(Request $request, EbdClasse $classe, EbdClasseProfessor $professor): RedirectResponse
    {
        $this->garantirClasse($request, $classe);
        abort_if($professor->classe_id !== $classe->id, 404);

        $professor->delete();

        return back();
    }

    /** Grade aula por aluno, como no batismo. */
    public function chamada(Request $request, EbdClasse $classe): Response
    {
        $this->garantirClasse($request, $classe);
        $periodo = $this->periodoDaTela($request, $classe);
        abort_if($periodo === null, 404);

        $aulas = EbdAula::query()->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)->with('presencas:id,aula_id,matricula_id,status')->orderBy('data')->get();
        $matriculas = EbdMatricula::query()->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)->where('status', 'ativa')
            ->with(['membro:id,nome', 'visitante:id,nome', 'crianca:id,nome'])->get()
            ->sortBy(fn (EbdMatricula $m): string => (string) $m->pessoaNome());

        return inertia('Ebd/Chamada', [
            'classe' => $classe->only(['id', 'nome']),
            'periodo' => $periodo->only(['id', 'nome', 'status']),
            'aulas' => $aulas->map(fn (EbdAula $a): array => [
                ...$a->only(['id', 'licao_numero', 'tema']),
                'data' => $a->data->toDateString(),
                'presencas' => $a->presencas->mapWithKeys(fn (EbdPresenca $p): array => [$p->matricula_id => $p->status])->all(),
            ])->all(),
            'alunos' => array_values($matriculas->map(fn (EbdMatricula $m): array => [
                'id' => $m->id,
                'nome' => $m->pessoaNome(),
                'desde' => $m->data->toDateString(),
            ])->all()),
        ]);
    }

    public function guardarAula(Request $request, EbdClasse $classe): RedirectResponse
    {
        $this->garantirClasse($request, $classe);

        $dados = $this->validarAula($request);
        $periodo = $this->periodoDaClasse($classe, (int) $request->validate(['periodo_id' => ['required', 'integer']])['periodo_id']);
        $this->ebd->garantirEscrita($periodo, $request->user());

        $this->gravarAula($classe, $periodo, $dados, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aula registrada.']);

        return back();
    }

    public function registrarChamada(Request $request, EbdClasse $classe, EbdAula $aula): RedirectResponse
    {
        $this->garantirClasse($request, $classe);
        abort_if($aula->classe_id !== $classe->id, 404);

        $periodo = EbdPeriodo::query()->whereKey($aula->periodo_id)->sole();
        $this->ebd->garantirEscrita($periodo, $request->user());

        $dados = $request->validate(['presencas' => ['present', 'array'], 'presencas.*' => [Rule::in(EbdPresenca::STATUS)]]);
        $this->ebd->registrarChamada($aula, $dados['presencas']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chamada registrada.']);

        return back();
    }

    public function promocao(Request $request, EbdPeriodo $periodo): Response
    {
        $this->garantirPeriodo($request, $periodo);

        $anterior = EbdPeriodo::query()->where('congregacao_id', $periodo->congregacao_id)
            ->where('inicio', '<', $periodo->inicio->toDateString())->orderByDesc('inicio')->first();

        return inertia('Ebd/Promocao', [
            'periodo' => $periodo->only(['id', 'nome']),
            'anterior' => $anterior?->only(['id', 'nome']),
            'alunos' => $anterior === null ? [] : $this->ebd->previaDaPromocao($periodo, $anterior),
            'classes' => EbdClasse::query()->where('congregacao_id', $periodo->congregacao_id)->where('ativa', true)->orderBy('ordem')->get()
                ->map(fn (EbdClasse $c): array => ['value' => (string) $c->id, 'label' => $c->nome])->all(),
        ]);
    }

    public function promover(Request $request, EbdPeriodo $periodo): RedirectResponse
    {
        $this->garantirPeriodo($request, $periodo);
        $this->ebd->garantirEscrita($periodo, $request->user());

        $dados = $request->validate([
            'anterior_id' => ['required', 'integer'],
            'destinos' => ['required', 'array'],
            'destinos.*' => ['nullable', 'integer'],
        ]);

        $anterior = EbdPeriodo::query()->where('congregacao_id', $periodo->congregacao_id)->whereKey($dados['anterior_id'])->firstOrFail();
        $criadas = $this->ebd->promover($periodo, $anterior, $dados['destinos']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$criadas} matrícula(s) criada(s)."]);

        return redirect()->route('ebd.index');
    }

    public function enviarOferta(Request $request): RedirectResponse
    {
        $this->garantirLider($request);

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'data_aula' => ['required', 'date'],
        ]);

        $contagem = $this->ebd->enviarOferta((int) $dados['congregacao_id'], $dados['data_aula'], $request->user());

        Inertia::flash('toast', $contagem === null
            ? ['type' => 'info', 'message' => 'Não há oferta nova neste domingo.']
            : ['type' => 'success', 'message' => 'Oferta enviada para a contagem da tesouraria.']);

        return back();
    }

    public function caderneta(Request $request, EbdClasse $classe): HttpResponse
    {
        $this->garantirClasse($request, $classe);
        $periodo = $this->periodoDaTela($request, $classe);
        abort_if($periodo === null, 404);

        $linhas = array_values(EbdMatricula::query()->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)
            ->with(['membro:id,nome', 'visitante:id,nome', 'crianca:id,nome', 'presencas:id,matricula_id,status'])->get()
            ->sortBy(fn (EbdMatricula $m): string => (string) $m->pessoaNome())
            ->map(fn (EbdMatricula $m): array => [
                (string) $m->pessoaNome(),
                EbdMatricula::ROTULOS_STATUS[$m->status],
                (string) $m->presencas->where('status', 'presente')->count(),
                (string) $m->presencas->where('status', 'falta')->count(),
                $m->percentual() === null ? 'Sem aula' : $m->percentual().'%',
            ])->all());

        return $this->pdf("Caderneta: {$classe->nome}", $periodo->nome, ['Aluno', 'Situação', 'Presenças', 'Faltas', 'Frequência'], $linhas, 'caderneta');
    }

    public function quadroPdf(Request $request): HttpResponse
    {
        $this->garantirLider($request);
        $congregacao = $this->congregacaoDaTela($request);
        abort_if($congregacao === null, 404);
        $data = (string) $request->query('data', now('America/Cuiaba')->toDateString());

        $linhas = array_map(fn (array $l): array => [
            $l['classe'], (string) $l['matriculados'], (string) $l['presentes'], (string) $l['visitantes'], (string) $l['biblias'],
            (string) $l['revistas'], 'R$ '.number_format($l['oferta'], 2, ',', '.'),
        ], $this->estatisticas->quadro($congregacao, $data));

        return $this->pdf('Quadro do domingo', date('d/m/Y', (int) strtotime($data)), ['Classe', 'Matriculados', 'Presentes', 'Visitantes', 'Bíblias', 'Revistas', 'Oferta'], $linhas, 'quadro-ebd');
    }

    public function relatorioPeriodo(Request $request, EbdPeriodo $periodo): HttpResponse
    {
        $this->garantirPeriodo($request, $periodo);

        $linhas = array_values(EbdClasse::query()->where('congregacao_id', $periodo->congregacao_id)->orderBy('ordem')->get()
            ->map(function (EbdClasse $c) use ($periodo): array {
                $frequencia = $this->estatisticas->frequenciaDoPeriodo($periodo, $c->id);

                return [
                    $c->nome,
                    (string) EbdMatricula::query()->where('classe_id', $c->id)->where('periodo_id', $periodo->id)->count(),
                    (string) EbdAula::query()->where('classe_id', $c->id)->where('periodo_id', $periodo->id)->count(),
                    $frequencia === null ? 'Sem aula' : "{$frequencia}%",
                ];
            })->all());

        return $this->pdf('Relatório do período', $periodo->nome, ['Classe', 'Matrículas', 'Aulas', 'Frequência'], $linhas, 'periodo-ebd');
    }

    /** Sem dado sensivel: nome, situacao e frequencia. */
    public function alunosExcel(Request $request, EbdClasse $classe): BinaryFileResponse
    {
        $this->garantirClasse($request, $classe);
        $periodo = $this->periodoDaTela($request, $classe);
        abort_if($periodo === null, 404);

        $linhas = array_values(EbdMatricula::query()->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)
            ->with(['membro:id,nome', 'visitante:id,nome', 'crianca:id,nome', 'presencas:id,matricula_id,status'])->get()
            ->map(fn (EbdMatricula $m): array => [(string) $m->pessoaNome(), EbdMatricula::ROTULOS_STATUS[$m->status], (string) ($m->percentual() ?? '')])->all());

        return Excel::download(new TabelaExport(['Aluno', 'Situação', 'Frequência'], $linhas), 'alunos-ebd.xlsx');
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public static function gravarAula(EbdClasse $classe, EbdPeriodo $periodo, array $dados, User $usuario): EbdAula
    {
        $aula = EbdAula::query()->where('classe_id', $classe->id)->whereDate('data', $dados['data_aula'])->first();

        // Oferta ja mandada para a tesouraria nao muda por aqui.
        if ($aula?->contagem_id !== null) {
            unset($dados['oferta']);
        }

        $campos = [...array_diff_key($dados, ['data_aula' => true]), 'registrada_por' => $usuario->id];

        if ($aula !== null) {
            $aula->update($campos);

            return $aula;
        }

        return EbdAula::create([...$campos, 'classe_id' => $classe->id, 'periodo_id' => $periodo->id, 'data' => $dados['data_aula']]);
    }

    /** @return array<string, mixed> */
    public static function validarAula(Request $request): array
    {
        return $request->validate([
            'data_aula' => ['required', 'date'],
            'licao_numero' => ['nullable', 'integer', 'min:1', 'max:999'],
            'tema' => ['nullable', 'string', 'max:255'],
            'visitantes_qtd' => ['nullable', 'integer', 'min:0'],
            'biblias_qtd' => ['nullable', 'integer', 'min:0'],
            'revistas_qtd' => ['nullable', 'integer', 'min:0'],
            'oferta' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /**
     * @param  list<string>  $colunas
     * @param  list<list<string>>  $linhas
     */
    private function pdf(string $titulo, string $subtitulo, array $colunas, array $linhas, string $arquivo): HttpResponse
    {
        return Pdf::loadView('pdf.relatorio', [
            'titulo' => $titulo, 'subtitulo' => $subtitulo, 'colunas' => $colunas, 'linhas' => $linhas, 'totais' => null,
            'congregacaoNome' => 'IBPaz', 'avisoLgpd' => true,
        ])->setPaper('a4', count($colunas) > 5 ? 'landscape' : 'portrait')->download("{$arquivo}.pdf");
    }

    /** @return array<string, mixed> */
    private function validarClasse(Request $request): array
    {
        return $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            'nome' => ['required', 'string', 'max:255'],
            'idade_minima' => ['nullable', 'integer', 'min:0', 'max:120'],
            'idade_maxima' => ['nullable', 'integer', 'min:0', 'max:120', 'gte:idade_minima'],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'ativa' => ['boolean'],
        ]);
    }

    private function pessoaDaCongregacao(string $tipo, int $id, int $congregacaoId): bool
    {
        $modelo = ['membro' => Membro::class, 'visitante' => Visitante::class, 'crianca' => Crianca::class][$tipo];

        return $modelo::query()->whereKey($id)->where('congregacao_id', $congregacaoId)->exists();
    }

    private function periodoDaTela(Request $request, EbdClasse $classe): ?EbdPeriodo
    {
        $consulta = EbdPeriodo::query()->where('congregacao_id', $classe->congregacao_id);

        return $request->filled('periodo_id')
            ? $consulta->whereKey($request->integer('periodo_id'))->first()
            : ($consulta->clone()->where('status', 'ativo')->first() ?? $consulta->latest('inicio')->first());
    }

    private function periodoDaClasse(EbdClasse $classe, int $id): EbdPeriodo
    {
        return EbdPeriodo::query()->where('congregacao_id', $classe->congregacao_id)->whereKey($id)->firstOrFail();
    }

    private function congregacaoDaTela(Request $request): ?int
    {
        $usuario = $request->user();

        return $usuario->veTodasCongregacoes()
            ? ($request->integer('congregacao_id') ?: Congregacao::sede()?->id)
            : $usuario->congregacao_id;
    }

    /** Lider so entra se for do departamento EBD: a permissao vem do papel, o recorte daqui. */
    private function garantirLider(Request $request): void
    {
        $usuario = $request->user();

        if ($usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO) && ! $usuario->hasAnyRole([Permissoes::PAPEL_ADMINISTRADOR, Permissoes::PAPEL_PASTOR, Permissoes::PAPEL_SECRETARIA])) {
            $dele = Departamento::query()->whereIn('id', $this->publico->departamentosDoLider($usuario))->where('nome', 'EBD')->exists();

            abort_unless($dele, 403);
        }
    }

    private function garantirClasse(Request $request, EbdClasse $classe): void
    {
        $this->garantirLider($request);
        abort_unless(EbdClasse::query()->visiveisPara($request->user())->whereKey($classe->id)->exists(), 403);
    }

    private function garantirPeriodo(Request $request, EbdPeriodo $periodo): void
    {
        $this->garantirLider($request);
        abort_unless(EbdPeriodo::query()->visiveisPara($request->user())->whereKey($periodo->id)->exists(), 403);
    }

    private function garantirMatricula(Request $request, EbdClasse $classe, EbdMatricula $matricula): void
    {
        $this->garantirClasse($request, $classe);
        abort_if($matricula->classe_id !== $classe->id, 404);
        $this->ebd->garantirEscrita(EbdPeriodo::query()->whereKey($matricula->periodo_id)->sole(), $request->user());
    }
}
