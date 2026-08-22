<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Ficha de Membro — {{ $membro->nome }}</title>
    @include('pdf._estilo-ficha')
</head>
<body>

<div class="cabecalho">
    <table style="width: 100%">
        <tr>
            <td>
                <div class="igreja">Igreja Batista da Paz</div>
                <div class="subtitulo">{{ $membro->congregacao?->nome ?? 'IBPaz' }}</div>
                <div class="documento">Ficha de Membro</div>
            </td>
            <td style="width: 100px; text-align: right">
                @if ($membro->foto && file_exists(storage_path('app/public/'.$membro->foto)))
                    <img class="foto-3x4" src="{{ storage_path('app/public/'.$membro->foto) }}" alt="">
                @else
                    <div class="foto-3x4" style="text-align: center; font-size: 7pt; color: #94a3b8; padding-top: 52px">
                        FOTO 3x4
                    </div>
                @endif
            </td>
        </tr>
    </table>
</div>

{{-- ------------------------------------------------------- Dados pessoais --}}
<div class="secao">
    <div class="secao-titulo">Dados Pessoais</div>
    <table class="campos">
        <tr>
            <td style="width: 55%">
                <div class="rotulo">Nome</div>
                <div class="valor">{{ $membro->nome }}</div>
            </td>
            <td style="width: 20%">
                <div class="rotulo">Sexo</div>
                <div class="valor">{{ $membro->sexo?->rotulo() }}</div>
            </td>
            <td style="width: 25%">
                <div class="rotulo">Estado civil</div>
                <div class="valor">{{ $membro->estado_civil?->rotulo() }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">Natural de</div>
                <div class="valor">{{ $membro->natural_de }}</div>
            </td>
            <td>
                <div class="rotulo">Nascimento</div>
                <div class="valor">{{ $membro->data_nascimento?->format('d/m/Y') }}</div>
            </td>
            <td>
                <div class="rotulo">Idade</div>
                <div class="valor">{{ $membro->idade() }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <div class="rotulo">Nome do pai</div>
                <div class="valor">{{ $membro->nome_pai }}</div>
            </td>
            <td>
                <div class="rotulo">Nome da mãe</div>
                <div class="valor">{{ $membro->nome_mae }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <div class="rotulo">Endereço</div>
                <div class="valor">{{ $membro->endereco }}</div>
            </td>
            <td>
                <div class="rotulo">Bairro</div>
                <div class="valor">{{ $membro->bairro }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">CEP</div>
                <div class="valor">{{ $membro->cep }}</div>
            </td>
            <td>
                <div class="rotulo">Telefone residencial</div>
                <div class="valor">{{ $membro->telefone_residencial }}</div>
            </td>
            <td>
                <div class="rotulo">Celular</div>
                <div class="valor">{{ $membro->celular }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="3">
                <div class="rotulo">E-mail</div>
                <div class="valor">{{ $membro->email }}</div>
            </td>
        </tr>
    </table>
</div>

{{-- --------------------------------------------------- Dados profissionais --}}
<div class="secao">
    <div class="secao-titulo">Dados Profissionais</div>
    <table class="campos">
        <tr>
            <td style="width: 50%">
                <div class="rotulo">Ocupação principal</div>
                <div class="valor">{{ $membro->ocupacao_principal }}</div>
            </td>
            <td style="width: 50%">
                <div class="rotulo">Empresa</div>
                <div class="valor">{{ $membro->empresa }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">Telefone da empresa</div>
                <div class="valor">{{ $membro->telefone_empresa }}</div>
            </td>
            <td>
                <div class="rotulo">Endereço da empresa</div>
                <div class="valor">{{ $membro->endereco_empresa }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">Escolaridade</div>
                <div class="valor">{{ $membro->escolaridade?->rotulo() }}</div>
            </td>
            <td>
                <div class="rotulo">Curso de formação</div>
                <div class="valor">{{ $membro->curso_formacao }}</div>
            </td>
        </tr>
    </table>
</div>

{{-- --------------------------------------------------------------- Batismo --}}
<div class="secao">
    <div class="secao-titulo">Batismo</div>
    <table class="campos">
        <tr>
            <td style="width: 20%">
                <div class="rotulo">Data</div>
                <div class="valor">{{ $membro->batismo_data?->format('d/m/Y') }}</div>
            </td>
            <td style="width: 45%">
                <div class="rotulo">Igreja</div>
                <div class="valor">{{ $membro->batismo_igreja }}</div>
            </td>
            <td style="width: 25%">
                <div class="rotulo">Cidade</div>
                <div class="valor">{{ $membro->batismo_cidade }}</div>
            </td>
            <td style="width: 10%">
                <div class="rotulo">UF</div>
                <div class="valor">{{ $membro->batismo_estado }}</div>
            </td>
        </tr>
    </table>
</div>

@if ($membro->igreja_anterior_nome)
    <div class="secao">
        <div class="secao-titulo">Igreja Anterior</div>
        <table class="campos">
            <tr>
                <td style="width: 60%">
                    <div class="rotulo">Nome</div>
                    <div class="valor">{{ $membro->igreja_anterior_nome }}</div>
                </td>
                <td style="width: 30%">
                    <div class="rotulo">Cidade</div>
                    <div class="valor">{{ $membro->igreja_anterior_cidade }}</div>
                </td>
                <td style="width: 10%">
                    <div class="rotulo">UF</div>
                    <div class="valor">{{ $membro->igreja_anterior_estado }}</div>
                </td>
            </tr>
        </table>
    </div>
@endif

{{-- ------------------------------------------------ Preferências e talentos --}}
<div class="secao">
    <div class="secao-titulo">Preferências e Talentos</div>
    <table class="campos">
        <tr>
            <td style="width: 33%">
                <div class="rotulo">Esporte</div>
                <div class="valor">{{ $membro->preferencia_esporte }}</div>
            </td>
            <td style="width: 33%">
                <div class="rotulo">Comida</div>
                <div class="valor">{{ $membro->preferencia_comida }}</div>
            </td>
            <td style="width: 34%">
                <div class="rotulo">Leitura</div>
                <div class="valor">{{ $membro->preferencia_leitura }}</div>
            </td>
        </tr>
    </table>
    <div class="rotulo" style="margin-top: 6px">Dons e talentos</div>
    <div class="texto-longo">{{ $membro->talentos }}</div>
</div>

@if ($membro->conjuge_nome || $membro->filhos->isNotEmpty())
    <div class="secao">
        <div class="secao-titulo">Família</div>
        @if ($membro->conjuge_nome)
            <table class="campos">
                <tr>
                    <td style="width: 40%">
                        <div class="rotulo">Cônjuge</div>
                        <div class="valor">{{ $membro->conjuge_nome }}</div>
                    </td>
                    <td style="width: 20%">
                        <div class="rotulo">Escolaridade</div>
                        <div class="valor">{{ $membro->conjuge_escolaridade?->rotulo() }}</div>
                    </td>
                    <td style="width: 20%">
                        <div class="rotulo">Profissão</div>
                        <div class="valor">{{ $membro->conjuge_profissao }}</div>
                    </td>
                    <td style="width: 20%">
                        <div class="rotulo">Casamento</div>
                        <div class="valor">{{ $membro->data_casamento?->format('d/m/Y') }}</div>
                    </td>
                </tr>
            </table>
        @endif

        @if ($membro->filhos->isNotEmpty())
            <table class="lista">
                <thead>
                    <tr>
                        <th style="width: 70%">Filho(a)</th>
                        <th style="width: 30%">Nascimento</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($membro->filhos as $filho)
                        <tr>
                            <td>{{ $filho->nome }}</td>
                            <td>{{ $filho->data_nascimento?->format('d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endif

{{-- -------------------------------------------------------- Vida na igreja --}}
<div class="secao">
    <div class="secao-titulo">Vida na Igreja</div>
    <table class="campos">
        <tr>
            <td style="width: 25%">
                <div class="rotulo">Pertence a um PG</div>
                <div class="valor">{{ $membro->pertence_pg ? 'Sim' : 'Não' }}</div>
            </td>
            <td style="width: 40%">
                <div class="rotulo">Qual PG</div>
                <div class="valor">{{ $membro->pg_qual }}</div>
            </td>
            <td style="width: 35%">
                <div class="rotulo">Forma de entrada</div>
                <div class="valor">{{ $membro->forma_entrada->rotulo() }}</div>
            </td>
        </tr>
    </table>
    <div class="rotulo" style="margin-top: 6px">
        Por que você escolheu a Igreja Batista da Paz
    </div>
    <div class="texto-longo">{{ $membro->motivo_escolha_ibpaz }}</div>
</div>

<div class="aviso-lgpd">
    Todos os dados aqui inseridos são de uso exclusivo da IBPaz.
    Não serão fornecidos a terceiros.
</div>

<div class="rodape">
    Ficha nº {{ $membro->id }} · Emitida em {{ now()->format('d/m/Y H:i') }}
</div>

</body>
</html>
