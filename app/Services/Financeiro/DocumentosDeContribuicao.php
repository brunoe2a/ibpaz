<?php

namespace App\Services\Financeiro;

use App\Models\Contribuicao;
use App\Models\Membro;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentoPdf;

/** Recibo e informe saem iguais na tesouraria, no portal, no e-mail e no acompanhamento. */
class DocumentosDeContribuicao
{
    /** `$nome` e o que a pessoa digitou no link publico: nao liga a ninguem. */
    public function recibo(Contribuicao $contribuicao, ?string $nome = null): DocumentoPdf
    {
        return Pdf::loadView('pdf.recibo-contribuicao', [
            'contribuicao' => $contribuicao->load(['tipo', 'congregacao']),
            'nome' => $nome ?? $contribuicao->pessoaNome(),
        ])->setPaper('a5');
    }

    public function informe(Membro $membro, int $ano): DocumentoPdf
    {
        $contribuicoes = Contribuicao::query()->validas()->where('membro_id', $membro->id)
            ->whereYear('data', $ano)
            ->with('tipo:id,nome')
            ->orderBy('data')
            ->get();

        return Pdf::loadView('pdf.informe-contribuicoes', [
            'membro' => $membro->load('congregacao:id,nome'),
            'ano' => $ano,
            'contribuicoes' => $contribuicoes,
            'total' => $contribuicoes->sum(fn (Contribuicao $c): int => (int) round((float) $c->valor * 100)) / 100,
        ])->setPaper('a4');
    }
}
