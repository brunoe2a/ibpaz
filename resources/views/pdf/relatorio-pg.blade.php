<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório do PG</title>
    @include('pdf._estilo-ficha')
    <style>
        table.l { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.l th, table.l td { padding: 6px 8px; border: 1px solid #e2e8f0; font-size: 9.5pt; text-align: left; }
        table.l th { background: #f1f5f9; font-size: 8pt; text-transform: uppercase; }
        h3 { font-size: 10pt; margin: 14px 0 4px; }
        p { font-size: 10pt; white-space: pre-line; }
    </style>
</head>
<body>
<div class="cabecalho">
    @include('pdf._marca')
    <div class="subtitulo">{{ $grupo->nome }}</div>
    <div class="documento">Relatório de {{ $reuniao->data->format('d/m/Y') }}</div>
</div>

<p>Líder: {{ $lider ?? 'Não informado' }}</p>

@if ($reuniao->realizada)
    <p>Tema: {{ $reuniao->tema->titulo ?? $reuniao->tema_livre ?? 'Não informado' }}</p>
    <table class="l">
        <tr><th>Crentes +12</th><th>Crentes -12</th><th>Não crentes +12</th><th>Não crentes -12</th><th>Total</th></tr>
        <tr>
            <td>{{ $reuniao->crentes_maiores_12 }}</td><td>{{ $reuniao->crentes_menores_12 }}</td>
            <td>{{ $reuniao->nao_crentes_maiores_12 }}</td><td>{{ $reuniao->nao_crentes_menores_12 }}</td>
            <td>{{ $reuniao->total }}</td>
        </tr>
    </table>
    @if ($presentes !== [])
        <h3>Presentes ({{ count($presentes) }})</h3>
        <p>{{ implode(', ', $presentes) }}</p>
    @endif
    @if ($reuniao->obs_licao)
        <h3>Impressões sobre a lição</h3>
        <p>{{ $reuniao->obs_licao }}</p>
    @endif
    @if ($veOracao && $reuniao->obs_presenca)
        <h3>Observações sobre a presença</h3>
        <p>{{ $reuniao->obs_presenca }}</p>
    @endif
    @if ($veOracao && $reuniao->pedidos_oracao)
        <h3>Pedidos de oração</h3>
        <p>{{ $reuniao->pedidos_oracao }}</p>
    @endif
@else
    <p>Reunião não realizada: {{ $reuniao->motivo_nao_realizada }}</p>
@endif
</body>
</html>
