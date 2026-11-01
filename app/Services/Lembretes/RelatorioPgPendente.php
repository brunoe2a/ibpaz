<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\PequenoGrupo;
use App\Models\PgReuniao;
use App\Models\User;
use App\Services\Pg\PequenosGrupos;
use Carbon\CarbonImmutable;

/** Dois dias depois do dia do PG, so para o lider, uma vez por reuniao. */
class RelatorioPgPendente implements FonteDeLembretes
{
    private const DIAS = 2;

    public function __construct(private readonly PequenosGrupos $pgs) {}

    public function tipo(): string
    {
        return 'pg_relatorio';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $hoje = CarbonImmutable::parse(now('America/Cuiaba')->toDateString());
        $grupos = PequenoGrupo::query()->emAtividade()->whereNotNull('dia_semana')->with('lideres')->get();

        foreach ($grupos as $grupo) {
            $data = $this->pgs->ultimaData($grupo);
            $titular = $grupo->liderTitular();

            if ($data === null || $titular === null || CarbonImmutable::parse($data)->diffInDays($hoje) < self::DIAS) {
                continue;
            }

            $lancado = PgReuniao::query()->where('pequeno_grupo_id', $grupo->id)->whereDate('data', $data)->exists();
            $conta = User::query()->where('membro_id', $titular->membro_id)->where('ativo', true)->first();

            if (! $lancado && $conta !== null) {
                yield new Lembrete($grupo, $conta, 'Relatório do PG', "O relatório de {$grupo->nome} ainda não foi lançado.", route('portal.index'), $data);
            }
        }
    }
}
