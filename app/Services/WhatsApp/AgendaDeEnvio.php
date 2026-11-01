<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppConexao;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Espaca as mensagens de uma conexao.
 *
 * A Evolution usa protocolo nao oficial, e rajada derruba o numero. Cada mensagem reserva
 * um horario: intervalo aleatorio, so dentro da janela e ate o teto do dia. O que sobra
 * continua no dia seguinte. Numeros vindos do `antiban-guard` do `api-whatsapp`.
 */
class AgendaDeEnvio
{
    private const FUSO = 'America/Cuiaba';

    public function reservar(WhatsAppConexao $conexao): CarbonImmutable
    {
        return DB::transaction(function () use ($conexao): CarbonImmutable {
            $linha = WhatsAppConexao::query()->lockForUpdate()->findOrFail($conexao->id);

            $base = CarbonImmutable::parse($linha->proximo_envio_em ?? now())->max(now());
            $horario = $this->ajustar($linha, $base->setTimezone(self::FUSO));

            $config = (array) config('ibpaz.whatsapp');
            $linha->forceFill([
                'proximo_envio_em' => $horario->addSeconds(random_int((int) $config['intervalo_min'], (int) $config['intervalo_max'])),
            ])->save();

            return $horario;
        });
    }

    /** Horario medio de uma campanha, para a tela de confirmacao. */
    public static function diasParaEnviar(int $mensagens): int
    {
        return (int) max(1, ceil($mensagens / max(1, (int) config('ibpaz.whatsapp.teto_diario'))));
    }

    private function ajustar(WhatsAppConexao $conexao, CarbonImmutable $horario): CarbonImmutable
    {
        $inicio = (int) config('ibpaz.whatsapp.janela_inicio');
        $fim = (int) config('ibpaz.whatsapp.janela_fim');
        $teto = (int) config('ibpaz.whatsapp.teto_diario');

        // No pior caso anda alguns dias, se o dia ja estiver cheio de reservas.
        for ($tentativa = 0; $tentativa < 60; $tentativa++) {
            if ($horario->hour < $inicio) {
                $horario = $horario->setTime($inicio, 0);
            }

            if ($horario->hour >= $fim) {
                $horario = $horario->addDay()->setTime($inicio, 0);

                continue;
            }

            $doDia = $conexao->mensagens()
                ->whereBetween('agendada_para', [$horario->startOfDay()->utc(), $horario->endOfDay()->utc()])
                ->count();

            if ($doDia < $teto) {
                return $horario->utc();
            }

            $horario = $horario->addDay()->setTime($inicio, 0);
        }

        return $horario->utc();
    }
}
