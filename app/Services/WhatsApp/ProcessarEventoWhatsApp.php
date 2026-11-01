<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppConexao;
use App\Models\WhatsAppMensagem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Evento ja autenticado. A conexao vem da linha, nada do payload escolhe conexao nem pessoa.
 * Nenhum texto de conversa e gravado: so o fato do opt-out e o entregue ou lido.
 */
class ProcessarEventoWhatsApp
{
    private const PEDIDOS_DE_PARAR = ['PARAR', 'SAIR', 'STOP', 'CANCELAR', 'DESCADASTRAR', 'NAO QUERO MAIS'];

    private const INTERVALO_ULTIMO_EVENTO = 60;

    public function __construct(
        private readonly GerenciarConexao $conexoes,
        private readonly OptOutWhatsApp $optOut,
    ) {}

    /** @param array<mixed> $payload */
    public function executar(WhatsAppConexao $conexao, array $payload): void
    {
        $evento = EventoDaEvolution::doPayload($payload);

        if ($evento === null) {
            return;
        }

        if ($conexao->ultimo_evento_em === null || $conexao->ultimo_evento_em->lt(now()->subSeconds(self::INTERVALO_ULTIMO_EVENTO))) {
            $conexao->forceFill(['ultimo_evento_em' => now()])->save();
        }

        match ($evento->tipo) {
            EventoDaEvolution::CONEXAO => $this->conexao($conexao, (string) $evento->estadoConexao),
            EventoDaEvolution::ATUALIZACAO => $this->entrega($conexao, $evento),
            default => $this->mensagem($conexao, $evento),
        };
    }

    public static function ehPedidoDeParar(?string $texto): bool
    {
        if ($texto === null) {
            return false;
        }

        $normalizado = Str::of($texto)->ascii()->upper()->replaceMatches('/[^A-Z ]/', '')->squish()->toString();

        return in_array($normalizado, self::PEDIDOS_DE_PARAR, true);
    }

    private function conexao(WhatsAppConexao $conexao, string $estado): void
    {
        match ($estado) {
            // `open` nao basta: so conta como conectado com numero pareado.
            'open' => $this->conexoes->verificar($conexao),
            'close' => $this->conexoes->aplicar($conexao, new EstadoConexao(EstadoConexao::DESCONECTADO)),
            default => null,
        };
    }

    /** `lida` nao volta para `entregue`, mesmo com evento fora de ordem. */
    private function entrega(WhatsAppConexao $conexao, EventoDaEvolution $evento): void
    {
        WhatsAppMensagem::query()
            ->where('conexao_id', $conexao->id)
            ->where('mensagem_externa_id', (string) $evento->mensagemId)
            ->where('status', '!=', 'lida')
            ->update(['status' => (string) $evento->statusDaMensagem]);
    }

    private function mensagem(WhatsAppConexao $conexao, EventoDaEvolution $evento): void
    {
        if ($evento->fromMe || $evento->ehGrupo || ! self::ehPedidoDeParar($evento->texto)) {
            return;
        }

        $telefone = $evento->telefoneDoRemetente();

        // A Evolution reentrega em nao-2xx, e as vezes em paralelo.
        if ($telefone === null || ! Cache::add("whatsapp:msg:{$conexao->id}:{$evento->mensagemId}", 1, now()->addDay())) {
            return;
        }

        $this->optOut->registrar($telefone);
    }
}
