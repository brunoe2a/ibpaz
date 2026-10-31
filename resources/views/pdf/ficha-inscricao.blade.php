<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Inscrição — {{ $evento->nome }}</title>
    @include('pdf._estilo-ficha')
    <style>
        .comprovante {
            border: 2px solid #2563eb;
            border-radius: 6px;
            padding: 14px;
            margin-top: 16px;
        }
        .valor-grande {
            font-size: 16pt;
            font-weight: bold;
            color: #2563eb;
        }
        .assinatura { margin-top: 55px; text-align: center; }
        .assinatura .linha { border-top: 1px solid #1e293b; width: 260px; margin: 0 auto 5px; }
    </style>
</head>
<body>

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $evento->congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Ficha de Inscrição</div>
</div>

<div class="secao">
    <div class="secao-titulo">Evento</div>
    <table class="campos">
        <tr>
            <td style="width: 55%">
                <div class="rotulo">Nome do evento</div>
                <div class="valor">{{ $evento->nome }}</div>
            </td>
            <td style="width: 25%">
                <div class="rotulo">Período</div>
                <div class="valor">
                    {{ $evento->data_inicio->format('d/m/Y') }}
                    @if (! $evento->data_fim->isSameDay($evento->data_inicio))
                        a {{ $evento->data_fim->format('d/m/Y') }}
                    @endif
                </div>
            </td>
            <td style="width: 20%">
                <div class="rotulo">Local</div>
                <div class="valor">{{ $evento->local ?? '—' }}</div>
            </td>
        </tr>
    </table>
</div>

<div class="secao">
    <div class="secao-titulo">Inscrito</div>
    <table class="campos">
        <tr>
            <td style="width: 60%">
                <div class="rotulo">Nome</div>
                <div class="valor">{{ $inscricao->nome() }}</div>
            </td>
            <td style="width: 20%">
                <div class="rotulo">Tipo</div>
                <div class="valor">{{ $inscricao->membro_id ? 'Membro' : 'Visitante' }}</div>
            </td>
            <td style="width: 20%">
                <div class="rotulo">Telefone</div>
                <div class="valor">
                    {{ $inscricao->membro?->celular ?? $inscricao->telefone_visitante ?? '—' }}
                </div>
            </td>
        </tr>
    </table>
</div>

<div class="comprovante">
    <table style="width: 100%">
        <tr>
            <td style="width: 33%">
                <div class="rotulo">Data da inscrição</div>
                <div>{{ $inscricao->data_inscricao->format('d/m/Y') }}</div>
            </td>
            <td style="width: 33%">
                <div class="rotulo">Situação</div>
                <div>{{ $inscricao->status->rotulo() }}</div>
            </td>
            <td style="width: 34%; text-align: right">
                <div class="rotulo">Valor pago</div>
                <div class="valor-grande">
                    R$ {{ number_format((float) $inscricao->valor_pago, 2, ',', '.') }}
                </div>
                @if ($inscricao->forma_pagamento)
                    <div style="font-size: 8pt; color: #64748b">
                        {{ $inscricao->forma_pagamento }}
                    </div>
                @endif
            </td>
        </tr>
    </table>
</div>

@if ($qr)
    <div style="margin-top: 16px; text-align: center">
        <img src="{{ $qr }}" alt="QR Code da credencial" width="150" height="150">
        <div>Credencial para a entrada no evento</div>
    </div>
@endif

@if ($inscricao->observacoes)
    <div class="secao">
        <div class="rotulo">Observações</div>
        <div class="texto-longo">{{ $inscricao->observacoes }}</div>
    </div>
@endif

<div class="assinatura">
    <div class="linha"></div>
    <div style="font-size: 9pt">Secretaria da IBPaz</div>
</div>

<div class="aviso-lgpd">
    Todos os dados aqui inseridos são de uso exclusivo da IBPaz.
    Não serão fornecidos a terceiros.
</div>

<div class="rodape">
    Inscrição nº {{ $inscricao->id }} · Emitida em {{ now()->format('d/m/Y H:i') }}
</div>

</body>
</html>
