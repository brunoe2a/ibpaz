<?php

namespace App\Services\WhatsApp;

use App\Models\Membro;
use App\Models\Visitante;
use App\Support\TelefoneWhatsApp;

class OptOutWhatsApp
{
    /** Vale para o numero com e sem o nono digito, em membro e em visitante. */
    public function registrar(string $telefoneNormalizado): int
    {
        $locais = array_map(
            fn (string $numero): string => substr($numero, 2),
            TelefoneWhatsApp::variantes($telefoneNormalizado),
        );

        $afetados = 0;

        foreach ([Membro::class, Visitante::class] as $modelo) {
            $afetados += $modelo::query()
                ->whereIn('celular', $locais)
                ->whereNull('whatsapp_optout_em')
                ->update(['whatsapp_optout_em' => now()]);
        }

        return $afetados;
    }

    public function bloqueado(?int $membroId, ?int $visitanteId): bool
    {
        return ($membroId !== null && Membro::query()->whereKey($membroId)->whereNotNull('whatsapp_optout_em')->exists())
            || ($visitanteId !== null && Visitante::query()->whereKey($visitanteId)->whereNotNull('whatsapp_optout_em')->exists());
    }
}
