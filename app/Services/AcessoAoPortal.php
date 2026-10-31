<?php

namespace App\Services;

use App\Exceptions\AcessoAoPortalIndisponivel;
use App\Models\Membro;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Abre o portal para um membro.
 *
 * Quem já tem conta com o mesmo e-mail (o pastor, a secretária) só ganha o
 * vínculo com a ficha e mantém papel e senha. Para os demais nasce um usuário
 * com o papel `membro`, sem nenhuma permissão de módulo, e a senha temporária é
 * devolvida para a secretaria entregar. Liberar de novo gera outra senha, para
 * quem perdeu a primeira. O e-mail vem da ficha: é ele que permite à pessoa
 * trocar a senha depois por "Esqueci minha senha".
 */
class AcessoAoPortal
{
    /**
     * Devolve a senha temporária, ou null se o acesso foi só vinculado.
     *
     * @throws AcessoAoPortalIndisponivel
     */
    public function liberar(Membro $membro, User $liberadoPor): ?string
    {
        $email = trim((string) $membro->email);

        if ($email === '') {
            throw new AcessoAoPortalIndisponivel('Cadastre o e-mail na ficha antes de liberar o portal.');
        }

        $existente = User::withTrashed()->where('email', $email)->first();

        if ($existente !== null && ($existente->trashed() || ($existente->membro_id !== null && $existente->membro_id !== $membro->id))) {
            throw new AcessoAoPortalIndisponivel('Este e-mail já pertence a outro acesso. Corrija a ficha ou fale com o administrador.');
        }

        $senha = DB::transaction(function () use ($membro, $existente, $email): ?string {
            $senha = Str::password(12);

            if ($existente !== null) {
                $soDoPortal = $existente->membro_id === $membro->id && $existente->ehSomenteMembro();

                if ($soDoPortal) {
                    $existente->forceFill(['password' => Hash::make($senha)])->save();

                    return $senha;
                }

                $existente->forceFill(['membro_id' => $membro->id])->save();

                return null;
            }

            $usuario = new User([
                'name' => $membro->nome,
                'email' => $email,
                'password' => Hash::make($senha),
                'congregacao_id' => $membro->congregacao_id,
                'membro_id' => $membro->id,
                'ativo' => true,
            ]);
            // O e-mail veio da ficha conferida pela secretaria. Sem isto o
            // middleware `verified` trancaria a pessoa fora do portal.
            $usuario->forceFill(['email_verified_at' => now()])->save();
            $usuario->assignRole(Permissoes::PAPEL_MEMBRO);

            return $senha;
        });

        activity('membro')
            ->performedOn($membro)
            ->causedBy($liberadoPor)
            ->log('Acesso ao portal do membro liberado');

        return $senha;
    }
}
