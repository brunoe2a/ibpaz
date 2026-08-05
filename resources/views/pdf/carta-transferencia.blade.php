<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Carta de Transferência — {{ $transferencia->membro?->nome }}</title>
    @include('pdf._estilo-ficha')
    <style>
        /* Papel timbrado simples: a carta é um documento de leitura corrida,
           não um formulário — daí o corpo maior e o espaçamento generoso. */
        .corpo { font-size: 11pt; line-height: 1.9; margin-top: 26px; text-align: justify; }
        .corpo p { margin: 0 0 14px; }
        .destaque { font-weight: bold; }
        .assinatura { margin-top: 70px; text-align: center; }
        .assinatura .linha { border-top: 1px solid #1e293b; width: 300px; margin: 0 auto 5px; }
        .assinatura .cargo { font-size: 9pt; color: #64748b; }
        .local-data { margin-top: 40px; text-align: right; font-size: 10.5pt; }
    </style>
</head>
<body>

@php
    $membro = $transferencia->membro;
    $congregacao = $membro?->congregacao;
    $destino = trim(
        $transferencia->igreja_destino
        . ($transferencia->cidade_destino ? ' — ' . $transferencia->cidade_destino : '')
        . ($transferencia->estado_destino ? '/' . $transferencia->estado_destino : '')
    );
@endphp

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $congregacao?->nome ?? 'IBPaz' }}</div>
    @if ($congregacao?->endereco)
        <div style="font-size: 8pt; color: #64748b; margin-top: 2px">
            {{ $congregacao->endereco }}{{ $congregacao->bairro ? ' · ' . $congregacao->bairro : '' }}{{ $congregacao->cidade ? ' · ' . $congregacao->cidade : '' }}{{ $congregacao->estado ? '/' . $congregacao->estado : '' }}
        </div>
    @endif
    <div class="documento">Carta de Transferência</div>
</div>

<div class="corpo">
    <p>À</p>
    <p class="destaque">{{ $destino }}</p>

    <p>Prezados irmãos, a paz do Senhor.</p>

    <p>
        Pela presente, a <span class="destaque">Igreja Batista da Paz</span> transfere para essa
        igreja o(a) irmão(ã) <span class="destaque">{{ $membro?->nome }}</span>@if ($membro?->batismo_data),
        batizado(a) em {{ $membro->batismo_data->format('d/m/Y') }}@endif,
        que se encontra em plena comunhão com esta igreja e é recomendado(a) ao amor e ao
        cuidado dessa congregação.
    </p>

    <p>
        A transferência tem efeito a partir de
        <span class="destaque">{{ $transferencia->data->format('d/m/Y') }}</span>.
    </p>

    @if ($transferencia->observacoes)
        <p>{{ $transferencia->observacoes }}</p>
    @endif

    <p>
        Que o Senhor continue abençoando o ministério dessa igreja e a vida do(a) irmão(ã)
        que ora recomendamos.
    </p>
</div>

<div class="local-data">
    {{ $congregacao?->cidade ?? '' }}{{ $congregacao?->cidade ? ', ' : '' }}{{ now()->translatedFormat('d \d\e F \d\e Y') }}
</div>

<div class="assinatura">
    <div class="linha"></div>
    <div>{{ $congregacao?->pastor_responsavel ?? 'Pastor responsável' }}</div>
    <div class="cargo">Igreja Batista da Paz</div>
</div>

<div class="rodape" style="margin-top: 40px">
    Carta nº {{ $transferencia->id }} · Emitida em {{ now()->format('d/m/Y H:i') }}
</div>

</body>
</html>
