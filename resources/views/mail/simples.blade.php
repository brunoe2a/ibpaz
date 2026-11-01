<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;padding:24px;background:#f0f4f8;color:#10182a;font-family:Arial,sans-serif;line-height:1.5">
    <div style="max-width:520px;margin:0 auto;padding:24px;background:#ffffff;border-radius:14px">
        <p style="margin:0 0 20px;text-align:center">
            <img src="{{ $message->embedData(file_get_contents(public_path('marca/logo-colorida.png')), 'logo.png', 'image/png') }}" alt="Igreja Batista da Paz" height="64">
        </p>

        {!! $corpo !!}
    </div>
</body>
</html>
