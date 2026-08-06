<?php

namespace App\Services;

use App\Models\Membro;
use Illuminate\Support\Facades\DB;

/**
 * Mantém o vínculo de cônjuge coerente nos dois lados.
 *
 * Casamento é simétrico: se a ficha da Ana aponta para o João, a ficha do João
 * tem de apontar para a Ana. Deixar isso por conta de quem digita produz o pior
 * tipo de erro — o banco fica com duas versões da mesma verdade e ninguém sabe
 * qual está certa.
 *
 * As três operações que este serviço cobre:
 *
 * - **vincular** — grava dos dois lados;
 * - **trocar** — desfaz o vínculo antigo do novo cônjuge antes de criar o novo,
 *   senão alguém fica com dois cônjuges;
 * - **desvincular** — limpa os dois lados.
 */
class VinculoDeConjuge
{
    /**
     * Aplica o cônjuge informado na ficha, refletindo do outro lado.
     *
     * `$conjugeId` nulo desfaz o vínculo.
     */
    public function sincronizar(Membro $membro, ?int $conjugeId): void
    {
        // Ninguém é cônjuge de si mesmo.
        if ($conjugeId === $membro->getKey()) {
            $conjugeId = null;
        }

        $anterior = $membro->conjuge_membro_id;

        if ($anterior === $conjugeId) {
            return;
        }

        DB::transaction(function () use ($membro, $conjugeId, $anterior): void {
            // Quem era cônjuge e deixou de ser fica sem o vínculo — não pode
            // continuar apontando para uma ficha que já não aponta de volta.
            if ($anterior !== null) {
                Membro::query()
                    ->whereKey($anterior)
                    ->update(['conjuge_membro_id' => null]);
            }

            $membro->conjuge_membro_id = $conjugeId;
            $membro->save();

            if ($conjugeId === null) {
                return;
            }

            $novo = Membro::query()->find($conjugeId);

            if (! $novo instanceof Membro) {
                return;
            }

            // O novo cônjuge podia estar vinculado a outra pessoa: aquele
            // vínculo também precisa cair, ou sobra um triângulo no banco.
            if ($novo->conjuge_membro_id !== null && $novo->conjuge_membro_id !== $membro->getKey()) {
                Membro::query()
                    ->whereKey($novo->conjuge_membro_id)
                    ->update(['conjuge_membro_id' => null]);
            }

            $novo->conjuge_membro_id = $membro->getKey();
            $novo->save();
        });
    }
}
