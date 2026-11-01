<?php

namespace App\Http\Controllers\Infantil;

use App\Http\Controllers\Controller;
use App\Models\Congregacao;
use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\InfantilCheckin;
use App\Models\InfantilSala;
use App\Models\InfantilSessao;
use App\Models\Membro;
use App\Rules\CongregacaoPermitida;
use App\Services\Infantil\CredencialDoResponsavel;
use App\Services\Infantil\SessaoInfantil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tela de quem opera o domingo: sem telefone na lista e sem exportar nada. */
class SessaoController extends Controller
{
    public function __construct(
        private readonly SessaoInfantil $servico,
        private readonly CredencialDoResponsavel $credencial,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        $hoje = $this->servico->hoje();
        $congregacao = $this->congregacaoDaTela($request);

        $sessao = InfantilSessao::query()->where('congregacao_id', $congregacao)
            ->whereDate('data', $hoje)
            ->where('status', 'aberta')
            ->latest('id')
            ->first();

        return inertia('Infantil/Index', [
            'hoje' => $hoje,
            'congregacao_id' => $congregacao,
            'congregacoes' => $usuario->veTodasCongregacoes() ? Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']) : [],
            'sessao' => $sessao === null ? null : $this->resumo($sessao),
        ]);
    }

    public function abrir(Request $request): RedirectResponse
    {
        $dados = $request->validate(['congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())]]);

        InfantilSessao::query()->firstOrCreate([
            'congregacao_id' => $dados['congregacao_id'],
            'data' => $this->servico->hoje(),
            'status' => 'aberta',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sessão aberta.']);

        return back();
    }

    public function encerrar(Request $request, InfantilSessao $sessao): RedirectResponse
    {
        $this->garantirAcesso($request, $sessao);

        $this->servico->encerrar($sessao);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sessão encerrada.']);

        return back();
    }

    public function checkin(Request $request, InfantilSessao $sessao): Response
    {
        $this->garantirAcesso($request, $sessao);

        $busca = trim((string) $request->query('busca', ''));

        return inertia('Infantil/Checkin', [
            'sessao' => $this->resumo($sessao),
            'busca' => $busca,
            'achados' => mb_strlen($busca) >= 2 ? $this->buscar($sessao, $busca) : [],
            'salas' => InfantilSala::query()->where('congregacao_id', $sessao->congregacao_id)->where('ativa', true)->orderBy('idade_minima')->get()
                ->map(fn (InfantilSala $sala): array => ['value' => (string) $sala->id, 'label' => $sala->nome])->all(),
        ]);
    }

    /** QR na entrada: mostra as criancas da pessoa, sem saber nada de permissao de saida. */
    public function lerResponsavel(Request $request, InfantilSessao $sessao): RedirectResponse
    {
        $this->garantirAcesso($request, $sessao);

        $dados = $request->validate(['codigo' => ['required', 'string', 'max:200']]);
        $membroId = $this->credencial->conferir($dados['codigo']);

        if ($membroId === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'QR inválido.']);

            return back();
        }

        $nome = Membro::query()->whereKey($membroId)->value('nome');

        return redirect()->route('infantil.checkin', ['sessao' => $sessao, 'busca' => (string) $nome]);
    }

    public function registrar(Request $request, InfantilSessao $sessao): RedirectResponse
    {
        $this->garantirAcesso($request, $sessao);

        $dados = $request->validate([
            'crianca_id' => ['required', 'integer', Rule::exists('criancas', 'id')->where('congregacao_id', $sessao->congregacao_id)->whereNull('deleted_at')],
            'sala_id' => ['required', 'integer', Rule::exists('infantil_salas', 'id')->where('congregacao_id', $sessao->congregacao_id)],
            'responsavel_id' => ['nullable', 'integer', Rule::exists('crianca_responsaveis', 'id')->where('crianca_id', $request->integer('crianca_id'))],
            'atendimento_do_dia' => ['boolean'],
        ]);

        $crianca = Crianca::query()->whereKey($dados['crianca_id'])->sole();
        $sala = InfantilSala::query()->whereKey($dados['sala_id'])->sole();

        $resultado = $this->servico->checkin($sessao, $crianca, $sala, $dados['responsavel_id'] ?? null, $request->boolean('atendimento_do_dia'), $request->user());

        // O codigo aparece aqui e nunca mais: no banco so fica o hash.
        Inertia::flash('etiqueta', [
            'nome' => $crianca->primeiroNome(),
            'sala' => $sala->nome,
            'codigo' => $resultado['codigo'],
            'pdf' => base64_encode($this->servico->etiqueta($resultado['checkin'], $resultado['codigo'])),
        ]);

        return back();
    }

    public function retirar(Request $request, InfantilSessao $sessao, InfantilCheckin $checkin): RedirectResponse
    {
        $this->garantirCheckin($request, $sessao, $checkin);

        $dados = $request->validate([
            'qr' => ['nullable', 'string', 'max:200'],
            'codigo' => ['nullable', 'string', 'max:10', 'required_without:qr'],
            'responsavel_id' => ['nullable', 'integer'],
        ]);

        Inertia::flash('infantil', $this->servico->retirar($checkin, $dados['qr'] ?? null, $dados['codigo'] ?? null, $dados['responsavel_id'] ?? null, $request->user()));

        return back();
    }

    public function excepcional(Request $request, InfantilSessao $sessao, InfantilCheckin $checkin): RedirectResponse
    {
        $this->garantirCheckin($request, $sessao, $checkin);

        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:10', 'max:255'],
            'email' => ['required', 'email'],
            'senha' => ['required', 'string'],
            'responsavel_id' => ['nullable', 'integer', Rule::exists('crianca_responsaveis', 'id')->where('crianca_id', $checkin->crianca_id)],
        ]);

        $this->servico->retiradaExcepcional($checkin, $dados['motivo'], $dados['email'], $dados['senha'], $dados['responsavel_id'] ?? null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Retirada excepcional registrada.']);

        return back();
    }

    public function chamar(Request $request, InfantilSessao $sessao, InfantilCheckin $checkin): RedirectResponse
    {
        $this->garantirCheckin($request, $sessao, $checkin);

        Inertia::flash('chamado', $this->servico->chamar($checkin, $request->user()));

        return back();
    }

    /** @return array<string, mixed> */
    private function resumo(InfantilSessao $sessao): array
    {
        $checkins = $sessao->checkins()->with(['crianca:id,nome', 'sala:id,nome,capacidade'])->orderBy('checkin_em')->get();
        $presentes = $checkins->whereNull('checkout_em');
        $responsaveis = CriancaResponsavel::query()->whereIn('crianca_id', $presentes->pluck('crianca_id'))->with(['membro:id,nome', 'visitante:id,nome'])->get()->groupBy('crianca_id');

        return [
            'id' => $sessao->id,
            'congregacao_id' => $sessao->congregacao_id,
            'data' => $sessao->data->toDateString(),
            'status' => $sessao->status,
            'total' => $checkins->count(),
            'presentes' => array_values($presentes->map(fn (InfantilCheckin $c): array => [
                'id' => $c->id,
                'crianca' => $c->crianca->nome ?? '',
                'sala' => $c->sala?->nome,
                'responsaveis' => array_values(($responsaveis[$c->crianca_id] ?? collect())->map(fn (CriancaResponsavel $r): array => [
                    'value' => (string) $r->id,
                    'label' => $r->nomeExibido(),
                ])->all()),
            ])->all()),
            'por_sala' => array_values($presentes->groupBy('sala_id')->map(fn ($grupo): array => [
                'sala' => $grupo->first()->sala?->nome,
                'presentes' => $grupo->count(),
                'capacidade' => $grupo->first()->sala?->capacidade,
            ])->all()),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function buscar(InfantilSessao $sessao, string $busca): array
    {
        $termo = '%'.addcslashes($busca, '\\%_').'%';
        $data = $sessao->data->toDateString();

        $criancas = Crianca::query()
            ->where('congregacao_id', $sessao->congregacao_id)
            ->where(fn ($q) => $q
                ->where('nome', 'like', $termo)
                ->orWhereHas('responsaveis', fn ($r) => $r
                    ->where('nome', 'like', $termo)
                    ->orWhereHas('membro', fn ($m) => $m->where('nome', 'like', $termo))
                    ->orWhereHas('visitante', fn ($v) => $v->where('nome', 'like', $termo))))
            ->with(['responsaveis.membro:id,nome', 'responsaveis.visitante:id,nome'])
            ->orderBy('nome')
            ->limit(15)
            ->get();

        $entrou = $sessao->checkins()->whereIn('crianca_id', $criancas->pluck('id'))->pluck('crianca_id')->flip();

        return array_values($criancas->map(function (Crianca $crianca) use ($sessao, $data, $entrou): array {
            $sala = $this->servico->salaSugerida($crianca, $sessao->congregacao_id, $data);
            $ocupacao = $sala === null ? 0 : $this->servico->ocupacao($sessao, $sala->id);

            return [
                'id' => $crianca->id,
                'nome' => $crianca->nome,
                'idade' => $crianca->idadeEm($data),
                'alerta' => $crianca->alertaDeSaude(),
                'completa' => $crianca->completa(),
                'ja_entrou' => $entrou->has($crianca->id),
                'sala_id' => $sala?->id,
                'sala_nome' => $sala?->nome,
                'sala_cheia' => $sala?->capacidade !== null && $ocupacao >= $sala->capacidade,
                'responsaveis' => array_values($crianca->responsaveis->map(fn (CriancaResponsavel $r): array => [
                    'value' => (string) $r->id,
                    'label' => $r->nomeExibido(),
                ])->all()),
            ];
        })->all());
    }

    private function congregacaoDaTela(Request $request): ?int
    {
        $usuario = $request->user();

        return $usuario->veTodasCongregacoes()
            ? ($request->integer('congregacao_id') ?: Congregacao::sede()?->id)
            : $usuario->congregacao_id;
    }

    private function garantirAcesso(Request $request, InfantilSessao $sessao): void
    {
        abort_unless(InfantilSessao::query()->visiveisPara($request->user())->whereKey($sessao->id)->exists(), 403);
    }

    private function garantirCheckin(Request $request, InfantilSessao $sessao, InfantilCheckin $checkin): void
    {
        $this->garantirAcesso($request, $sessao);
        abort_if($checkin->sessao_id !== $sessao->id, 404);
    }
}
