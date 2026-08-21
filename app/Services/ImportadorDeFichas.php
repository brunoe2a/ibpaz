<?php

namespace App\Services;

use App\Enums\CargoEclesiastico;
use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\ResultadoDaImportacao;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Transforma uma exportacao do sistema antigo em propostas de ficha.
 *
 * Nada aqui vira membro: tudo entra como pre-cadastro **pendente**, para o
 * Administrador ou a Secretaria aprovar. E a regra do negocio — nenhuma ficha
 * entra no sistema sem alguem olhar.
 *
 * **Idempotente por CPF.** Rodar de novo nao duplica: atualiza a proposta
 * pendente que ja existir. Isso importa porque a importacao das 740 fichas vai
 * ser rodada mais de uma vez ate a planilha estar limpa.
 */
class ImportadorDeFichas
{
    /**
     * Coluna da planilha -> campo da proposta, com o normalizador de cada um.
     *
     * Fica declarativo de proposito: acrescentar uma coluna nova ao sistema
     * antigo e acrescentar uma linha aqui, sem mexer no laco.
     *
     * As colunas ausentes da lista sao ignoradas — incluindo `RG` (decisao de
     * minimizacao LGPD) e as que sao botao da tela antiga (`Iniciar Aprovação`,
     * `Excluir Cadastro`, `Foto`, `Familiares`, `Histórico`, `Inativar`), que
     * estao 100% vazias ou constantes nos dois arquivos.
     *
     * Tambem fora do mapa, de proposito: `Nome`. Ele ja e resolvido antes do
     * laco, em `$nome` (com fallback `'(sem nome)'`), porque o aviso de CPF
     * ausente e o de "ja e membro" precisam do nome mesmo quando a linha e
     * rejeitada — antes de `montar()` ser chamado. Se `Nome` tambem estivesse
     * aqui, o laco pisaria em `$proposta['nome']` de novo com o retorno de
     * `NormalizadorDeFicha::nome()`, que e nullable — e `pre_cadastros.nome`
     * e NOT NULL, entao a segunda escrita quebraria o `INSERT` justamente no
     * caso (nome ilegivel) em que o fallback existe para proteger.
     *
     * @var array<string, array{campo: string, via: string}>
     */
    private const MAPA = [
        'Data de nascimento' => ['campo' => 'data_nascimento', 'via' => 'data'],
        'Celular' => ['campo' => 'celular', 'via' => 'telefone'],
        'Fone Res.' => ['campo' => 'telefone_residencial', 'via' => 'telefone'],
        'Email' => ['campo' => 'email', 'via' => 'email'],
        'Endereço' => ['campo' => 'endereco', 'via' => 'nome'],
        'Bairro' => ['campo' => 'bairro', 'via' => 'nome'],
        'Cidade' => ['campo' => 'cidade', 'via' => 'cidade'],
        'Cep' => ['campo' => 'cep', 'via' => 'cep'],
        'Batismo' => ['campo' => 'batismo_data', 'via' => 'data'],
    ];

    public function importar(string $caminho, Congregacao $congregacao, bool $simular = false): ResultadoDaImportacao
    {
        $resultado = new ResultadoDaImportacao;
        $arquivo = basename($caminho);

        foreach (LeitorDeFichaAntiga::linhas($caminho) as $linha) {
            $resultado->lidos++;
            $this->processar($linha, $arquivo, $congregacao, $simular, $resultado);
        }

        return $resultado;
    }

