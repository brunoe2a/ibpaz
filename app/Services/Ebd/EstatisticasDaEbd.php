<?php

namespace App\Services\Ebd;

use App\Models\EbdAula;
use App\Models\EbdClasse;
use App\Models\EbdMatricula;
use App\Models\EbdPeriodo;
use App\Models\EbdPresenca;
use App\Models\Membro;

class EstatisticasDaEbd
{
    /** @return list<array<string, mixed>> uma linha por classe, no domingo */
    public function quadro(int $congregacaoId, string $data): array
    {
        $classes = EbdClasse::query()->where('congregacao_id', $congregacaoId)->where('ativa', true)->orderBy('ordem')->get();
        $aulas = EbdAula::query()->whereDate('data', $data)->whereIn('classe_id', $classes->pluck('id'))->withCount([
            'presencas as presentes' => fn ($q) => $q->where('status', 'presente'),
            'presencas as chamada',
        ])->get()->keyBy('classe_id');

        return array_values($classes->map(function (EbdClasse $classe) use ($aulas): array {
            $aula = $aulas[$classe->id] ?? null;
            $presentes = (int) ($aula?->getAttribute('presentes') ?? 0);
            $chamada = (int) ($aula?->getAttribute('chamada') ?? 0);

            return [
                'classe' => $classe->nome,
                'matriculados' => $chamada,
                'presentes' => $presentes,
                'ausentes' => $chamada - $presentes,
                'visitantes' => $aula->visitantes_qtd ?? 0,
                'biblias' => $aula->biblias_qtd ?? 0,
                'revistas' => $aula->revistas_qtd ?? 0,
                'oferta' => (float) ($aula->oferta ?? 0),
                'percentual' => $chamada === 0 ? null : round($presentes / $chamada * 100, 1),
            ];
        })->all());
    }

    /** Null sem chamada: ainda nao houve aula e diferente de faltar a todas. */
    public function frequenciaDoPeriodo(EbdPeriodo $periodo, ?int $classeId = null): ?float
    {
        $presencas = EbdPresenca::query()
            ->where('status', '!=', 'justificada')
            ->whereIn('aula_id', EbdAula::query()->where('periodo_id', $periodo->id)
                ->when($classeId !== null, fn ($q) => $q->where('classe_id', $classeId))->select('id'))
            ->pluck('status');

        return $presencas->isEmpty()
            ? null
            : round($presencas->filter(fn (string $s): bool => $s === 'presente')->count() / $presencas->count() * 100, 1);
    }

    /** @return list<array<string, mixed>> */
    public function historicoDoMembro(Membro $membro): array
    {
        return array_values(EbdMatricula::query()->where('membro_id', $membro->id)
            ->with(['classe:id,nome', 'periodo:id,nome', 'presencas:id,matricula_id,status'])
            ->latest('data')
            ->get()
            ->map(fn (EbdMatricula $m): array => [
                'id' => $m->id,
                'classe' => $m->classe?->nome,
                'periodo' => $m->periodo?->nome,
                'status' => EbdMatricula::ROTULOS_STATUS[$m->status],
                'percentual' => $m->percentual(),
            ])
            ->all());
    }
}
