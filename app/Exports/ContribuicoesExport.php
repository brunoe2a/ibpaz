<?php

namespace App\Exports;

use App\Enums\FormaFinanceira;
use App\Models\Contribuicao;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/** @implements WithMapping<Contribuicao> */
class ContribuicoesExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    /** @param Builder<Contribuicao> $consulta */
    public function __construct(private readonly Builder $consulta) {}

    /** @return Builder<Contribuicao> */
    public function query(): Builder
    {
        return $this->consulta->with(['tipo:id,nome', 'membro:id,nome', 'visitante:id,nome'])->orderBy('data');
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Data', 'Pessoa', 'Tipo', 'Forma', 'Valor'];
    }

    /**
     * @param  Contribuicao  $linha
     * @return list<mixed>
     */
    public function map($linha): array
    {
        return [
            $linha->data->format('d/m/Y'),
            $linha->pessoaNome() ?? 'Anônima',
            $linha->tipo?->nome,
            FormaFinanceira::from($linha->forma)->rotulo(),
            (float) $linha->valor,
        ];
    }
}