    /**
     * @param  array{numero: int, dados: array<string, mixed>}  $linha
     */
    private function processar(
        array $linha,
        string $arquivo,
        Congregacao $congregacao,
        bool $simular,
        ResultadoDaImportacao $resultado,
    ): void {
        $dadosBrutos = $linha['dados'];
        $nome = NormalizadorDeFicha::nome($dadosBrutos['Nome'] ?? null) ?? '(sem nome)';
        $cpf = NormalizadorDeFicha::cpf($dadosBrutos['CPF'] ?? null);

        if ($cpf === null) {
            $resultado->rejeitados++;
            $resultado->avisar(
                $linha['numero'],
                $nome,
                'Sem CPF válido — cadastrar à mão. Sem essa chave não há como evitar ficha duplicada.',
            );

            return;
        }

        // A ficha apagada por soft delete ainda ocupa o CPF no indice unico de
        // `membros`. Criar a proposta so adiaria o estouro para a aprovacao.
        if (Membro::withTrashed()->where('cpf', $cpf)->exists()) {
            $resultado->pulados++;
            $resultado->avisar($linha['numero'], $nome, 'Já existe ficha de membro com este CPF.');

            return;
        }

        $proposta = $this->montar($linha, $arquivo, $congregacao, $cpf, $nome, $resultado);
        $existente = PreCadastro::query()->pendentes()->firstWhere('cpf', $cpf);

        if ($simular) {
            $existente === null ? $resultado->criados++ : $resultado->atualizados++;

            return;
        }

        DB::transaction(function () use ($existente, $proposta, $resultado): void {
            if ($existente === null) {
                PreCadastro::create($proposta);
                $resultado->criados++;

                return;
            }

            $existente->fill($proposta)->save();
            $resultado->atualizados++;
        });
    }

    /**
     * @param  array{numero: int, dados: array<string, mixed>}  $linha
     * @return array<string, mixed>
     */
    private function montar(
        array $linha,
        string $arquivo,
        Congregacao $congregacao,
        string $cpf,
        string $nome,
        ResultadoDaImportacao $resultado,
    ): array {
        $dadosBrutos = $linha['dados'];
        $codigo = trim((string) ($dadosBrutos['Código'] ?? ''));

        $proposta = [
            'congregacao_id' => $congregacao->getKey(),
            'origem' => OrigemPreCadastro::Importacao,
            'origem_referencia' => $codigo === '' ? $arquivo : "{$arquivo}#{$codigo}",
            'status' => StatusPreCadastro::Pendente,
            'cpf' => $cpf,
            'nome' => $nome,
        ];

        foreach (self::MAPA as $coluna => $destino) {
            if (! array_key_exists($coluna, $dadosBrutos)) {
                continue;
            }

            $bruto = $dadosBrutos[$coluna];

            /** @var string|CarbonImmutable|null $limpo */
            $limpo = NormalizadorDeFicha::{$destino['via']}($bruto);
            $proposta[$destino['campo']] = $limpo;

            // Havia dado na planilha e ele nao sobreviveu a limpeza: alguem
            // precisa olhar. Silenciar isto seria perder dado sem avisar.
            if ($limpo === null && trim((string) $bruto) !== '') {
                $resultado->avisar(
                    $linha['numero'],
                    $nome,
                    "Valor de {$destino['campo']} descartado: \"".trim((string) $bruto).'".',
                );
            }
        }

        if (array_key_exists('Cargo', $dadosBrutos)) {
            $cargoBruto = trim((string) ($dadosBrutos['Cargo'] ?? ''));
            $cargo = CargoEclesiastico::deTextoLivre($cargoBruto);
            $proposta['cargo'] = $cargo;

            if ($cargo === null && $cargoBruto !== '') {
                // Mesma frase de "descartado" usada no laco do MAPA acima —
                // aqui e so a excecao porque cargo tem regra propria
                // (deTextoLivre), nao um normalizador da lista.
                $resultado->avisar($linha['numero'], $nome, "Valor de cargo descartado: \"{$cargoBruto}\".");
            }
        }

        // As duas planilhas so trazem endereco de Cuiaba e Varzea Grande — mas
        // a condicao abaixo e "ha cidade", nao "a cidade e de MT":
        // NormalizadorDeFicha::cidade() nunca devolve null para entrada nao
        // vazia, entao qualquer cidade preenchida, de qualquer estado, ganha
        // 'MT' aqui. Inofensivo para os dois arquivos atuais; uma terceira
        // planilha com endereco de fora do Mato Grosso herdaria o mesmo
        // estado errado em silencio — revisar esta suposicao se isso mudar.
        if (($proposta['cidade'] ?? null) !== null) {
            $proposta['estado'] = 'MT';
        }

        return $proposta;
    }
}
