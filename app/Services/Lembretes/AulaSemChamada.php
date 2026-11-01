<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\EbdAula;
use App\Models\EbdClasseProfessor;
use App\Models\User;
use Illuminate\Support\Collection;

/** Domingo a tarde, para o titular de classe sem chamada. */
class AulaSemChamada implements FonteDeLembretes
{
    private const HORA = 13;

    public function tipo(): string
    {
        return 'ebd_sem_chamada';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $agora = now('America/Cuiaba');

        if (! $agora->isSunday() || (int) $agora->format('G') < self::HORA) {
            return;
        }

        $data = $agora->toDateString();
        $comChamada = EbdAula::query()->whereDate('data', $data)->whereHas('presencas')->pluck('classe_id')->flip();

        foreach (self::titulares() as $professor) {
            $conta = $professor->getAttribute('conta');

            if (! $comChamada->has($professor->classe_id) && $conta !== null) {
                yield new Lembrete(
                    $professor,
                    $conta,
                    'Chamada da EBD',
                    'A chamada de hoje ainda não foi lançada.',
                    route('portal.index'),
                    $data,
                );
            }
        }
    }

    /** @return Collection<int, EbdClasseProfessor> */
    public static function titulares(): Collection
    {
        $professores = EbdClasseProfessor::query()
            ->where('papel', 'titular')
            ->whereHas('periodo', fn ($q) => $q->where('status', 'ativo'))
            ->get();

        $contas = User::query()->whereIn('membro_id', $professores->pluck('membro_id'))->where('ativo', true)->get()->keyBy('membro_id');

        return $professores->each(fn (EbdClasseProfessor $p) => $p->setAttribute('conta', $contas[$p->membro_id] ?? null));
    }
}
