<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** A mesma tabela do PDF da central, em planilha. */
class TabelaExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @param  list<string>  $colunas
     * @param  array<int, array<int, string>>  $linhas
     */
    public function __construct(private readonly array $colunas, private readonly array $linhas) {}

    /** @return array<int, array<int, string>> */
    public function array(): array
    {
        return $this->linhas;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->colunas;
    }
}
