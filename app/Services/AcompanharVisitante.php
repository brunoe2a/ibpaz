<?php

namespace App\Services;

use App\Enums\SituacaoVisitante;
use App\Enums\TipoAcompanhamento;
use App\Models\User;
use App\Models\Visitante;
use Illuminate\Support\Facades\DB;

/**
 * Visita e contato mudam mais de uma coisa no visitante, e os dois caminhos de entrada
 * (recepcao e link publico) precisam fazer isso do mesmo jeito.
 */
class AcompanharVisitante
{
    public function registrarVisita(Visitante $visitante, string $data, ?string $ocasiao, ?User $autor): void
    {
        DB::transaction(function () use ($visitante, $data, $ocasiao, $autor): void {
            $visitante->visitas()->firstOrCreate(
                ['data' => $data],
                ['ocasiao' => $ocasiao, 'registrado_por' => $autor?->id],
            );

            $visitante->fill([
                'ultima_visita_em' => max($visitante->ultima_visita_em?->toDateString(), $data),
                'primeira_visita_em' => $visitante->primeira_visita_em ?? $data,
            ]);

            // Voltou depois de sumir: quem nao retornava agora retornou.
            if ($visitante->situacao === SituacaoVisitante::SemRetorno) {
                $visitante->situacao = SituacaoVisitante::EmAcompanhamento;
            }

            $visitante->save();
        });
    }

    /** @param array{data: string, tipo: string, resultado?: string|null, proximo_contato_em?: string|null} $dados */
    public function registrarContato(Visitante $visitante, array $dados, ?User $autor): void
    {
        DB::transaction(function () use ($visitante, $dados, $autor): void {
            $visitante->acompanhamentos()->create([...$dados, 'autor_id' => $autor?->id]);

            $visitante->fill([
                'ultimo_contato_em' => max($visitante->ultimo_contato_em?->toDateString(), $dados['data']),
            ]);

            if ($visitante->situacao === SituacaoVisitante::Novo) {
                $visitante->situacao = SituacaoVisitante::EmAcompanhamento;
            }

            $visitante->save();
        });
    }

    /** Dado que veio pelo link publico e nao bate fica como nota, para a recepcao conferir. */
    public function anotarDivergencia(Visitante $visitante, string $texto): void
    {
        $visitante->acompanhamentos()->create([
            'data' => now('America/Cuiaba')->toDateString(),
            'tipo' => TipoAcompanhamento::Outro,
            'resultado' => $texto,
        ]);
    }
}
