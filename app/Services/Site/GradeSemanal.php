<?php

namespace App\Services\Site;

use App\Models\ProgramacaoSerie;
use App\Support\DiasDaSemana;
use Illuminate\Support\Collection;

/**
 * Transforma as series recorrentes na grade que o site mostra. Semanais agrupam por dia;
 * quinzenais ficam numa lista a parte; mensais da mesma atividade (titulo, dia e hora
 * iguais) viram um item so: "1ª e 3ª sexta-feira". Horas diferentes nunca se fundem.
 */
final class GradeSemanal
{
    /**
     * @param  Collection<int, ProgramacaoSerie>  $series
     * @return array{
     *     semanal: list<array{dia_semana: int, dia_semana_rotulo: string, itens: list<array<string, mixed>>}>,
     *     quinzenal: list<array<string, mixed>>,
     *     mensal: list<array{titulo: string, tipo: string, dia_semana: int, semanas_do_mes: list<int>, rotulo: string, hora_inicio: ?string, hora_fim: ?string, ministerio: array{id: int, nome: string}|null}>
     * }
     */
    public static function montar(Collection $series): array
    {
        $semanais = $series->filter(fn (ProgramacaoSerie $s): bool => $s->frequencia === 'semanal');
        $quinzenais = $series->filter(fn (ProgramacaoSerie $s): bool => $s->frequencia === 'quinzenal');
        $mensais = $series->filter(fn (ProgramacaoSerie $s): bool => $s->frequencia === 'mensal');

        return [
            'semanal' => self::porDia($semanais),
            'quinzenal' => array_values(self::ordenar($quinzenais)
                ->map(fn (ProgramacaoSerie $s): array => [
                    'dia_semana' => $s->dia_semana,
                    'dia_semana_rotulo' => (string) DiasDaSemana::rotulo($s->dia_semana),
                    ...self::item($s),
                ])
                ->all()),
            'mensal' => self::fundirMensais($mensais),
        ];
    }

    /**
     * @param  Collection<int, ProgramacaoSerie>  $series
     * @return list<array{dia_semana: int, dia_semana_rotulo: string, itens: list<array<string, mixed>>}>
     */
    private static function porDia(Collection $series): array
    {
        return array_values(self::ordenar($series)
            ->groupBy('dia_semana')
            ->map(fn (Collection $doDia, int|string $dia): array => [
                'dia_semana' => (int) $dia,
                'dia_semana_rotulo' => (string) DiasDaSemana::rotulo((int) $dia),
                'itens' => array_values($doDia->map(fn (ProgramacaoSerie $s): array => self::item($s))->all()),
            ])
            ->all());
    }

    /**
     * @param  Collection<int, ProgramacaoSerie>  $series
     * @return list<array{titulo: string, tipo: string, dia_semana: int, semanas_do_mes: list<int>, rotulo: string, hora_inicio: ?string, hora_fim: ?string, ministerio: array{id: int, nome: string}|null}>
     */
    private static function fundirMensais(Collection $series): array
    {
        return array_values(self::ordenar($series)
            ->groupBy(fn (ProgramacaoSerie $s): string => $s->titulo.'|'.$s->dia_semana.'|'.self::hora($s->hora_inicio))
            ->map(function (Collection $grupo): array {
                /** @var ProgramacaoSerie $base */
                $base = $grupo->first();
                // Sem semana definida o gerador assume a primeira.
                $semanas = $grupo->map(fn (ProgramacaoSerie $s): int => $s->semana_do_mes ?? 1)->unique()->sort()->values()->all();
                $semanas = array_values($semanas);

                return [
                    'titulo' => $base->titulo,
                    'tipo' => $base->tipo->value,
                    'dia_semana' => $base->dia_semana,
                    'semanas_do_mes' => $semanas,
                    'rotulo' => self::rotulo($base->dia_semana, $semanas),
                    'hora_inicio' => self::hora($base->hora_inicio),
                    'hora_fim' => self::hora($base->hora_fim),
                    'ministerio' => self::ministerio($base),
                ];
            })
            ->all());
    }

    /**
     * @param  list<int>  $semanas
     */
    private static function rotulo(int $dia, array $semanas): string
    {
        $nome = mb_strtolower((string) DiasDaSemana::rotulo($dia));
        // Dia que termina em "-feira" e feminino; sabado e domingo, masculino.
        $sufixo = str_ends_with($nome, 'feira') ? 'ª' : 'º';
        $ordinais = array_map(fn (int $n): string => $n.$sufixo, $semanas);
        $ultimo = array_pop($ordinais);
        $lista = $ordinais === [] ? $ultimo : implode(', ', $ordinais).' e '.$ultimo;

        return $lista.' '.$nome;
    }

    /**
     * @param  Collection<int, ProgramacaoSerie>  $series
     * @return Collection<int, ProgramacaoSerie>
     */
    private static function ordenar(Collection $series): Collection
    {
        // Sem hora vai para o fim do dia.
        return $series->sortBy([
            ['dia_semana', 'asc'],
            fn (ProgramacaoSerie $a, ProgramacaoSerie $b): int => strcmp(self::hora($a->hora_inicio) ?? '99:99', self::hora($b->hora_inicio) ?? '99:99'),
            ['titulo', 'asc'],
        ])->values();
    }

    /** @return array{titulo: string, tipo: string, hora_inicio: ?string, hora_fim: ?string, ministerio: array{id: int, nome: string}|null} */
    private static function item(ProgramacaoSerie $s): array
    {
        return [
            'titulo' => $s->titulo,
            'tipo' => $s->tipo->value,
            'hora_inicio' => self::hora($s->hora_inicio),
            'hora_fim' => self::hora($s->hora_fim),
            'ministerio' => self::ministerio($s),
        ];
    }

    /**
     * Mesmo formato da agenda, para o site tratar ministerio de um jeito so.
     *
     * @return array{id: int, nome: string}|null
     */
    private static function ministerio(ProgramacaoSerie $s): ?array
    {
        $departamento = $s->departamento;

        return $departamento === null ? null : ['id' => $departamento->id, 'nome' => $departamento->nome];
    }

    private static function hora(?string $hora): ?string
    {
        return $hora === null || $hora === '' ? null : substr($hora, 0, 5);
    }
}
