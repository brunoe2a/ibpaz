<?php

namespace App\Exports;

use App\Models\Evento;
use App\Models\EventoInscricao;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Inscritos de um evento — a lista que a recepção leva impressa.
 *
 * @implements WithMapping<EventoInscricao>
 */
class InscritosEventoExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(private readonly Evento $evento) {}

    /** @return Builder<EventoInscricao> */
    public function query(): Builder
    {
        return EventoInscricao::query()
            ->where('evento_id', $this->evento->getKey())
            ->with('membro:id,nome,celular,email')
            ->orderBy('id');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Nome', 'Tipo', 'Telefone', 'Inscrição', 'Valor pago (R$)', 'Pagamento', 'Situação'];
    }

    /**
     * @param  EventoInscricao  $row
     * @return list<string|float|null>
     */
    public function map($row): array
    {
        return [
            $row->nome(),
            $row->membro_id === null ? 'Visitante' : 'Membro',
            $row->membro_id === null ? $row->telefone_visitante : $row->membro->celular,
            $row->data_inscricao->format('d/m/Y'),
            (float) $row->valor_pago,
            $row->forma_pagamento,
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
