<?php

namespace App\Http\Controllers;

use App\Enums\CategoriaMovimentoEvento;
use App\Enums\PublicoDoEvento;
use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Enums\StatusPagamento;
use App\Enums\TipoMovimentoEvento;
use App\Exceptions\FalhaNoGateway;
use App\Exports\InscritosEventoExport;
use App\Http\Requests\EventoRequest;
use App\Mail\InscricaoNoEvento;
use App\Models\Album;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Evento;
use App\Models\EventoCantinaItem;
use App\Models\EventoCardapio;
use App\Models\EventoCompra;
use App\Models\EventoEquipe;
use App\Models\EventoInscricao;
use App\Models\EventoMovimento;
use App\Models\EventoPresenca;
use App\Models\Membro;
use App\Services\CredencialDoEvento;
use App\Services\FinanceiroDoEvento;
use App\Services\MercadoPagoCliente;
use App\Support\Permissoes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Eventos completos: inscricoes, presenca, financeiro, cardapio, compras,
 * cantina e equipes.
 */
class EventoController extends Controller
{
    public function __construct(
        private readonly FinanceiroDoEvento $financeiro,
        private readonly MercadoPagoCliente $mercadoPago,
        private readonly CredencialDoEvento $credencial,
    ) {}

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
            'status' => (string) $request->query('status', ''),
            'ano' => (string) $request->query('ano', (string) now()->year),
        ];

        $eventos = Evento::query()
            ->visiveisPara(
                $request->user(),
                $filtros['congregacao_id'] === '' ? null : (int) $filtros['congregacao_id'],
            )
            ->with(['departamento:id,nome', 'congregacao:id,nome'])
            ->withCount([
                'inscricoes as inscritos_count' => fn (Builder $q) => $q->where('status', '!=', StatusInscricao::Cancelada->value),
            ])
            ->when($filtros['busca'] !== '', fn ($q) => $q->where('nome', 'like', '%'.$filtros['busca'].'%'))
            ->when($filtros['status'] !== '', fn ($q) => $q->where('status', $filtros['status']))
            ->when($filtros['ano'] !== '', fn ($q) => $q->whereYear('data_inicio', $filtros['ano']))
            ->orderByDesc('data_inicio')
            ->get();

        $lista = [];

        foreach ($eventos as $evento) {
            $lista[] = [
                'id' => $evento->id,
                'nome' => $evento->nome,
                'local' => $evento->local,
                'departamento_nome' => $evento->departamento?->nome,
                'congregacao_nome' => $evento->congregacao?->nome,
                'data_inicio' => $evento->data_inicio->format('Y-m-d'),
                'data_fim' => $evento->data_fim->format('Y-m-d'),
                'status' => $evento->status->value,
                'status_rotulo' => $evento->status->rotulo(),
                'status_tom' => $evento->status->tom(),
                'valor_inscricao' => $evento->valor_inscricao,
                'vagas' => $evento->vagas,
                'inscritos_count' => $evento->inscritos_count,
                'saldo' => $evento->saldo(),
            ];
        }

        return inertia('Eventos/Index', [
            'eventos' => $lista,
            'filtros' => $filtros,
            'congregacoes' => $this->congregacoes(),
            'departamentos' => $this->departamentosParaSelect($request),
            'opcoes' => ['status' => StatusEvento::paraSelect()],
            'estatisticas' => $this->estatisticas($request, $filtros['ano']),
        ]);
    }

    public function show(Request $request, Evento $evento): Response
    {
        $this->garantirAcesso($request, $evento);

        $evento->load([
            'congregacao:id,nome',
            'departamento:id,nome',
            'inscricoes.membro:id,nome,celular,email',
            'inscricoes.pagamento',
            'inscricoes.pagamentos',
            'presencas.inscricao.membro:id,nome',
            'movimentos.registradoPor:id,name',
            'cardapios',
            'compras',
            'cantinaItens',
            'equipes.membros:id,nome',
        ]);

        return inertia('Eventos/Show', [
            'evento' => $this->cabecalho($evento),
            'inscricoes' => $this->inscricoesParaTela($evento),
            'presencas' => $this->presencasParaTela($evento),
            'financeiro' => [
                'resumo' => $this->financeiro->resumo($evento),
                'movimentos' => $this->movimentosParaTela($evento),
            ],
            'cardapios' => $evento->cardapios->map(fn (EventoCardapio $c): array => [
                'id' => $c->id,
                'data' => $c->data?->format('Y-m-d'),
                'refeicao' => $c->refeicao,
                'descricao' => $c->descricao,
            ])->all(),
            'compras' => $this->comprasParaTela($evento),
            'cantina' => $this->cantinaParaTela($evento),
            'equipes' => $this->equipesParaTela($evento),
            'membros' => $this->membrosParaSelect($evento),
            'congregacoes' => $this->congregacoes(),
            'departamentos' => $this->departamentosParaSelect($request),
            'opcoes' => [
                'status' => StatusEvento::paraSelect(),
                'status_inscricao' => StatusInscricao::paraSelect(),
                'publicos' => PublicoDoEvento::paraSelect(),
                'tipos_movimento' => TipoMovimentoEvento::paraSelect(),
                'categorias_movimento' => CategoriaMovimentoEvento::paraSelectManual(),
            ],
            'pode_lancar' => $this->podeLancar($request, $evento),
            'pode_reenviar' => $request->user()->can('eventos.editar'),
            'album' => $this->albumParaTela($evento),
        ]);
    }

    /** Um álbum por evento: abrir de novo leva ao que já existe. */
    public function abrirAlbum(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirAcesso($request, $evento);

        $album = Album::query()->firstOrCreate(
            ['evento_id' => $evento->id],
            [
                'congregacao_id' => $evento->congregacao_id,
                'titulo' => $evento->nome,
                'data' => $evento->data_inicio,
            ],
        );

        return redirect()->route('albuns.show', $album);
    }

    public function store(EventoRequest $request): RedirectResponse
    {
        $evento = Evento::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Evento criado.']);

        return redirect()->route('eventos.show', $evento);
    }

    public function update(EventoRequest $request, Evento $evento): RedirectResponse
    {
        $this->garantirAcesso($request, $evento);
        $evento->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Evento atualizado.']);

        return back();
    }

    public function destroy(Request $request, Evento $evento): RedirectResponse
    {
        abort_unless($request->user()->can('eventos.deletar'), 403);
        $this->garantirAcesso($request, $evento);

        $evento->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Evento removido.']);

        return redirect()->route('eventos.index');
    }

    // ---------------------------------------------------- Aba: inscrições

    public function atualizarInscricaoPublica(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'inscricao_publica' => ['required', 'boolean'],
            'publico_inscricao' => ['required', Rule::enum(PublicoDoEvento::class)],
        ]);

        if ($dados['inscricao_publica'] && $evento->cobraInscricao() && ! $this->mercadoPago->configurado()) {
            return back()->withErrors([
                'inscricao_publica' => 'Evento pago precisa das credenciais do Mercado Pago antes de abrir o link.',
            ]);
        }

        $evento->update($dados);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inscrição pública atualizada.']);

        return back();
    }

    public function guardarInscricao(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'membro_id' => ['nullable', 'integer', 'exists:membros,id'],
            'nome_visitante' => ['nullable', 'string', 'max:255'],
            'telefone_visitante' => ['nullable', 'string', 'max:20'],
            'data_inscricao' => ['required', 'date'],
            'valor_pago' => ['required', 'numeric', 'min:0'],
            'forma_pagamento' => ['nullable', 'string', 'max:30'],
            'status' => ['required', Rule::enum(StatusInscricao::class)],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ], [], ['data_inscricao' => 'data da inscrição', 'valor_pago' => 'valor pago']);

        if (($dados['membro_id'] ?? null) === null && trim((string) ($dados['nome_visitante'] ?? '')) === '') {
            return back()->withErrors([
                'membro_id' => 'Escolha um membro ou informe o nome do visitante.',
            ]);
        }

        if (! $evento->status->aceitaInscricoes()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Este evento não está aceitando inscrições.',
            ]);

            return back();
        }

        if (! $evento->temVagaDisponivel()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'As vagas deste evento acabaram.',
            ]);

            return back();
        }

        DB::transaction(function () use ($request, $evento, $dados): void {
            $inscricao = $evento->inscricoes()->create($dados);
            // Inscrição paga vira entrada no financeiro do evento.
            $this->financeiro->sincronizarInscricao($inscricao, $request->user());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inscrição registrada.']);

        return back();
    }

    /**
     * Cancelar inscrição confirmada estorna o valor no financeiro.
     */
    public function cancelarInscricao(Request $request, Evento $evento, EventoInscricao $inscricao): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($inscricao->evento_id !== $evento->id, 404);

        if ($inscricao->status === StatusInscricao::Cancelada) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Esta inscrição já está cancelada.',
            ]);

            return back();
        }

        if (! $this->desfazerCobranca($inscricao)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'O Mercado Pago não aceitou o estorno. A inscrição continua ativa; tente de novo ou estorne pelo painel deles.',
            ]);

            return back();
        }

        $tinhaPagamento = (float) $inscricao->valor_pago > 0;

        DB::transaction(function () use ($request, $inscricao, $tinhaPagamento): void {
            // A entrada original **fica** e o estorno é uma saída nova: o
            // dinheiro entrou de verdade e depois saiu de verdade, e o relatório
            // precisa contar as duas coisas. Apagar a entrada esconderia
            // movimento de caixa que existiu.
            if ($tinhaPagamento) {
                $this->financeiro->estornarInscricao($inscricao, $request->user());
            }

            $inscricao->update(['status' => StatusInscricao::Cancelada]);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $tinhaPagamento
                ? 'Inscrição cancelada e valor estornado no financeiro.'
                : 'Inscrição cancelada.',
        ]);

        return back();
    }

    /**
     * O e-mail pode ser corrigido aqui, porque "não recebi" costuma ser endereço
     * digitado errado. Inscrição lançada pela secretaria não tem link: ganha um
     * agora, senão o e-mail não teria para onde apontar.
     */
    public function reenviarCredencial(Request $request, Evento $evento, EventoInscricao $inscricao): RedirectResponse
    {
        $this->garantirAcesso($request, $evento);
        abort_if($inscricao->evento_id !== $evento->id, 404);

        $dados = $request->validate(
            ['email' => ['required', 'email:rfc', 'max:255']],
            [],
            ['email' => 'e-mail'],
        );

        if ($inscricao->status !== StatusInscricao::Confirmada) {
            return back()->withErrors(['email' => 'Só inscrição confirmada tem credencial.']);
        }

        $inscricao->update([
            'email' => $dados['email'],
            'token' => $inscricao->token ?? Str::random(48),
        ]);

        Mail::to($dados['email'])->queue(new InscricaoNoEvento($inscricao));

        activity('evento')
            ->performedOn($inscricao)
            ->causedBy($request->user())
            ->log('Credencial reenviada por e-mail');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Credencial reenviada para '.$dados['email'].'.']);

        return back();
    }

    /**
     * Pagamento confirmado volta para a pessoa antes de a inscrição cair: sem
     * isso, o financeiro registraria um estorno que não aconteceu. Cobrança em
     * aberto só é fechada, e se o cancelamento falhar um pagamento tardio cai
     * em revisão.
     */
    private function desfazerCobranca(EventoInscricao $inscricao): bool
    {
        $pagamento = $inscricao->pagamento;

        if ($pagamento === null || $pagamento->gateway_id === null) {
            $pagamento?->update(['status' => StatusPagamento::Cancelado]);

            return true;
        }

        try {
            if ($pagamento->status === StatusPagamento::Pago) {
                $this->mercadoPago->estornarOrdem($pagamento->gateway_id);
                $pagamento->update(['status' => StatusPagamento::Estornado]);
            } elseif ($pagamento->status->emAberto()) {
                $this->mercadoPago->cancelarOrdem($pagamento->gateway_id);
                $pagamento->update(['status' => StatusPagamento::Cancelado]);
            }
        } catch (FalhaNoGateway $erro) {
            report($erro);

            if ($pagamento->status === StatusPagamento::Pago) {
                return false;
            }

            $pagamento->update(['status' => StatusPagamento::Cancelado]);
        }

        return true;
    }

    // ------------------------------------------------------ Aba: presença

    /** Gera a lista de presença de um dia a partir das inscrições confirmadas. */
    public function gerarListaDePresenca(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'data_presenca' => ['required', 'date'],
        ], [], ['data_presenca' => 'data']);

        $confirmadas = $evento->inscricoes()
            ->where('status', StatusInscricao::Confirmada)
            ->pluck('id');

        $data = Carbon::parse($dados['data_presenca'])->toDateString();

        DB::transaction(function () use ($evento, $data, $confirmadas): void {
            foreach ($confirmadas as $inscricaoId) {
                // `firstOrCreate` com a data crua não serve: o cast `date` grava
                // "2026-08-13 00:00:00" e a busca por "2026-08-13" não casa —
                // gerar a lista duas vezes duplicaria todo mundo. `whereDate`
                // compara só a parte da data.
                $jaExiste = EventoPresenca::query()
                    ->where('evento_id', $evento->getKey())
                    ->where('evento_inscricao_id', $inscricaoId)
                    ->whereDate('data', $data)
                    ->exists();

                if ($jaExiste) {
                    continue;
                }

                EventoPresenca::create([
                    'evento_id' => $evento->getKey(),
                    'evento_inscricao_id' => $inscricaoId,
                    'data' => $data,
                    'presente' => false,
                ]);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $confirmadas->count().' nome(s) na lista de presença.',
        ]);

        return back();
    }

    public function registrarPresencas(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'presencas' => ['array'],
            'presencas.*' => ['boolean'],
        ]);

        $marcadas = $dados['presencas'] ?? [];

        DB::transaction(function () use ($evento, $marcadas): void {
            foreach ($evento->presencas()->pluck('id') as $presencaId) {
                EventoPresenca::whereKey($presencaId)->update([
                    'presente' => (bool) ($marcadas[$presencaId] ?? false),
                ]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presenças registradas.']);

        return back();
    }

    public function adicionarPresencaAvulsa(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'nome_avulso' => ['required', 'string', 'max:255'],
            'data_presenca' => ['required', 'date'],
        ], [], ['nome_avulso' => 'nome', 'data_presenca' => 'data']);

        $evento->presencas()->create([
            'nome_avulso' => $dados['nome_avulso'],
            'data' => $dados['data_presenca'],
            'presente' => true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presença avulsa adicionada.']);

        return back();
    }

    // ---------------------------------------------------- Aba: financeiro

    public function guardarMovimento(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'tipo' => ['required', Rule::enum(TipoMovimentoEvento::class)],
            'categoria' => ['required', Rule::enum(CategoriaMovimentoEvento::class)],
            'descricao' => ['required', 'string', 'max:255'],
            'valor' => ['required', 'numeric', 'min:0.01'],
            'data_movimento' => ['required', 'date'],
        ], [], ['data_movimento' => 'data']);

        // Categorias automáticas não entram à mão — o valor entraria duas vezes.
        if (CategoriaMovimentoEvento::from($dados['categoria'])->geradaPeloSistema()) {
            return back()->withErrors([
                'categoria' => 'Esta categoria é lançada automaticamente pelas abas de inscrições, compras e cantina.',
            ]);
        }

        $this->financeiro->registrarManual($evento, [
            'tipo' => $dados['tipo'],
            'categoria' => $dados['categoria'],
            'descricao' => $dados['descricao'],
            'valor' => $dados['valor'],
            'data' => $dados['data_movimento'],
        ], $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento registrado.']);

        return back();
    }

    public function removerMovimento(Request $request, Evento $evento, EventoMovimento $movimento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($movimento->evento_id !== $evento->id, 404);

        if ($movimento->origem_id !== null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Este lançamento veio de outra aba — desfaça a inscrição, a compra ou a venda de origem.',
            ]);

            return back();
        }

        $this->financeiro->removerManual($movimento, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lançamento removido.']);

        return back();
    }

    // ------------------------------------------------------ Aba: cardápio

    public function guardarCardapio(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'data_cardapio' => ['nullable', 'date'],
            'refeicao' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:2000'],
        ], [], ['data_cardapio' => 'data', 'refeicao' => 'refeição']);

        $evento->cardapios()->create([
            'data' => $dados['data_cardapio'] ?? null,
            'refeicao' => $dados['refeicao'],
            'descricao' => $dados['descricao'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cardápio adicionado.']);

        return back();
    }

    public function removerCardapio(Request $request, Evento $evento, EventoCardapio $cardapio): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($cardapio->evento_id !== $evento->id, 404);

        $cardapio->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cardápio removido.']);

        return back();
    }

    // ------------------------------------------------------- Aba: compras

    public function guardarCompra(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $this->validarCompra($request);

        DB::transaction(function () use ($request, $evento, $dados): void {
            $compra = $evento->compras()->create($dados);
            $this->financeiro->sincronizarCompra($compra, $request->user());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item adicionado à lista.']);

        return back();
    }

    public function atualizarCompra(Request $request, Evento $evento, EventoCompra $compra): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($compra->evento_id !== $evento->id, 404);

        $dados = $this->validarCompra($request);

        DB::transaction(function () use ($request, $compra, $dados): void {
            $compra->update($dados);
            // Marcar como comprado com valor pago vira saída no financeiro.
            $this->financeiro->sincronizarCompra($compra->fresh(), $request->user());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item atualizado.']);

        return back();
    }

    public function removerCompra(Request $request, Evento $evento, EventoCompra $compra): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($compra->evento_id !== $evento->id, 404);

        DB::transaction(function () use ($compra): void {
            $compra->movimentos()->delete();
            $compra->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item removido.']);

        return back();
    }

    // ------------------------------------------------------- Aba: cantina

    public function guardarCantina(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'produto' => ['required', 'string', 'max:255'],
            'preco_venda' => ['required', 'numeric', 'min:0'],
            'quantidade_vendida' => ['required', 'integer', 'min:0'],
        ], [], ['preco_venda' => 'preço de venda', 'quantidade_vendida' => 'quantidade vendida']);

        DB::transaction(function () use ($request, $evento, $dados): void {
            $item = $evento->cantinaItens()->create($dados);
            $this->financeiro->sincronizarCantina($item, $request->user());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto registrado.']);

        return back();
    }

    public function atualizarCantina(Request $request, Evento $evento, EventoCantinaItem $item): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($item->evento_id !== $evento->id, 404);

        $dados = $request->validate([
            'produto' => ['required', 'string', 'max:255'],
            'preco_venda' => ['required', 'numeric', 'min:0'],
            'quantidade_vendida' => ['required', 'integer', 'min:0'],
        ], [], ['preco_venda' => 'preço de venda', 'quantidade_vendida' => 'quantidade vendida']);

        DB::transaction(function () use ($request, $item, $dados): void {
            $item->update($dados);
            $this->financeiro->sincronizarCantina($item->fresh(), $request->user());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto atualizado.']);

        return back();
    }

    public function removerCantina(Request $request, Evento $evento, EventoCantinaItem $item): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($item->evento_id !== $evento->id, 404);

        DB::transaction(function () use ($item): void {
            $item->movimentos()->delete();
            $item->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto removido.']);

        return back();
    }

    // ------------------------------------------------------- Aba: equipes

    public function guardarEquipe(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);

        $dados = $request->validate([
            'area' => ['required', 'string', 'max:255'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'membros' => ['array', 'max:60'],
            'membros.*' => ['integer', 'exists:membros,id'],
        ], [], ['area' => 'área']);

        DB::transaction(function () use ($evento, $dados): void {
            $equipe = $evento->equipes()->create([
                'area' => $dados['area'],
                'observacoes' => $dados['observacoes'] ?? null,
            ]);

            $equipe->membros()->sync($dados['membros'] ?? []);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Equipe criada.']);

        return back();
    }

    public function atualizarEquipe(Request $request, Evento $evento, EventoEquipe $equipe): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($equipe->evento_id !== $evento->id, 404);

        $dados = $request->validate([
            'area' => ['required', 'string', 'max:255'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'membros' => ['array', 'max:60'],
            'membros.*' => ['integer', 'exists:membros,id'],
        ], [], ['area' => 'área']);

        DB::transaction(function () use ($equipe, $dados): void {
            $equipe->update([
                'area' => $dados['area'],
                'observacoes' => $dados['observacoes'] ?? null,
            ]);

            $equipe->membros()->sync($dados['membros'] ?? []);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Equipe atualizada.']);

        return back();
    }

    public function removerEquipe(Request $request, Evento $evento, EventoEquipe $equipe): RedirectResponse
    {
        $this->garantirEscrita($request, $evento);
        abort_if($equipe->evento_id !== $evento->id, 404);

        $equipe->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Equipe removida.']);

        return back();
    }

    // ---------------------------------------------------------- Relatórios

    public function fichaDeInscricao(Request $request, Evento $evento, EventoInscricao $inscricao): HttpResponse
    {
        $this->garantirAcesso($request, $evento);
        abort_if($inscricao->evento_id !== $evento->id, 404);

        $inscricao->load('membro:id,nome,celular,email');

        return Pdf::loadView('pdf.ficha-inscricao', [
            'evento' => $evento->load('congregacao:id,nome'),
            'inscricao' => $inscricao,
            'qr' => $inscricao->status === StatusInscricao::Confirmada
                ? 'data:image/png;base64,'.base64_encode($this->credencial->png($inscricao))
                : null,
        ])->setPaper('a4')->download('inscricao-'.$inscricao->id.'.pdf');
    }

    public function listaDePresencaPdf(Request $request, Evento $evento): HttpResponse
    {
        $this->garantirAcesso($request, $evento);

        $data = (string) $request->query('data_presenca', '');
        $evento->load(['congregacao:id,nome', 'presencas.inscricao.membro:id,nome']);

        $presencas = $evento->presencas
            ->when($data !== '', fn ($lista) => $lista->filter(
                fn (EventoPresenca $p): bool => $p->data->format('Y-m-d') === $data
            ))
            ->sortBy(fn (EventoPresenca $p): string => $p->nome());

        return Pdf::loadView('pdf.lista-presenca-evento', [
            'evento' => $evento,
            'presencas' => $presencas,
            'data' => $data,
        ])->setPaper('a4')->download('presenca-'.$evento->id.'.pdf');
    }

    public function relatorioFinanceiroPdf(Request $request, Evento $evento): HttpResponse
    {
        $this->garantirAcesso($request, $evento);
        $evento->load(['congregacao:id,nome', 'movimentos']);

        return Pdf::loadView('pdf.financeiro-evento', [
            'evento' => $evento,
            'resumo' => $this->financeiro->resumo($evento),
        ])->setPaper('a4')->download('financeiro-evento-'.$evento->id.'.pdf');
    }

    public function exportarInscritos(Request $request, Evento $evento): BinaryFileResponse
    {
        $this->garantirAcesso($request, $evento);

        return Excel::download(
            new InscritosEventoExport($evento),
            'inscritos-'.str($evento->nome)->slug().'.xlsx',
        );
    }

    // ------------------------------------------------------------- Internos

    /**
     * @return array<string, mixed>
     */
    private function validarCompra(Request $request): array
    {
        return $request->validate([
            'item' => ['required', 'string', 'max:255'],
            'quantidade' => ['required', 'numeric', 'min:0.01'],
            'unidade' => ['nullable', 'string', 'max:20'],
            'valor_previsto' => ['nullable', 'numeric', 'min:0'],
            'valor_pago' => ['nullable', 'numeric', 'min:0'],
            'comprado' => ['boolean'],
            'responsavel' => ['nullable', 'string', 'max:255'],
        ], [], ['valor_previsto' => 'valor previsto', 'valor_pago' => 'valor pago']);
    }

    /**
     * @return array<string, mixed>
     */
    private function cabecalho(Evento $evento): array
    {
        return [
            'id' => $evento->id,
            'nome' => $evento->nome,
            'descricao' => $evento->descricao,
            'local' => $evento->local,
            'congregacao_id' => $evento->congregacao_id,
            'congregacao_nome' => $evento->congregacao?->nome,
            'departamento_id' => $evento->departamento_id,
            'departamento_nome' => $evento->departamento?->nome,
            'data_inicio' => $evento->data_inicio->format('Y-m-d'),
            'data_fim' => $evento->data_fim->format('Y-m-d'),
            'datas' => $evento->datasDoEvento(),
            'dias' => $evento->dias(),
            'status' => $evento->status->value,
            'status_rotulo' => $evento->status->rotulo(),
            'status_tom' => $evento->status->tom(),
            'valor_inscricao' => $evento->valor_inscricao,
            'vagas' => $evento->vagas,
            'inscritos' => $evento->inscritosAtivos(),
            'tem_vaga' => $evento->temVagaDisponivel(),
            'saldo' => $evento->saldo(),
            'inscricao_publica' => $evento->inscricao_publica,
            'publico_inscricao' => $evento->publico_inscricao->value,
            'link_publico' => $evento->slug === null ? null : route('inscricao-evento.evento', $evento->slug),
            'inscricoes_publicas_abertas' => $evento->inscricoesPublicasAbertas(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function inscricoesParaTela(Evento $evento): array
    {
        $lista = [];
        $presencas = $evento->presencas->whereNotNull('entrada_em')->groupBy('evento_inscricao_id');

        foreach ($evento->inscricoes as $inscricao) {
            $lista[] = [
                'id' => $inscricao->id,
                'nome' => $inscricao->nome(),
                'pode_virar_visitante' => $inscricao->membro_id === null && $inscricao->visitante_id === null,
                'membro_id' => $inscricao->membro_id,
                'telefone' => $inscricao->membro_id === null
                    ? $inscricao->telefone_visitante
                    : $inscricao->membro->celular,
                'data_inscricao' => $inscricao->data_inscricao->format('Y-m-d'),
                'valor_pago' => $inscricao->valor_pago,
                'forma_pagamento' => $inscricao->forma_pagamento,
                'status' => $inscricao->status->value,
                'status_rotulo' => $inscricao->status->rotulo(),
                'status_tom' => $inscricao->status->tom(),
                'pelo_link' => $inscricao->consentimento_em !== null,
                'email' => $inscricao->email ?? $inscricao->membro?->email,
                'observacoes' => $inscricao->observacoes,
                'entradas' => $this->entradasDoInscrito($presencas->get($inscricao->id)),
                'pagamento' => $inscricao->pagamento === null ? null : [
                    'status' => $inscricao->pagamento->status->value,
                    'status_rotulo' => $inscricao->pagamento->status->rotulo(),
                    'status_tom' => $inscricao->pagamento->status->tom(),
                    'metodo' => $inscricao->pagamento->metodo === 'pix' ? 'Pix' : 'Cartão',
                    'valor' => $inscricao->pagamento->valor,
                    'pago_em' => $inscricao->pagamento->pago_em?->setTimezone('America/Cuiaba')->format('d/m/Y H:i'),
                    // Olha todas as tentativas: um Pix pago depois da troca por
                    // cartão fica numa tentativa que já não é a última.
                    'requer_revisao' => $inscricao->pagamentos->contains('requer_revisao', true),
                ],
            ];
        }

        return $lista;
    }

    /**
     * @param  Collection<int, EventoPresenca>|null  $presencas
     * @return list<string>
     */
    private function entradasDoInscrito(?Collection $presencas): array
    {
        $entradas = [];

        foreach ($presencas ?? [] as $presenca) {
            $entradas[] = (string) $presenca->entrada_em?->setTimezone('America/Cuiaba')->format('d/m/Y H:i');
        }

        return $entradas;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function presencasParaTela(Evento $evento): array
    {
        $lista = [];

        foreach ($evento->presencas as $presenca) {
            $lista[] = [
                'id' => $presenca->id,
                'nome' => $presenca->nome(),
                'data' => $presenca->data->format('Y-m-d'),
                'presente' => $presenca->presente,
                'avulso' => $presenca->evento_inscricao_id === null,
            ];
        }

        return $lista;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function movimentosParaTela(Evento $evento): array
    {
        $lista = [];

        foreach ($evento->movimentos as $movimento) {
            $lista[] = [
                'id' => $movimento->id,
                'tipo' => $movimento->tipo->value,
                'tipo_rotulo' => $movimento->tipo->rotulo(),
                'tipo_tom' => $movimento->tipo->tom(),
                'categoria' => $movimento->categoria->value,
                'categoria_rotulo' => $movimento->categoria->rotulo(),
                'descricao' => $movimento->descricao,
                'valor' => $movimento->valor,
                'data' => $movimento->data->format('Y-m-d'),
                // Lançamentos automáticos não podem ser apagados na mão.
                'automatico' => $movimento->origem_id !== null,
                'registrado_por' => $movimento->registradoPor?->name,
            ];
        }

        return $lista;
    }

    /**
     * @return array<string, mixed>
     */
    private function comprasParaTela(Evento $evento): array
    {
        $itens = [];
        $previsto = 0.0;
        $realizado = 0.0;

        foreach ($evento->compras as $compra) {
            $previsto += (float) ($compra->valor_previsto ?? 0);
            $realizado += (float) ($compra->valor_pago ?? 0);

            $itens[] = [
                'id' => $compra->id,
                'item' => $compra->item,
                'quantidade' => $compra->quantidade,
                'unidade' => $compra->unidade,
                'valor_previsto' => $compra->valor_previsto,
                'valor_pago' => $compra->valor_pago,
                'comprado' => $compra->comprado,
                'responsavel' => $compra->responsavel,
            ];
        }

        return [
            'itens' => $itens,
            'total_previsto' => round($previsto, 2),
            'total_realizado' => round($realizado, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cantinaParaTela(Evento $evento): array
    {
        $itens = [];
        $total = 0.0;

        foreach ($evento->cantinaItens as $item) {
            $total += $item->total();

            $itens[] = [
                'id' => $item->id,
                'produto' => $item->produto,
                'preco_venda' => $item->preco_venda,
                'quantidade_vendida' => $item->quantidade_vendida,
                'total' => $item->total(),
            ];
        }

        return ['itens' => $itens, 'total' => round($total, 2)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function equipesParaTela(Evento $evento): array
    {
        $lista = [];

        foreach ($evento->equipes as $equipe) {
            $membros = [];

            foreach ($equipe->membros as $membro) {
                $membros[] = ['id' => $membro->id, 'nome' => $membro->nome];
            }

            $lista[] = [
                'id' => $equipe->id,
                'area' => $equipe->area,
                'observacoes' => $equipe->observacoes,
                'membros' => $membros,
            ];
        }

        return $lista;
    }

    /**
     * @return array<string, mixed>
     */
    private function estatisticas(Request $request, string $ano): array
    {
        $eventos = Evento::query()->visiveisPara($request->user());

        $ids = (clone $eventos)
            ->when($ano !== '', fn ($q) => $q->whereYear('data_inicio', $ano))
            ->pluck('id');

        $inscritos = EventoInscricao::query()
            ->whereIn('evento_id', $ids)
            ->where('status', '!=', StatusInscricao::Cancelada->value)
            ->count();

        $entradas = (float) EventoMovimento::query()
            ->whereIn('evento_id', $ids)
            ->where('tipo', TipoMovimentoEvento::Entrada->value)
            ->sum('valor');

        $saidas = (float) EventoMovimento::query()
            ->whereIn('evento_id', $ids)
            ->where('tipo', TipoMovimentoEvento::Saida->value)
            ->sum('valor');

        return [
            'eventos_no_ano' => $ids->count(),
            'inscritos_no_ano' => $inscritos,
            'receita' => round($entradas, 2),
            'saldo' => round($entradas - $saidas, 2),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function membrosParaSelect(Evento $evento): array
    {
        return Membro::opcoesDeSelect(
            Membro::query()
                ->where('congregacao_id', $evento->congregacao_id)
                ->presentes(),
        );
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function departamentosParaSelect(Request $request): array
    {
        $lista = [];

        foreach (
            Departamento::query()
                ->visiveisPara($request->user())
                ->orderBy('nome')
                ->get(['id', 'nome']) as $departamento
        ) {
            $lista[] = ['value' => (string) $departamento->id, 'label' => $departamento->nome];
        }

        return $lista;
    }

    /**
     * @return Collection<int, mixed>
     */
    private function congregacoes(): Collection
    {
        return Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']);
    }

    /**
     * Evento concluído ou cancelado é somente leitura — exceto para o
     * administrador, que precisa poder corrigir um lançamento errado depois.
     */
    /**
     * @return array{id: int, titulo: string, publico: bool, total_fotos: int}|null
     */
    private function albumParaTela(Evento $evento): ?array
    {
        $album = Album::query()->where('evento_id', $evento->id)->withCount('fotos')->first();

        return $album === null ? null : [
            'id' => $album->id,
            'titulo' => $album->titulo,
            'publico' => $album->publico,
            'total_fotos' => (int) $album->fotos_count,
        ];
    }

    private function podeLancar(Request $request, Evento $evento): bool
    {
        $usuario = $request->user();

        if (! $usuario->can('eventos.editar')) {
            return false;
        }

        if (! $evento->status->bloqueiaLancamentos()) {
            return true;
        }

        return $usuario->hasRole(Permissoes::PAPEL_ADMINISTRADOR);
    }

    private function garantirEscrita(Request $request, Evento $evento): void
    {
        $this->garantirAcesso($request, $evento);
        abort_unless($this->podeLancar($request, $evento), 403);
    }

    private function garantirAcesso(Request $request, Evento $evento): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $evento->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
