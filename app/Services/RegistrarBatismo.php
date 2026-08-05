<?php

namespace App\Services;

use App\Enums\FormaEntrada;
use App\Enums\StatusCandidato;
use App\Enums\StatusMembro;
use App\Models\CandidatoBatismo;
use App\Models\Membro;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Batizar um candidato — e, se ele quiser, transformá-lo em membro.
 *
 * O ponto do módulo inteiro é **não redigitar**: a ficha de batismo já tem os
 * mesmos dados pessoais, profissionais e de família da ficha de membro, então o
 * membro nasce copiado dela, com o bloco de batismo preenchido com a própria
 * IBPaz.
 *
 * Quem respondeu "não" em "deseja se tornar membro" é batizado mesmo assim —
 * só não vira membro. O batismo é do candidato; a membresia é uma decisão dele.
 */
class RegistrarBatismo
{
    public function __construct(
        private readonly GerenciarStatusDoMembro $status,
    ) {}

    public function registrar(
        CandidatoBatismo $candidato,
        string $local,
        Carbon $data,
        ?User $responsavel = null,
    ): ?Membro {
        return DB::transaction(function () use ($candidato, $local, $data, $responsavel): ?Membro {
            $candidato->batismo_local = $local;
            $candidato->batismo_data = $data;
            $candidato->status = StatusCandidato::Batizado;

            // Já virou membro numa execução anterior: não criar outra ficha.
            if ($candidato->membro_id !== null) {
                $candidato->save();

                return $candidato->membro;
            }

            if (! $candidato->deseja_ser_membro) {
                $candidato->save();

                return null;
            }

            $membro = $this->criarMembro($candidato, $local, $data);

            $candidato->membro_id = $membro->getKey();
            $candidato->save();

            $this->status->registrarEntrada($membro, $responsavel);

            return $membro;
        });
    }

    private function criarMembro(CandidatoBatismo $candidato, string $local, Carbon $data): Membro
    {
        $membro = new Membro;

        foreach (CandidatoBatismo::camposComuns() as $campo) {
            $membro->{$campo} = $candidato->{$campo};
        }

        $membro->congregacao_id = $candidato->congregacao_id;
        $membro->status = StatusMembro::Ativo;
        $membro->forma_entrada = FormaEntrada::Batismo;
        $membro->data_recebimento = $data;

        // O bloco "Batismo" da ficha de membro descreve este batismo.
        $membro->batismo_data = $data;
        $membro->batismo_igreja = 'Igreja Batista da Paz';
        $membro->batismo_cidade = $candidato->congregacao?->cidade;
        $membro->batismo_estado = $candidato->congregacao?->estado;

        // `batismo_local` é o lugar físico (rio, templo, piscina) — vai para as
        // observações porque a ficha de membro não tem campo equivalente.
        $membro->observacoes = trim("Batizado em {$local}.\n".(string) $membro->observacoes);

        $membro->save();

        foreach ($candidato->filhos as $filho) {
            $membro->filhos()->create([
                'nome' => $filho->nome,
                'data_nascimento' => $filho->data_nascimento,
            ]);
        }

        return $membro;
    }
}
