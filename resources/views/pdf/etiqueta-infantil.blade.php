{{-- Duas vias: uma na crianca, outra com o responsavel. So primeiro nome, sala e codigo. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 8px; }
        body { font-family: DejaVu Sans, sans-serif; text-align: center; margin: 0; }
        .via { height: 88px; border-bottom: 1px dashed #94a3b8; padding-top: 6px; }
        .via:last-child { border-bottom: 0; }
        .nome { font-size: 15px; font-weight: bold; }
        .sala { font-size: 10px; color: #475569; }
        .codigo { font-size: 26px; font-weight: bold; letter-spacing: 4px; }
    </style>
</head>
<body>
    @foreach (['Criança', 'Responsável'] as $via)
        <div class="via">
            <div class="nome">{{ $nome }}</div>
            <div class="sala">{{ $sala }} · via: {{ $via }}</div>
            <div class="codigo">{{ $codigo }}</div>
        </div>
    @endforeach
</body>
</html>
