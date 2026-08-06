<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Escala da Cozinha — {{ $mesRotulo }}</title>
    @include('pdf._estilo-ficha')
    <style>
        /* A escala é feita para ficar pregada na parede da cozinha: fonte
           maior que a das fichas e tabela com bastante respiro. */
        table.escala { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.escala th {
            background: #eff6ff;
            color: #2563eb;
            font-size: 9pt;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 7px 9px;
            border: 1px solid #cbd5e1;
            text-align: left;
        }
        table.escala td {
            padding: 9px;
            border: 1px solid #cbd5e1;
            font-size: 10pt;
            vertical-align: top;
        }
        table.escala .dia { font-weight: bold; white-space: nowrap; width: 90px; }
        table.escala .turno { white-space: nowrap; width: 110px; }
        table.escala .equipe { font-size: 9pt; color: #475569; }
        .vazio { text-align: center; padding: 30px; color: #94a3b8; }
    </style>
</head>
<body>

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $congregacaoNome }}</div>
    <div class="documento">Escala da Cozinha — {{ $mesRotulo }}</div>
</div>

@if ($escalas->isEmpty())
    <p class="vazio">Nenhuma escala cadastrada para este mês.</p>
@else
    <table class="escala">
        <thead>
            <tr>
                <th>Data</th>
                <th>Turno</th>
                <th>Responsável</th>
                <th>Equipe</th>
                <th>Cardápio</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($escalas as $escala)
                <tr>
                    <td class="dia">{{ $escala->data->format('d/m') }}</td>
                    <td class="turno">{{ $escala->rotuloDoTurno() }}</td>
                    <td>
                        {{ $escala->departamento?->nome ?? $escala->membroResponsavel?->nome ?? '—' }}
                        @if ($escala->departamento && $escala->membroResponsavel)
                            <br><span class="equipe">{{ $escala->membroResponsavel->nome }}</span>
                        @endif
                    </td>
                    <td class="equipe">
                        @forelse ($escala->equipe as $integrante)
                            {{ $integrante->membro?->nome }}@if ($integrante->funcao) ({{ $integrante->funcao }})@endif{{ ! $loop->last ? ' · ' : '' }}
                        @empty
                            —
                        @endforelse
                    </td>
                    <td class="equipe">{{ $escala->cardapio ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="rodape" style="margin-top: 18px">
    Emitida em {{ now()->format('d/m/Y H:i') }} · Sistema IBPaz
</div>

</body>
</html>
