<?php

namespace App\Exports;

use App\Models\Departamento;
use App\Models\DepartamentoParticipante;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lista de participantes de um departamento — a planilha que o líder leva
 * impressa para a reunião.
 *
 * Inclui quem já saiu (com a data), porque o histórico é o que responde
 * "quem passou por aqui" numa conversa de liderança.
 *
 * @implements WithMapping<DepartamentoParticipante>
 */
class ParticipantesDepartamentoExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(private readonly Departamento $departamento) {}

    /** @return Builder<DepartamentoParticipante> */
    public function query(): Builder
    {
        return DepartamentoParticipante::query()
            ->where('departamento_id', $this->departamento->getKey())
            ->with('membro:id,nome,celular,email')
            ->orderByRaw('data_saida IS NOT NULL')
            ->orderBy('id');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Membro', 'Função', 'Celular', 'E-mail', 'Entrada', 'Saída', 'Situação'];
    }

    /**
     * @param  DepartamentoParticipante  $row
     * @return list<string|null>
     */
    public function map($row): array
    {
        return [
            $row->membro?->nome,
            $row->funcao,
            $row->membro?->celular,
            $row->membro?->email,
            $row->data_entrada->format('d/m/Y'),
            $row->data_saida?->format('d/m/Y'),
            $row->estaAtivo() ? 'Ativo' : 'Saiu',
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
