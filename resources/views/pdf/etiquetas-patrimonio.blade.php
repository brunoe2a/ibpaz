<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Etiquetas de patrimônio</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; margin: 0; }
        table { width: 100%; border-collapse: separate; border-spacing: 3mm; }
        td { width: 33%; height: 34mm; border: 0.3mm dashed #94a3b8; text-align: center; vertical-align: middle; padding: 2mm; }
        .logo { height: 7mm; }
        .qr { width: 21mm; height: 21mm; display: block; margin: 1mm auto; }
        .numero { font-size: 9pt; font-weight: bold; font-family: DejaVu Sans Mono, monospace; }
    </style>
</head>
<body>
<table>
    @foreach ($etiquetas as $linha)
        <tr>
            @foreach ($linha as $etiqueta)
                <td>
                    <img class="logo" src="{{ public_path('marca/logo-colorida.png') }}" alt="">
                    <img class="qr" src="{{ $etiqueta['qr'] }}" alt="">
                    <div class="numero">{{ $etiqueta['plaqueta'] }}</div>
                </td>
            @endforeach
            @for ($i = $linha->count(); $i < 3; $i++)
                <td style="border: 0"></td>
            @endfor
        </tr>
    @endforeach
</table>
</body>
</html>
