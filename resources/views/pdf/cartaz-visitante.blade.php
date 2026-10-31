<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Cartaz de visitantes</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1e293b; text-align: center; }
        h1 { font-size: 30px; margin: 40px 0 10px; }
        p { font-size: 16px; margin: 6px 0; }
        .qr { width: 340px; margin: 34px auto; }
        .link { font-size: 12px; color: #475569; word-break: break-all; }
    </style>
</head>
<body>
    @include('pdf._marca')

    <h1>Que bom ter você aqui!</h1>
    <p>Aponte a câmera do celular para o código e deixe seu contato.</p>

    <img class="qr" src="{{ $qr }}" alt="QR Code do formulário de visitantes">

    <p class="link">{{ $url }}</p>
</body>
</html>
