<?php

namespace App\Http\Controllers;

use App\Enums\StatusMembro;
use App\Exports\ParticipantesDepartamentoExport;
use App\Http\Controllers\Site\Concerns\GestaoDoSite;
use App\Http\Requests\DepartamentoRequest;
use App\Http\Requests\ParticipanteDepartamentoRequest;
use App\Http\Requests\Site\VitrineDepartamentoRequest;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\DepartamentoParticipante;
use App\Models\Membro;
use App\Models\User;
use App\Services\ImagemDoSite;
use App\Support\Permissoes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DepartamentoController extends Controller
{
    use GestaoDoSite;

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $departamentos = Departamento::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->with(['congregacao:id,nome', 'lideres.membro:id,nome'])
            ->withCount(['participantes as participantes_ativos_count' => fn (Builder $q) => $q->whereNull('data_saida')])
            ->when($filtros['busca'] !== '', fn ($q) => $q->where('nome', 'like', '%'.$filtros['busca'].'%'))
            ->when($filtros['status'] !== '', fn ($q) => $q->where('ativo', $filtros['status'] === 'ativo'))
            ->orderBy('nome')
            ->get();

        $cards = [];

        foreach ($departamentos as $departamento) {
            $cards[] = [
                'id' => $departamento->id,
                'nome' => $departamento->nome,
                'descricao' => $departamento->descricao,
                'congregacao_id' => $departamento->congregacao_id,
                'congregacao_nome' => $departamento->congregacao?->nome,
                'ativo' => $departamento->ativo,
                'participantes_count' => $departamento->participantes_ativos_count,
                'lideres' => $this->lideresParaTela($departamento),
            ];
        }

        return inertia('Departamentos/Index', [
            'departamentos' => $cards,
            'filtros' => $filtros,
            'congregacoes' => $this->congregacoes(),
            // A lideranca e escolhida entre os membros cadastrados; a lista vai
            // com a congregacao de cada um para a tela filtrar sem outra ida ao
            // servidor quando a congregacao do departamento muda.
            'membros' => Membro::opcoesDeSelect(
                Membro::query()->visiveisPara($request->user())->presentes(),
            ),
            'estatisticas' => $this->estatisticas($request),
        ]);
    }

    public function show(Request $request, Departamento $departamento): Response
    {
        $this->garantirAcesso($request, $departamento);

        $departamento->load([
            'congregacao:id,nome',
            'lideres.membro:id,nome',
            'participantes.membro:id,nome,celular,status',
        ]);

        $participantes = $departamento->participantes
            ->sortBy(fn (DepartamentoParticipante $p): string => (string) $p->membro?->nome)
            ->values()
            ->map(fn (DepartamentoParticipante $p): array => [
                'id' => $p->id,
                'membro_id' => $p->membro_id,
                'nome' => $p->membro?->nome,
                'celular' => $p->membro?->celular,
                'funcao' => $p->funcao,
                'data_entrada' => $p->data_entrada->format('Y-m-d'),
                'data_saida' => $p->data_saida?->format('Y-m-d'),
                'ativo' => $p->estaAtivo(),
                'status_membro' => $p->membro?->status->rotulo(),
                'status_tom' => $p->membro?->status->tom(),
            ])
            ->all();

        return inertia('Departamentos/Show', [
            'departamento' => [
                'id' => $departamento->id,
                'nome' => $departamento->nome,
                'descricao' => $departamento->descricao,
                'congregacao_id' => $departamento->congregacao_id,
                'congregacao_nome' => $departamento->congregacao?->nome,
                'ativo' => $departamento->ativo,
                'lideres' => $this->lideresParaTela($departamento),
                'exibir_no_site' => $departamento->exibir_no_site,
                'site_rotulo' => $departamento->site_rotulo,
                'site_publico' => $departamento->site_publico,
                'site_lema' => $departamento->site_lema,
                'site_horario' => $departamento->site_horario,
                'site_descricao' => $departamento->site_descricao,
                'site_ordem' => $departamento->site_ordem,
                'site_imagem_url' => app(ImagemDoSite::class)->url($departamento->site_imagem),
            ],
            'participantes' => $participantes,
            'membros' => $this->membrosParaSelect($departamento),
            'congregacoes' => $this->congregacoes(),
            'pode_gerenciar' => $this->podeGerenciar($request, $departamento),
        ]);
    }

    public function store(DepartamentoRequest $request): RedirectResponse
    {
        $departamento = DB::transaction(function () use ($request): Departamento {
            $departamento = Departamento::create($request->safe()->only([
                'congregacao_id', 'nome', 'descricao', 'ativo',
            ]));

            $this->sincronizarLideres($departamento, $request->lideres());

            return $departamento;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Departamento criado.']);

        return redirect()->route('departamentos.show', $departamento);
    }

    public function update(DepartamentoRequest $request, Departamento $departamento): RedirectResponse
    {
        $this->garantirAcesso($request, $departamento);
        abort_unless($this->podeGerenciar($request, $departamento), 403);

        DB::transaction(function () use ($request, $departamento): void {
            $departamento->update($request->safe()->only([
                'congregacao_id', 'nome', 'descricao', 'ativo',
            ]));

            $this->sincronizarLideres($departamento, $request->lideres());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Departamento atualizado.']);

        return back();
    }

    /**
     * Vitrine do departamento no site: texto, imagem e cargo de cada lider.
     * Exige `site.editar` (na rota e no request) e o alcance da congregacao do
     * departamento. O lider do departamento, sem `site.*`, nao publica no site.
     */
    public function atualizarVitrine(VitrineDepartamentoRequest $request, Departamento $departamento): RedirectResponse
    {
        $this->garantirAcesso($request, $departamento);

        $nova = $request->file('site_imagem');
        $anterior = $departamento->site_imagem;

        // Grava a imagem nova antes (e a anterior so sai depois que o banco aceitou).
        $imagem = $nova instanceof UploadedFile
            ? $this->trocarImagem($nova, null, 'site_imagem')
            : ($request->boolean('remover_imagem') ? null : $anterior);

        DB::transaction(function () use ($request, $departamento, $imagem): void {
            $departamento->forceFill([...$request->dadosDaVitrine(), 'site_imagem' => $imagem])->save();

            foreach ((array) $request->validated('lideres', []) as $lider) {
                $registro = $departamento->lideres()->whereKey($lider['id'])->first();
                $cargo = trim((string) ($lider['cargo'] ?? '')) ?: null;

                if ($registro === null || $registro->cargo === $cargo) {
                    continue;
                }

                $registro->update(['cargo' => $cargo]);

                // O cargo vive em `departamento_lideres`, que nao tem log proprio:
                // a mudanca entra no log do departamento.
                activity('departamento')
                    ->performedOn($departamento)
                    ->causedBy($request->user())
                    ->withProperties([
                        'attributes' => ['lider_id' => $registro->id, 'cargo' => $cargo],
                        'old' => ['lider_id' => $registro->id, 'cargo' => $registro->getOriginal('cargo')],
                    ])
                    ->log('cargo do líder alterado');
            }
        });

        if ($imagem !== $anterior) {
            app(ImagemDoSite::class)->apagar($anterior);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vitrine do site atualizada.']);

        return back();
    }

    public function destroy(Request $request, Departamento $departamento): RedirectResponse
    {
        abort_unless($request->user()->can('departamentos.deletar'), 403);
        $this->garantirAcesso($request, $departamento);

        // Departamento com histórico de participantes é inativado, não apagado:
        // apagá-lo levaria junto a passagem de cada membro por ele.
        if ($departamento->participantes()->exists()) {
            $departamento->update(['ativo' => false]);

            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'O departamento tem histórico de participantes e foi inativado em vez de excluído.',
            ]);

            return back();
        }

        $departamento->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Departamento removido.']);

        return redirect()->route('departamentos.index');
    }

    // ------------------------------------------------------- Participantes

    public function adicionarParticipante(
        ParticipanteDepartamentoRequest $request,
        Departamento $departamento,
    ): RedirectResponse {
        $this->garantirAcesso($request, $departamento);
        abort_unless($this->podeGerenciar($request, $departamento), 403);

        $dados = $request->validated();

        $jaParticipa = $departamento->participantesAtivos()
            ->where('membro_id', $dados['membro_id'])
            ->exists();

        if ($jaParticipa) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Este membro já participa do departamento.',
            ]);

            return back();
        }

        $departamento->participantes()->create($dados);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Participante adicionado.',
        ]);

        return back();
    }

    /**
     * Saída do participante — preenche `data_saida`, nunca apaga o vínculo.
     */
    public function registrarSaida(
        Request $request,
        Departamento $departamento,
        DepartamentoParticipante $participante,
    ): RedirectResponse {
        $this->garantirAcesso($request, $departamento);
        abort_unless($this->podeGerenciar($request, $departamento), 403);
        abort_if($participante->departamento_id !== $departamento->id, 404);

        $dados = $request->validate([
            'data_saida' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$participante->data_entrada->toDateString()],
        ], [
            'data_saida.after_or_equal' => 'A saída não pode ser anterior à entrada.',
            'data_saida.before_or_equal' => 'A saída não pode ser no futuro.',
        ], ['data_saida' => 'data de saída']);

        $participante->update(['data_saida' => $dados['data_saida']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Saída registrada. O histórico foi preservado.',
        ]);

        return back();
    }

    public function exportarParticipantes(Request $request, Departamento $departamento): BinaryFileResponse
    {
        $this->garantirAcesso($request, $departamento);
        abort_unless($request->user()->can('departamentos.visualizar'), 403);

        $nomeArquivo = 'participantes-'.str($departamento->nome)->slug().'.xlsx';

        return Excel::download(new ParticipantesDepartamentoExport($departamento), $nomeArquivo);
    }

    // ------------------------------------------------------------- Internos

    /**
     * @return array<int, array{id: int, nome: string, membro_id: int|null, cargo: string|null}>
     */
    private function lideresParaTela(Departamento $departamento): array
    {
        $lideres = [];

        foreach ($departamento->lideres as $lider) {
            $lideres[] = [
                'id' => $lider->id,
                'nome' => $lider->nome(),
                'membro_id' => $lider->membro_id,
                'cargo' => $lider->cargo,
            ];
        }

        return $lideres;
    }

    /**
     * A lista e recriada a cada edicao; o cargo da vitrine (que o formulario
     * de departamento nao conhece) volta para quem continua na lideranca.
     *
     * @param  array<int, array{membro_id: int|null, lider_nome_livre: string|null}>  $lideres
     */
    private function sincronizarLideres(Departamento $departamento, array $lideres): void
    {
        $cargos = [];

        foreach ($departamento->lideres as $anterior) {
            $cargos[$anterior->membro_id !== null ? 'm'.$anterior->membro_id : 'n'.$anterior->lider_nome_livre] = $anterior->cargo;
        }

        $departamento->lideres()->delete();

        foreach ($lideres as $lider) {
            $chave = $lider['membro_id'] !== null ? 'm'.$lider['membro_id'] : 'n'.$lider['lider_nome_livre'];

            $departamento->lideres()->create([...$lider, 'cargo' => $cargos[$chave] ?? null]);
        }
    }

    /**
     * @return array<string, int>
     */
    private function estatisticas(Request $request): array
    {
        $departamentos = Departamento::query()->visiveisPara($request->user());

        $participantesDistintos = DepartamentoParticipante::query()
            ->ativos()
            ->whereIn('departamento_id', (clone $departamentos)->select('id'))
            ->distinct()
            ->count('membro_id');

        $membrosAtivos = Membro::query()
            ->visiveisPara($request->user())
            ->where('status', StatusMembro::Ativo);

        $semDepartamento = (clone $membrosAtivos)
            ->whereNotIn(
                'id',
                DepartamentoParticipante::query()->ativos()->select('membro_id'),
            )
            ->count();

        return [
            'ativos' => (clone $departamentos)->where('ativo', true)->count(),
            'total' => (clone $departamentos)->count(),
            'participantes_distintos' => $participantesDistintos,
            'membros_sem_departamento' => $semDepartamento,
        ];
    }

    /**
     * Membros que podem entrar neste departamento: os da mesma congregação que
     * ainda estão na igreja.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function membrosParaSelect(Departamento $departamento): array
    {
        return Membro::opcoesDeSelect(
            Membro::query()
                ->where('congregacao_id', $departamento->congregacao_id)
                ->presentes(),
        );
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    /**
     * O papel `lider-departamento` só mexe nos departamentos que lidera.
     *
     * Os demais papéis obedecem apenas à permissão `departamentos.editar`.
     */
    private function podeGerenciar(Request $request, Departamento $departamento): bool
    {
        $usuario = $request->user();

        if (! $usuario->can('departamentos.editar')) {
            return false;
        }

        if (! $usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO)) {
            return true;
        }

        return $departamento->eLideradoPeloMembro($this->membroDoUsuario($usuario->id));
    }

    /**
     * Membro correspondente ao usuário logado.
     *
     * O vínculo é pelo e-mail: o sistema não guarda `membro_id` em `users`, e
     * criar essa coluna agora mudaria a Etapa 02 sem necessidade — quem entra
     * como líder foi cadastrado com o mesmo e-mail da ficha.
     */
    private function membroDoUsuario(int $usuarioId): ?int
    {
        $email = User::query()->whereKey($usuarioId)->value('email');

        if ($email === null) {
            return null;
        }

        return Membro::query()->where('email', $email)->value('id');
    }

    private function garantirAcesso(Request $request, Departamento $departamento): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $departamento->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
