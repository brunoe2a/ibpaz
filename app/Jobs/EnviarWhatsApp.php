<?php

namespace App\Jobs;

use App\Enums\StatusCampanha;
use App\Models\CampanhaDestinatario;
use App\Models\WhatsAppMensagem;
use App\Services\WhatsApp\ClienteDaEvolution;
use App\Services\WhatsApp\EstadoConexao;
use App\Services\WhatsApp\OptOutWhatsApp;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Uma mensagem. Ordem: reivindica, campanha interrompida, opt-out, conexao fora do ar
 * (fica guardada, sem gastar tentativa) e so entao a chamada.
 */
class EnviarWhatsApp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $mensagemId)
    {
        $this->onQueue('comunicacao');
    }

    public function handle(OptOutWhatsApp $optOut): void
    {
        $reivindicada = WhatsAppMensagem::query()
            ->whereKey($this->mensagemId)
            ->where('status', 'pendente')
            ->update(['status' => 'enviando']);

        if ($reivindicada === 0) {
            return;
        }

        $mensagem = WhatsAppMensagem::query()->with(['conexao', 'origem'])->findOrFail($this->mensagemId);
        $origem = $mensagem->origem;

        if ($origem instanceof CampanhaDestinatario && $origem->campanha->status === StatusCampanha::Cancelada) {
            $this->concluir($mensagem, 'cancelada', 'ignorado', 'interrompida');

            return;
        }

        if ($optOut->bloqueado($mensagem->membro_id, $mensagem->visitante_id)) {
            $this->concluir($mensagem, 'optout', 'ignorado', 'optout');

            return;
        }

        if (! $mensagem->conexao->conectada()) {
            $mensagem->update(['status' => 'aguardando_conexao']);

            return;
        }

        $cliente = new ClienteDaEvolution($mensagem->conexao);

        try {
            $id = $cliente->enviarTexto((string) $mensagem->telefone, (string) $mensagem->texto);
        } catch (Throwable $erro) {
            // O numero pode ter caido entre a verificacao e o envio: nao perde a mensagem.
            if ($cliente->estado()->estado === EstadoConexao::DESCONECTADO) {
                $mensagem->update(['status' => 'aguardando_conexao']);

                return;
            }

            report($erro);
            $mensagem->update(['status' => 'falhou', 'erro' => mb_substr($erro->getMessage(), 0, 500), 'texto' => null]);
            $this->atualizarOrigem($mensagem, 'falhou', null, mb_substr($erro->getMessage(), 0, 500));

            return;
        }

        $mensagem->update([
            'status' => 'enviada',
            'mensagem_externa_id' => $id,
            'enviada_em' => now(),
            'texto' => null,
        ]);
        $this->atualizarOrigem($mensagem, 'enviado', null);
    }

    private function concluir(WhatsAppMensagem $mensagem, string $status, string $statusDaOrigem, string $motivo): void
    {
        $mensagem->update(['status' => $status, 'texto' => null]);
        $this->atualizarOrigem($mensagem, $statusDaOrigem, $motivo);
    }

    private function atualizarOrigem(WhatsAppMensagem $mensagem, string $status, ?string $motivo, ?string $erro = null): void
    {
        $origem = $mensagem->origem;

        if ($origem instanceof CampanhaDestinatario) {
            $origem->update([
                'status' => $status,
                'motivo' => $motivo,
                'erro' => $erro,
                'enviado_em' => $status === 'enviado' ? now() : null,
            ]);
            $origem->campanha->encerrarSeTerminou();
        }
    }
}
