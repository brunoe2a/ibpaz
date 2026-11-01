<?php

namespace App\Services\Infantil;

use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\InfantilCheckin;
use App\Models\Membro;

/** O que o portal mostra: so as criancas com vinculo de responsavel da ficha logada. */
class FilhosDoMembro
{
    public function __construct(private readonly CredencialDoResponsavel $credencial) {}

    /** @return array{criancas: list<array<string, mixed>>, credencial: string|null} */
    public function resumo(Membro $membro): array
    {
        $vinculos = CriancaResponsavel::query()->where('membro_id', $membro->id)->get()->keyBy('crianca_id');
        $criancas = Crianca::query()->whereIn('id', $vinculos->keys())
            ->with(['responsaveis.membro:id,nome', 'responsaveis.visitante:id,nome'])
            ->orderBy('nome')
            ->get();

        $hoje = now('America/Cuiaba')->toDateString();
        $salas = InfantilCheckin::query()
            ->whereIn('crianca_id', $vinculos->keys())
            ->whereNull('checkout_em')
            ->whereHas('sessao', fn ($q) => $q->whereDate('data', $hoje))
            ->with('sala:id,nome')
            ->get()
            ->mapWithKeys(fn (InfantilCheckin $c): array => [$c->crianca_id => $c->sala?->nome]);

        return [
            'criancas' => array_values($criancas->map(function (Crianca $crianca) use ($vinculos, $salas): array {
                $principal = (bool) $vinculos[$crianca->id]->principal;

                return [
                    'id' => $crianca->id,
                    'nome' => $crianca->nome,
                    'data_nascimento' => $crianca->data_nascimento?->toDateString(),
                    'principal' => $principal,
                    'sala_hoje' => $salas[$crianca->id] ?? null,
                    'consentimento' => $crianca->completa(),
                    'autoriza_imagem' => $crianca->autoriza_imagem,
                    'alergias' => $principal ? $crianca->alergias : null,
                    'medicamentos' => $principal ? $crianca->medicamentos : null,
                    'necessidades_especiais' => $principal ? $crianca->necessidades_especiais : null,
                    'responsaveis' => $crianca->responsaveis->map(fn (CriancaResponsavel $r): array => [
                        'id' => $r->id,
                        'nome' => $r->nomeExibido(),
                        'pode_retirar' => $r->pode_retirar,
                    ])->all(),
                ];
            })->all()),
            'credencial' => $criancas->isEmpty() ? null : $this->credencial->svgDataUri($membro),
        ];
    }
}
