<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;padding:24px;background:#f0f4f8;color:#10182a;font-family:Arial,sans-serif;font-size:15px;line-height:1.5">
    <div style="max-width:520px;margin:0 auto;padding:24px;background:#ffffff;border-radius:14px">
        <p style="margin:0 0 20px;text-align:center">
            <img src="{{ $message->embedData(file_get_contents(public_path('marca/logo-colorida.png')), 'ibpaz.png', 'image/png') }}" alt="Igreja Batista da Paz" width="140">
        </p>
        <h1 style="margin:0 0 16px;font-size:20px">{{ $evento->nome }}</h1>

        @if ($confirmada)
            <p>Sua inscrição está confirmada. Apresente este QR Code na entrada do evento.</p>

            <p style="text-align:center">
                <img src="{{ $message->embedData($qr, 'credencial.png', 'image/png') }}" alt="QR Code da credencial" width="240" height="240">
            </p>
        @else
            <p>
                Sua vaga está reservada até {{ $prazo?->timezone('America/Cuiaba')->format('d/m/Y \à\s H:i') }}.
                A inscrição só é confirmada depois do pagamento.
            </p>
        @endif

        <p>{{ $evento->data_inicio->format('d/m/Y') }}{{ $evento->local ? ', '.$evento->local : '' }}</p>

        <p style="margin:24px 0">
            <a href="{{ $link }}" style="display:inline-block;padding:10px 20px;background:#1d79a6;color:#ffffff;border-radius:10px;text-decoration:none;font-weight:bold">
                {{ $confirmada ? 'Ver minha inscrição' : 'Pagar inscrição' }}
            </a>
        </p>

        <p style="color:#64748b;font-size:13px">
            Guarde este e-mail: o link acima é pessoal. Em caso de dúvida, procure a secretaria da igreja.
        </p>
    </div>
</body>
</html>
