<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\EbdAula;
use App\Services\Ebd\EscolaDominical;

/** Vai para o professor, nunca para o aluno. */
class AlunoFaltoso implements FonteDeLembretes
{
    public function __construct(private readonly EscolaDominical $ebd) {}

    public function tipo(): string
    {
        return 'ebd_faltoso';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        foreach (AulaSemChamada::titulares() as $professor) {
            $conta = $professor->getAttribute('conta');
            $ultima = EbdAula::query()->where('classe_id', $professor->classe_id)->where('periodo_id', $professor->periodo_id)->max('id');

            if ($conta === null || $ultima === null) {
                continue;
            }

            foreach ($this->ebd->precisamDeContato($professor->classe_id, $professor->periodo_id) as $matricula) {
                yield new Lembrete(
                    $matricula,
                    $conta,
                    'Aluno precisa de contato',
                    (string) $matricula->pessoaNome().' faltou às últimas aulas.',
                    route('portal.index'),
                    (string) $ultima,
                );
            }
        }
    }
}
