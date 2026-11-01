<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Atendimento pastoral</title>
    @include('pdf._estilo-ficha')
    <style>
        .sigilo { border: 1px solid #dc2626; color: #dc2626; padding: 6px 10px; font-size: 9pt; margin: 10px 0; }
        h3 { font-size: 10pt; margin: 14px 0 4px; }
        p { font-size: 10pt; white-space: pre-line; }
    </style>
</head>
<body>
<div class="cabecalho">
    @include('pdf._marca')
    <div class="documento">Atendimento pastoral</div>
</div>
<div class="sigilo">Documento sigiloso. Não copie, não fotografe e não deixe à vista.</div>
<p>Pessoa: {{ $pessoa }}<br>Data: {{ $atendimento->data->format('d/m/Y') }}</p>
<h3>Resumo</h3>
<p>{{ $atendimento->resumo }}</p>
@if ($atendimento->encaminhamentos)
    <h3>Encaminhamentos</h3>
    <p>{{ $atendimento->encaminhamentos }}</p>
@endif
</body>
</html>
