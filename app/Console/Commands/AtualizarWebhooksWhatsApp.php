<?php

namespace App\Console\Commands;

use App\Models\WhatsAppConexao;
use App\Services\WhatsApp\ClienteDaEvolution;
use App\Services\WhatsApp\EnvioWhatsAppFalhou;
use App\Services\WhatsApp\GerenciarConexao;
use Illuminate\Console\Command;

/** Roda no boot. Evolution fora nao pode impedir o sistema de subir. */
class AtualizarWebhooksWhatsApp extends Command
{
    protected $signature = 'ibpaz:atualizar-webhooks-whatsapp';

    protected $description = 'Reconfigura webhooks com lista de eventos desatualizada';

    public function handle(GerenciarConexao $conexoes): int
    {
        $desatualizadas = WhatsAppConexao::query()
            ->where('ativa', true)
            ->whereNotNull('webhook_configurado_em')
            ->where('webhook_eventos', '!=', ClienteDaEvolution::assinaturaDosEventos())
            ->get();

        foreach ($desatualizadas as $conexao) {
            try {
                $conexoes->configurarWebhook($conexao);
            } catch (EnvioWhatsAppFalhou $erro) {
                report($erro);
                $this->warn("Webhook de {$conexao->nome} ficou para depois.");
            }
        }

        return self::SUCCESS;
    }
}
