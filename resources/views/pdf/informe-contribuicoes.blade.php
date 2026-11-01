<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Informe de contribuições</title>
    @include('pdf._estilo-ficha')
    <style>
        table.l { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.l th { background: #f1f5f9; font-size: 8pt; text-transform: uppercase; text-align: left; padding: 5px 8px; border: 1px solid #e2e8f0; }
        table.l td { padding: 6px 8px; border: 1px solid #e2e8f0; font-size: 9.5pt; }
        .v { text-align: right; white-space: nowrap; }
        .t { font-weight: bold; }
        p { font-size: 10pt; }
    </style>
</head>
<body>
@php
    $moeda = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');
@endphp
<div class="cabecalho">
    @include('pdf._marca')
    <div class="subtitulo">{{ $membro->congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Informe de contribuições de {{ $ano }}</div>
</div>
<p>Contribuinte: <strong>{{ $membro->nome }}</strong></p>
<table class="l">
    <tr><th>Data</th><th>Tipo</th><th class="v">Valor</th></tr>
    @forelse ($contribuicoes as $c)
        <tr><td>{{ $c->data->format('d/m/Y') }}</td><td>{{ $c->tipo?->nome }}</td><td class="v">{{ $moeda((float) $c->valor) }}</td></tr>
    @empty
        <tr><td colspan="3">Nenhuma contribuição neste ano.</td></tr>
    @endforelse
    <tr class="t"><td colspan="2">Total</td><td class="v">{{ $moeda($total) }}</td></tr>
</table>
</body>
</html>
