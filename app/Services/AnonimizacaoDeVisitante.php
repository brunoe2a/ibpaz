<?php

namespace App\Services;

use App\Enums\SituacaoVisitante;
use App\Models\Visitante;
use App\Support\VinculosDePessoa;
use Illuminate\Support\Facades\DB;

/**
 * Apaga o que identifica o visitante e guarda os numeros, como `ibpaz:anonimizar-membro`.
 * Atende o pedido do titular e a retencao de quem nao voltou.
 */
class AnonimizacaoDeVisitante
{
    public function anonimizar(Visitante $visitante): void
    {
        DB::transaction(function () use ($visitante): void {
            VinculosDePessoa::anonimizar('visitante_id', $visitante->id);

            $visitante->visitas()->update(['ocasiao' => null]);
            $visitante->acompanhamentos()->update(['resultado' => null]);

            // Sem o log automatico: ele gravaria os valores antigos que acabaram de sair.
            activity()->withoutLogging(function () use ($visitante): void {
                $visitante->forceFill([
                    'nome' => "Visitante anonimizado #{$visitante->id}",
                    'situacao' => SituacaoVisitante::SemRetorno,
                    'sexo' => null,
                    'data_nascimento' => null,
                    'celular' => null,
                    'email' => null,
                    'bairro' => null,
                    'cidade' => null,
                    'como_conheceu' => null,
                    'convidado_por_membro_id' => null,
                    'igreja_de_origem' => null,
                    'responsavel_user_id' => null,
                    'aceita_contato' => false,
                    'consentimento_ip' => null,
                    'observacoes' => null,
                    'anonimizado_em' => now(),
                ])->save();

                $visitante->delete();
            });

            activity('visitante')
                ->performedOn($visitante)
                ->log('Cadastro anonimizado (LGPD)');
        });
    }
}
