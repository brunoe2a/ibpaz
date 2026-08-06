<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Lista de Presença — {{ $evento->nome }}</title>
    @include('pdf._estilo-ficha')
    <style>
        /* Esta lista é impressa para ser assinada à mão — daí a coluna de
           assinatura larga e as linhas altas. */
        table.presenca { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.presenca th {
            background: #f1f5f9;
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #cbd5e1;
        }
        table.presenca td {
            padding: 11px 8px;
            border: 1px solid #cbd5e1;
            font-size: 10pt;
            height: 22px;
        }
        .vazio { text-align: center; padding: 30px; color: #94a3b8; }
    </style>
</head>
<body>

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $evento->congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Lista de Presença — {{ $evento->nome }}</div>
    @if ($data)
        <div style="font-size: 9pt; color: #64748b; margin-top: 3px">
            {{ \Illuminate\Support\Carbon::parse($data)->format('d/m/Y') }}
        </div>
    @endif
</div>

@if ($presencas->isEmpty())
    <p class="vazio">Nenhum nome na lista para este dia.</p>
@else
    <table class="presenca">
        <thead>
            <tr>
                <th style="width: 34px">#</th>
                <th>Nome</th>
                <th style="width: 60px">Presente</th>
                <th style="width: 240px">Assinatura</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($presencas as $indice => $presenca)
                <tr>
                    <td>{{ $indice + 1 }}</td>
                    <td>{{ $presenca->nome() }}</td>
                    <td style="text-align: center">{{ $presenca->presente ? 'X' : '' }}</td>
                    <td></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="rodape" style="margin-top: 16px">
    Emitida em {{ now()->format('d/m/Y H:i') }} · Sistema IBPaz
</div>

</body>
</html>
