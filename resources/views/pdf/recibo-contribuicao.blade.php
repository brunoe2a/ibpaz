<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Recibo de contribuição</title>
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
    <div class="subtitulo">{{ $contribuicao->congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Recibo de contribuição nº {{ $contribuicao->id }}</div>
</div>
<p>Recebemos de <strong>{{ $contribuicao->pessoaNome() ?? 'contribuinte anônimo' }}</strong> o valor de
<strong>{{ $moeda((float) $contribuicao->valor) }}</strong>, referente a {{ $contribuicao->tipo?->nome }},
em {{ $contribuicao->data->format('d/m/Y') }}.</p>
</body>
</html>
