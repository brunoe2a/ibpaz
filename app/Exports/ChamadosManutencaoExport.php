<?php

namespace App\Exports;

use App\Models\ChamadoManutencao;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Chamados de manutenção, com os filtros da tela aplicados.
 *
 * O custo vai na planilha porque é ele que a tesouraria quer somar por setor e
 * por período.
 *
 * @implements WithMapping<ChamadoManutencao>
 */
class ChamadosManutencaoExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    /** @param Builder<ChamadoManutencao> $consulta */
    public function __construct(private readonly Builder $consulta) {}

    /** @return Builder<ChamadoManutencao> */
    public function query(): Builder
    {
        return $this->consulta->naOrdemDaFila();
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Chamado',
            'Setor',
            'Prioridade',
            'Status',
            'Responsável',
            'Abertura',
            'Previsão',
            'Conclusão',
            'Custo (R$)',
        ];
    }

    /**
     * @param  ChamadoManutencao  $row
     * @return list<string|float|null>
     */
    public function map($row): array
    {
        return [
            $row->titulo,
            $row->setor?->nome,
            $row->prioridade->rotulo(),
            $row->status->rotulo(),
            $row->responsavel?->name,
            $row->data_abertura->format('d/m/Y'),
            $row->data_prevista?->format('d/m/Y'),
            $row->data_conclusao?->format('d/m/Y'),
            $row->custo === null ? null : (float) $row->custo,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
