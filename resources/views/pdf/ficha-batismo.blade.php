<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Ficha de Batismo — {{ $candidato->nome }}</title>
    @include('pdf._estilo-ficha')
</head>
<body>

<div class="cabecalho">
    <div class="igreja">Igreja Batista da Paz</div>
    <div class="subtitulo">{{ $candidato->congregacao?->nome ?? 'IBPaz' }}</div>
    <div class="documento">Ficha de Batismo</div>
    @if ($candidato->turma)
        <div style="font-size: 8pt; color: #64748b; margin-top: 3px">
            {{ $candidato->turma->nome }}
        </div>
    @endif
</div>

<div class="secao">
    <div class="secao-titulo">Dados Pessoais</div>
    <table class="campos">
        <tr>
            <td style="width: 55%">
                <div class="rotulo">Nome</div>
                <div class="valor">{{ $candidato->nome }}</div>
            </td>
            <td style="width: 20%">
                <div class="rotulo">Sexo</div>
                <div class="valor">{{ $candidato->sexo->rotulo() }}</div>
            </td>
            <td style="width: 25%">
                <div class="rotulo">Estado civil</div>
                <div class="valor">{{ $candidato->estado_civil?->rotulo() }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">Natural de</div>
                <div class="valor">{{ $candidato->natural_de }}</div>
            </td>
            <td colspan="2">
                <div class="rotulo">Data de nascimento</div>
                <div class="valor">{{ $candidato->data_nascimento?->format('d/m/Y') }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <div class="rotulo">Nome do pai</div>
                <div class="valor">{{ $candidato->nome_pai }}</div>
            </td>
            <td>
                <div class="rotulo">Nome da mãe</div>
                <div class="valor">{{ $candidato->nome_mae }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <div class="rotulo">Endereço</div>
                <div class="valor">{{ $candidato->endereco }}</div>
            </td>
            <td>
                <div class="rotulo">Bairro</div>
                <div class="valor">{{ $candidato->bairro }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">CEP</div>
                <div class="valor">{{ $candidato->cep }}</div>
            </td>
            <td>
                <div class="rotulo">Telefone residencial</div>
                <div class="valor">{{ $candidato->telefone_residencial }}</div>
            </td>
            <td>
                <div class="rotulo">Celular</div>
                <div class="valor">{{ $candidato->celular }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="3">
                <div class="rotulo">E-mail</div>
                <div class="valor">{{ $candidato->email }}</div>
            </td>
        </tr>
    </table>
</div>

<div class="secao">
    <div class="secao-titulo">Dados Profissionais</div>
    <table class="campos">
        <tr>
            <td style="width: 50%">
                <div class="rotulo">Ocupação principal</div>
                <div class="valor">{{ $candidato->ocupacao_principal }}</div>
            </td>
            <td style="width: 50%">
                <div class="rotulo">Empresa</div>
                <div class="valor">{{ $candidato->empresa }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">Telefone da empresa</div>
                <div class="valor">{{ $candidato->telefone_empresa }}</div>
            </td>
            <td>
                <div class="rotulo">Endereço da empresa</div>
                <div class="valor">{{ $candidato->endereco_empresa }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="rotulo">Escolaridade</div>
                <div class="valor">{{ $candidato->escolaridade?->rotulo() }}</div>
            </td>
            <td>
                <div class="rotulo">Curso de formação</div>
                <div class="valor">{{ $candidato->curso_formacao }}</div>
            </td>
        </tr>
    </table>
</div>

<div class="secao">
    <div class="secao-titulo">Dons e Talentos</div>
    <div class="texto-longo">{{ $candidato->talentos }}</div>
</div>

@if ($candidato->conjuge_nome || $candidato->filhos->isNotEmpty())
    <div class="secao">
        <div class="secao-titulo">Família (exclusivo para casados)</div>
        @if ($candidato->conjuge_nome)
            <table class="campos">
                <tr>
                    <td style="width: 40%">
                        <div class="rotulo">Cônjuge</div>
                        <div class="valor">{{ $candidato->conjuge_nome }}</div>
                    </td>
                    <td style="width: 20%">
                        <div class="rotulo">Escolaridade</div>
                        <div class="valor">{{ $candidato->conjuge_escolaridade?->rotulo() }}</div>
                    </td>
                    <td style="width: 20%">
                        <div class="rotulo">Profissão</div>
                        <div class="valor">{{ $candidato->conjuge_profissao }}</div>
                    </td>
                    <td style="width: 20%">
                        <div class="rotulo">Religião</div>
                        <div class="valor">{{ $candidato->conjuge_religiao }}</div>
                    </td>
                </tr>
                <tr>
                    <td colspan="4">
                        <div class="rotulo">Data do casamento</div>
                        <div class="valor">{{ $candidato->data_casamento?->format('d/m/Y') }}</div>
                    </td>
                </tr>
            </table>
        @endif

        @if ($candidato->filhos->isNotEmpty())
            <table class="lista">
                <thead>
                    <tr>
                        <th style="width: 70%">Filho(a)</th>
                        <th style="width: 30%">Nascimento</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($candidato->filhos as $filho)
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

<div class="secao">
    <div class="secao-titulo">Responda</div>
    <table class="campos">
        <tr>
            <td style="width: 25%">
                <div class="rotulo">Pertence a um PG</div>
                <div class="valor">{{ $candidato->pertence_pg ? 'Sim' : 'Não' }}</div>
            </td>
            <td style="width: 40%">
                <div class="rotulo">Qual PG</div>
                <div class="valor">{{ $candidato->pg_qual }}</div>
            </td>
            <td style="width: 35%">
                <div class="rotulo">Deseja se tornar membro da IBPaz</div>
                <div class="valor" style="font-weight: bold">
                    {{ $candidato->deseja_ser_membro ? 'SIM' : 'NÃO' }}
                </div>
            </td>
        </tr>
    </table>
    <div class="rotulo" style="margin-top: 6px">
        Por que você escolheu a Igreja Batista da Paz
    </div>
    <div class="texto-longo">{{ $candidato->motivo_escolha_ibpaz }}</div>
</div>

<div class="secao">
    <div class="secao-titulo">Batismo</div>
    <table class="campos">
        <tr>
            <td style="width: 70%">
                <div class="rotulo">Local</div>
                <div class="valor">{{ $candidato->batismo_local }}</div>
            </td>
            <td style="width: 30%">
                <div class="rotulo">Data</div>
                <div class="valor">{{ $candidato->batismo_data?->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>
</div>

<div class="aviso-lgpd">
    Todos os dados aqui inseridos são de uso exclusivo da IBPaz.
    Não serão fornecidos a terceiros.
</div>

<div class="rodape">
    Ficha de batismo nº {{ $candidato->id }} ·
    Emitida em {{ now()->format('d/m/Y H:i') }}
</div>

</body>
</html>
