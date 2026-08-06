<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Financeiro — {{ $evento->nome }}</title>
    @include('pdf._estilo-ficha')
    <style>
        table.lancamentos { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lancamentos th {
            background: #f1f5f9;
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            text-align: left;
            padding: 5px 8px;
            border: 1px solid #e2e8f0;
        }
        table.lancamentos td { padding: 6px 8px; border: 1px solid #e2e8f0; font-size: 9.5pt; }
        .valor { text-align: right; white-space: nowrap; }
        .entrada { color: #059669; }
        .saida { color: #dc2626; }

        .totais { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .totais td {
            padding: 9px 12px;
            border: 1px solid #cbd5e1;
            font-size: 11pt;
        }
        .totais .rotulo-total {
            font-size: 8pt;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }
        .saldo-positivo { color: #059669; font-weight: bold; }
        .saldo-negativo { color: #dc2626; font-weight: bold; }
        .vazio { text-align: center; padding: 30px; color: #94a3b8; }
    </style>
</head>
<body>

@php
    $moeda = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');
@endphp

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $evento->congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Entradas e Saídas — {{ $evento->nome }}</div>
    <div style="font-size: 9pt; color: #64748b; margin-top: 3px">
        {{ $evento->data_inicio->format('d/m/Y') }}
        @if (! $evento->data_fim->isSameDay($evento->data_inicio))
            a {{ $evento->data_fim->format('d/m/Y') }}
        @endif
    </div>
</div>

<table class="totais">
    <tr>
        <td style="width: 33%">
            <div class="rotulo-total">Entradas</div>
            <div class="entrada">{{ $moeda($resumo['entradas']) }}</div>
        </td>
        <td style="width: 33%">
            <div class="rotulo-total">Saídas</div>
            <div class="saida">{{ $moeda($resumo['saidas']) }}</div>
        </td>
        <td style="width: 34%">
            <div class="rotulo-total">Saldo</div>
            <div class="{{ $resumo['saldo'] >= 0 ? 'saldo-positivo' : 'saldo-negativo' }}">
                {{ $moeda($resumo['saldo']) }}
            </div>
        </td>
    </tr>
</table>

@if (count($resumo['por_categoria']) > 0)
    <div class="secao">
        <div class="secao-titulo">Por categoria</div>
        <table class="lancamentos">
            <thead>
                <tr>
                    <th>Categoria</th>
                    <th class="valor" style="width: 120px">Entradas</th>
                    <th class="valor" style="width: 120px">Saídas</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($resumo['por_categoria'] as $linha)
                    <tr>
                        <td>{{ $linha['categoria'] }}</td>
                        <td class="valor entrada">{{ $moeda($linha['entradas']) }}</td>
                        <td class="valor saida">{{ $moeda($linha['saidas']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="secao">
    <div class="secao-titulo">Lançamentos</div>

    @if ($evento->movimentos->isEmpty())
        <p class="vazio">Nenhum lançamento registrado.</p>
    @else
        <table class="lancamentos">
            <thead>
                <tr>
                    <th style="width: 70px">Data</th>
                    <th style="width: 70px">Tipo</th>
                    <th style="width: 90px">Categoria</th>
                    <th>Descrição</th>
                    <th class="valor" style="width: 110px">Valor</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($evento->movimentos as $movimento)
                    <tr>
                        <td>{{ $movimento->data->format('d/m/Y') }}</td>
                        <td>{{ $movimento->tipo->rotulo() }}</td>
                        <td>{{ $movimento->categoria->rotulo() }}</td>
                        <td>{{ $movimento->descricao }}</td>
                        <td class="valor {{ $movimento->tipo->value === 'entrada' ? 'entrada' : 'saida' }}">
                            {{ $movimento->tipo->value === 'entrada' ? '+' : '−' }}
                            {{ $moeda((float) $movimento->valor) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="rodape" style="margin-top: 16px">
    Emitido em {{ now()->format('d/m/Y H:i') }} · Sistema IBPaz
</div>

</body>
</html>
