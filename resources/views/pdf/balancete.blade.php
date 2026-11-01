<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Balancete</title>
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
    <div class="subtitulo">{{ $congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Balancete de {{ $mes->format('m/Y') }}</div>
</div>
<table class="l">
    <tr><th>Código</th><th>Conta</th><th>Tipo</th><th class="v">Total</th></tr>
    @forelse ($balancete['linhas'] as $linha)
        <tr>
            <td>{{ $linha['codigo'] }}</td>
            <td>{{ $linha['nome'] }}</td>
            <td>{{ $linha['tipo'] === 'receita' ? 'Receita' : 'Despesa' }}</td>
            <td class="v">{{ $moeda($linha['total']) }}</td>
        </tr>
    @empty
        <tr><td colspan="4">Sem movimento neste mês.</td></tr>
    @endforelse
    <tr class="t"><td colspan="3">Receitas</td><td class="v">{{ $moeda($balancete['resultado']['receitas']) }}</td></tr>
    <tr class="t"><td colspan="3">Despesas</td><td class="v">{{ $moeda($balancete['resultado']['despesas']) }}</td></tr>
    <tr class="t"><td colspan="3">Resultado</td><td class="v">{{ $moeda($balancete['resultado']['resultado']) }}</td></tr>
</table>
<table class="l">
    <tr><th>Conta</th><th class="v">Saldo atual</th></tr>
    @foreach ($contas as $conta)
        <tr><td>{{ $conta['nome'] }}</td><td class="v">{{ $moeda((float) $conta['saldo']) }}</td></tr>
    @endforeach
</table>
</body>
</html>
