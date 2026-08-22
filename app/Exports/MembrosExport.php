<?php

namespace App\Exports;

use App\Models\Membro;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Exportacao da listagem de membros.
 *
 * Recebe a **consulta ja filtrada** da tela: o que o usuario ve na tabela e o
 * que sai na planilha. Usa `FromQuery` para nao carregar a base inteira em
 * memoria numa igreja com milhares de membros.
 *
 * Nao exporta filiacao, religiao do conjuge nem observacoes internas — dado
 * sensivel nao viaja em planilha que circula por e-mail (LGPD).
 *
 * @implements WithMapping<Membro>
 */
class MembrosExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    /** @param Builder<Membro> $consulta */
    public function __construct(private readonly Builder $consulta) {}

    /** @return Builder<Membro> */
    public function query(): Builder
    {
        return $this->consulta->orderBy('nome');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Nome',
            'Congregação',
            'Sexo',
            'Estado civil',
            'Nascimento',
            'Idade',
            'Celular',
            'E-mail',
            'Bairro',
            'Ocupação',
            'Forma de entrada',
            'Data do batismo',
            'Status',
        ];
    }

    /**
     * @param  Membro  $row
     * @return list<string|int|null>
     */
    public function map($row): array
    {
        return [
            $row->nome,
            $row->congregacao?->nome,
            $row->sexo?->rotulo() ?? '',
            $row->estado_civil?->rotulo(),
            $row->data_nascimento?->format('d/m/Y'),
            $row->idade(),
            $row->celular,
            $row->email,
            $row->bairro,
            $row->ocupacao_principal,
            $row->forma_entrada->rotulo(),
            $row->batismo_data?->format('d/m/Y'),
            $row->status->rotulo(),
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
