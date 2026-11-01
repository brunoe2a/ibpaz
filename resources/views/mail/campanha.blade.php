<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;padding:24px;background:#f0f4f8;color:#10182a;font-family:Arial,sans-serif;line-height:1.5">
    <div style="max-width:560px;margin:0 auto;padding:24px;background:#ffffff;border-radius:14px">
        <p style="margin:0 0 20px;text-align:center">
            <img src="{{ $message->embedData(file_get_contents(public_path('marca/logo-colorida.png')), 'logo.png', 'image/png') }}" alt="Igreja Batista da Paz" height="64">
        </p>

        {{-- Sanitizado ao gravar, com variaveis preenchidas com escape. --}}
        {!! $corpo !!}
    </div>

    <p style="max-width:560px;margin:16px auto 0;font-size:12px;color:#64748b;text-align:center">
        Você recebeu este e-mail por fazer parte da Igreja Batista da Paz.
        <a href="{{ $descadastro }}" style="color:#64748b">Não quero receber mais</a>
    </p>
</body>
</html>
