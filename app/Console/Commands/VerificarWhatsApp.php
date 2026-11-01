<?php

namespace App\Console\Commands;

use App\Models\WhatsAppConexao;
use App\Models\WhatsAppMensagem;
use App\Services\WhatsApp\GerenciarConexao;
use Illuminate\Console\Command;

/** A cada 5 minutos: confere as conexoes e desiste do que ficou guardado tempo demais. */
class VerificarWhatsApp extends Command
{
    private const DIAS_GUARDADA = 7;

    protected $signature = 'ibpaz:verificar-whatsapp';

    protected $description = 'Confere o estado das conexoes de WhatsApp';

    public function handle(GerenciarConexao $conexoes): int
    {
        WhatsAppConexao::query()->where('ativa', true)->get()
            ->each(fn (WhatsAppConexao $conexao) => $conexoes->verificar($conexao));

        WhatsAppMensagem::query()
            ->where('status', 'aguardando_conexao')
            ->where('agendada_para', '<', now()->subDays(self::DIAS_GUARDADA))
            ->update(['status' => 'falhou', 'erro' => 'Conexão fora do ar por mais de 7 dias.', 'texto' => null]);

        return self::SUCCESS;
    }
}
