{{--
    Relatório genérico em tabela.

    Existe um blade só porque os sete relatórios da central têm exatamente a
    mesma forma — título, período, colunas e linhas. Criar um arquivo por
    relatório significaria manter sete cópias do mesmo cabeçalho e do mesmo
    rodapé, e cada ajuste de layout viraria um mutirão.

    Variáveis: $titulo, $subtitulo, $colunas (list<string>),
    $linhas (list<list<string|null>>), $totais (list<string>|null),
    $congregacaoNome, $avisoLgpd (bool).
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }} — IBPaz</title>
    @include('pdf._estilo-ficha')
    <style>
        table.rel { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.rel th {
            background: #f1f5f9;
            font-size: 8pt;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            text-align: left;
            padding: 6px 8px;
            border: 1px solid #e2e8f0;
        }
        table.rel td { padding: 6px 8px; border: 1px solid #e2e8f0; font-size: 9.5pt; }
        table.rel tfoot td { background: #f8fafc; font-weight: bold; }
        .vazio { text-align: center; padding: 34px; color: #94a3b8; }
    </style>
</head>
<body>

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $congregacaoNome ?? 'IBPaz' }}</div>
    <div class="documento">{{ $titulo }}</div>
    @if (! empty($subtitulo))
        <div style="font-size: 9pt; color: #64748b; margin-top: 3px">{{ $subtitulo }}</div>
    @endif
</div>

@if (count($linhas) === 0)
    <p class="vazio">Nenhum registro encontrado com os filtros aplicados.</p>
@else
    <table class="rel">
        <thead>
            <tr>
                @foreach ($colunas as $coluna)
                    <th>{{ $coluna }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($linhas as $linha)
                <tr>
                    @foreach ($linha as $celula)
                        <td>{{ $celula ?? '—' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        @if (! empty($totais))
            <tfoot>
                <tr>
                    @foreach ($totais as $total)
                        <td>{{ $total }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
@endif

@if (! empty($avisoLgpd))
    <div class="aviso-lgpd">
        Todos os dados aqui inseridos são de uso exclusivo da IBPaz.
        Não serão fornecidos a terceiros.
    </div>
@endif

<div class="rodape" style="margin-top: 16px">
    {{ count($linhas) }} registro(s) · Emitido em {{ now()->format('d/m/Y H:i') }} · Sistema IBPaz
</div>

</body>
</html>
