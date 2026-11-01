<?php

namespace App\Http\Controllers;

use App\Models\Congregacao;
use App\Models\WhatsAppConexao;
use App\Services\WhatsApp\EnfileirarWhatsApp;
use App\Services\WhatsApp\EnvioWhatsAppFalhou;
use App\Services\WhatsApp\EstadoConexao;
use App\Services\WhatsApp\GerenciarConexao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Erro tecnico da Evolution nunca vai para a tela: `report()` e mensagem fixa. */
class WhatsAppConexaoController extends Controller
{
    private const ROTULOS = [
        EstadoConexao::CONECTADO => ['Conectado', 'success'],
        EstadoConexao::AGUARDANDO_QR => ['Aguardando leitura do QR', 'warning'],
        EstadoConexao::DESCONECTADO => ['Desconectado', 'danger'],
        EstadoConexao::INEXISTENTE => ['Instância não existe', 'danger'],
    ];

    public function __construct(private readonly GerenciarConexao $conexoes) {}

    public function index(): Response
    {
        return inertia('WhatsApp/Conexoes', [
            'conexoes' => WhatsAppConexao::query()->orderByDesc('padrao')->orderBy('nome')->get()
                ->map(fn (WhatsAppConexao $conexao): array => $this->paraTela($conexao))
                ->all(),
            'congregacoes' => Congregacao::query()->orderBy('nome')->get(['id', 'nome', 'tipo', 'ativa']),
            'url_producao' => app()->isProduction(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request, null);
        $modo = $dados['modo'];
        unset($dados['modo']);

        $conexao = new WhatsAppConexao($dados);

        try {
            if ($modo === 'nova') {
                $conexao->exists = false;
                $this->conexoes->cliente($conexao)->criarInstancia();
            } else {
                $estado = $this->conexoes->cliente($conexao)->estado();

                if (in_array($estado->estado, [EstadoConexao::INDISPONIVEL, EstadoConexao::INEXISTENTE], true)) {
                    return back()->withErrors(['base_url' => 'Não conseguimos falar com esta instância. Confira a URL, a chave e o nome.']);
                }
            }
        } catch (EnvioWhatsAppFalhou $erro) {
            report($erro);

            return back()->withErrors(['base_url' => 'A Evolution não aceitou o pedido. Confira a URL e a chave.']);
        }

        DB::transaction(function () use ($conexao, $request): void {
            if ($request->boolean('padrao') || ! WhatsAppConexao::query()->exists()) {
                WhatsAppConexao::query()->update(['padrao' => false]);
                $conexao->padrao = true;
            }

            $conexao->save();
        });

        $this->conexoes->verificar($conexao);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conexão cadastrada. Configure o webhook e conecte o número.']);

        return back();
    }

    public function update(Request $request, WhatsAppConexao $conexao): RedirectResponse
    {
        $dados = $this->validar($request, $conexao);
        unset($dados['modo']);

        // Campo vazio mantem a chave atual: ela nunca volta para a tela.
        if (blank($dados['api_key'] ?? null)) {
            unset($dados['api_key']);
        }

        DB::transaction(function () use ($conexao, $dados, $request): void {
            if ($request->boolean('padrao')) {
                WhatsAppConexao::query()->whereKeyNot($conexao->id)->update(['padrao' => false]);
            }

            $conexao->update($dados);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conexão atualizada.']);

        return back();
    }

    public function verificar(WhatsAppConexao $conexao): RedirectResponse
    {
        $estado = $this->conexoes->verificar($conexao);

        Inertia::flash('toast', $estado->inconclusivo()
            ? ['type' => 'info', 'message' => 'A Evolution não respondeu agora. O estado anterior foi mantido.']
            : ['type' => 'success', 'message' => 'Estado atualizado.']);

        return back();
    }

    /** O modal consulta a cada 3 segundos. */
    public function estado(WhatsAppConexao $conexao): JsonResponse
    {
        $this->conexoes->verificar($conexao);

        return response()->json(['estado' => $conexao->fresh()?->estado, 'conectada' => (bool) $conexao->fresh()?->conectada()]);
    }

    public function qrCode(WhatsAppConexao $conexao): JsonResponse
    {
        try {
            return response()->json($this->conexoes->cliente($conexao)->qrCode());
        } catch (EnvioWhatsAppFalhou $erro) {
            report($erro);

            return response()->json(['message' => 'Não foi possível gerar o QR Code agora.'], 502);
        }
    }

    public function desconectar(WhatsAppConexao $conexao): RedirectResponse
    {
        return $this->acao(function () use ($conexao): void {
            $this->conexoes->cliente($conexao)->desconectar();
            $this->conexoes->verificar($conexao);
        }, 'Número desconectado.');
    }

    public function configurarWebhook(WhatsAppConexao $conexao): RedirectResponse
    {
        return $this->acao(fn () => $this->conexoes->configurarWebhook($conexao), 'Webhook configurado.');
    }

    public function conferirWebhook(WhatsAppConexao $conexao): JsonResponse
    {
        try {
            return response()->json($this->conexoes->conferirWebhook($conexao));
        } catch (EnvioWhatsAppFalhou $erro) {
            report($erro);

            return response()->json(['message' => 'A Evolution não respondeu.'], 502);
        }
    }

    public function enviarTeste(Request $request, WhatsAppConexao $conexao, EnfileirarWhatsApp $envio): RedirectResponse
    {
        $dados = $request->validate(['telefone' => ['required', 'string', 'max:20']]);

        $mensagem = $envio->enfileirar($conexao, $dados['telefone'], 'Mensagem de teste do sistema da Igreja Batista da Paz.');

        Inertia::flash('toast', $mensagem === null
            ? ['type' => 'error', 'message' => 'Telefone não reconhecido. Use DDD e número.']
            : ['type' => 'success', 'message' => 'Teste na fila. Sai no próximo horário livre da conexão.']);

        return back();
    }

    public function destroy(Request $request, WhatsAppConexao $conexao): RedirectResponse
    {
        return $this->acao(function () use ($conexao, $request): void {
            if ($request->boolean('remover_instancia')) {
                $this->conexoes->cliente($conexao)->removerInstancia();
            }

            $conexao->delete();
        }, 'Conexão removida.');
    }

    /** @param callable(): void $acao */
    private function acao(callable $acao, string $sucesso): RedirectResponse
    {
        try {
            $acao();
            Inertia::flash('toast', ['type' => 'success', 'message' => $sucesso]);
        } catch (EnvioWhatsAppFalhou $erro) {
            report($erro);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'A Evolution não respondeu. Tente de novo em instantes.']);
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?WhatsAppConexao $conexao): array
    {
        $esquemas = app()->isProduction() ? 'url:https' : 'url:http,https';

        $dados = $request->validate([
            'modo' => [$conexao === null ? 'required' : 'nullable', Rule::in(['existente', 'nova'])],
            'nome' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'string', 'max:255', $esquemas],
            'api_key' => [$conexao === null ? 'required' : 'nullable', 'string', 'max:255'],
            'instancia' => [
                'required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('whatsapp_conexoes', 'instancia')->ignore($conexao?->id),
            ],
            'congregacao_id' => ['nullable', 'integer', 'exists:congregacoes,id'],
            'ativa' => ['boolean'],
        ]);

        return $dados;
    }

    /** @return array<string, mixed> */
    private function paraTela(WhatsAppConexao $conexao): array
    {
        [$rotulo, $tom] = self::ROTULOS[$conexao->estado] ?? ['Desconhecido', 'neutral'];

        return [
            ...$conexao->only(['id', 'nome', 'base_url', 'instancia', 'congregacao_id', 'estado', 'numero', 'padrao', 'ativa']),
            'estado_rotulo' => $rotulo,
            'estado_tom' => $tom,
            'webhook_configurado' => $conexao->webhook_configurado_em !== null,
            'webhook_url_esperada' => $this->conexoes->urlDoWebhook($conexao),
            'ultimo_evento_em' => $conexao->ultimo_evento_em?->toIso8601String(),
            'ultima_verificacao_em' => $conexao->ultima_verificacao_em?->toIso8601String(),
            'aguardando' => $conexao->mensagens()->where('status', 'aguardando_conexao')->count(),
        ];
    }
}
