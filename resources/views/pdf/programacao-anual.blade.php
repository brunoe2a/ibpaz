<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Programação {{ $ano }} — IBPaz</title>
    @include('pdf._estilo-ficha')
    <style>
        table.agenda { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.agenda th {
            background: #f1f5f9;
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            text-align: left;
            padding: 5px 8px;
            border: 1px solid #e2e8f0;
        }
        table.agenda td { padding: 6px 8px; border: 1px solid #e2e8f0; font-size: 9.5pt; }
        .mes-titulo {
            background: #eff6ff;
            color: #2563eb;
            font-weight: bold;
            font-size: 10pt;
            padding: 6px 9px;
            margin-top: 14px;
            border-left: 3px solid #2563eb;
        }
        .vazio { text-align: center; padding: 30px; color: #94a3b8; }
    </style>
</head>
<body>

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $congregacaoNome }}</div>
    <div class="documento">Programação Anual — {{ $ano }}</div>
</div>

@if ($programacoes->isEmpty())
    <p class="vazio">Nenhuma programação cadastrada para {{ $ano }}.</p>
@else
    @foreach ($programacoes->groupBy(fn ($p) => $p->data_inicio->format('m')) as $mes => $doMes)
        <div class="mes-titulo">
            {{ ucfirst($doMes->first()->data_inicio->translatedFormat('F')) }}
        </div>

        <table class="agenda">
            <thead>
                <tr>
                    <th style="width: 70px">Data</th>
                    <th style="width: 80px">Horário</th>
                    <th style="width: 90px">Tipo</th>
                    <th>Programação</th>
                    <th style="width: 130px">Local</th>
                    <th style="width: 120px">Promotor</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($doMes as $programacao)
                    <tr>
                        <td>
                            {{ $programacao->data_inicio->format('d/m') }}
                            @if ($programacao->data_fim && ! $programacao->data_fim->isSameDay($programacao->data_inicio))
                                a {{ $programacao->data_fim->format('d/m') }}
                            @endif
                        </td>
                        <td>
                            @if ($programacao->hora_inicio)
                                {{ substr($programacao->hora_inicio, 0, 5) }}
                                @if ($programacao->hora_fim)
                                    –{{ substr($programacao->hora_fim, 0, 5) }}
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $programacao->tipo->rotulo() }}</td>
                        <td>{{ $programacao->titulo }}</td>
                        <td>{{ $programacao->local ?? '—' }}</td>
                        <td>{{ $programacao->departamento?->nome ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
@endif

<div class="rodape" style="margin-top: 18px">
    Emitida em {{ now()->format('d/m/Y H:i') }} · Sistema IBPaz
</div>

</body>
</html>
