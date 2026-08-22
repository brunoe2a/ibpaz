<?php

namespace App\Services;

use App\Exceptions\PlanilhaIlegivel;
use App\Support\Texto;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Le uma exportacao do sistema antigo e devolve linhas com chave de coluna.
 *
 * As duas planilhas tem layouts diferentes: na ficha-2 o cabecalho esta na
 * primeira linha; na ficha-1 esta na terceira, depois de um titulo e de uma
 * linha em branco. Em vez de cravar o indice por arquivo — que quebraria na
 * proxima exportacao — o leitor **procura** a linha de cabecalho: e a primeira
 * que contem, ao mesmo tempo, uma coluna de nome e uma de CPF.
 *
 * O casamento das colunas e feito **por nome normalizado** (sem caixa, sem
 * acento, sem espaco sobrando), nunca por posicao: a ordem das colunas muda
 * entre os dois arquivos e nao e garantia de nada.
 */
class LeitorDeFichaAntiga
{
    /** Colunas que precisam existir para a linha valer como cabecalho. */
    private const OBRIGATORIAS = ['nome', 'cpf'];

    /**
     * Nome normalizado -> nome canonico usado pelo restante do sistema.
     *
     * O que nao estiver aqui passa com o texto original do cabecalho, para
     * nao perder coluna que alguem acrescente no sistema antigo.
     */
    private const CANONICOS = [
        'nome' => 'Nome',
        'cpf' => 'CPF',
        'rg' => 'RG',
        'codigo' => 'Código',
        'cargo' => 'Cargo',
        'celular' => 'Celular',
        'email' => 'Email',
        'endereco' => 'Endereço',
        'bairro' => 'Bairro',
        'cidade' => 'Cidade',
        'cep' => 'Cep',
        'batismo' => 'Batismo',
        'data de nasc' => 'Data de nascimento',
        'data de nascimento' => 'Data de nascimento',
        'fone res.' => 'Fone Res.',
        'fone res' => 'Fone Res.',
    ];

    /**
     * @return list<array{numero: int, dados: array<string, mixed>}>
     *
     * @throws PlanilhaIlegivel
     */
    public static function linhas(string $caminho): array
    {
        $matriz = self::matriz($caminho);
        $indiceCabecalho = self::acharCabecalho($matriz);

        if ($indiceCabecalho === null) {
            throw new PlanilhaIlegivel(
                "Nao encontrei um cabecalho com colunas de nome e CPF em [{$caminho}]."
            );
        }

        $colunas = self::colunas($matriz[$indiceCabecalho]);
        $linhas = [];

        foreach ($matriz as $indice => $linha) {
            if ($indice <= $indiceCabecalho) {
                continue;
            }

            $dados = [];

            foreach ($colunas as $posicao => $nome) {
                $dados[$nome] = $linha[$posicao] ?? null;
            }

            // Linha sem nome nao e pessoa — e rodape, total ou sobra de
            // formatacao da exportacao.
            if (trim((string) ($dados['Nome'] ?? '')) === '') {
                continue;
            }

            $linhas[] = ['numero' => $indice + 1, 'dados' => $dados];
        }

        return $linhas;
    }

    /**
     * @return list<list<mixed>>
     *
     * @throws PlanilhaIlegivel
     */
    private static function matriz(string $caminho): array
    {
        try {
            $leitor = IOFactory::createReaderForFile($caminho);
            $leitor->setReadDataOnly(true);

            /** @var list<list<mixed>> $matriz */
            $matriz = $leitor->load($caminho)
                ->getActiveSheet()
                ->toArray(null, true, false, false);
        } catch (Throwable $erro) {
            throw new PlanilhaIlegivel(
                "Nao consegui abrir [{$caminho}]: {$erro->getMessage()}",
                previous: $erro,
            );
        }

        return $matriz;
    }

    /**
     * @param  list<list<mixed>>  $matriz
     */
    private static function acharCabecalho(array $matriz): ?int
    {
        foreach ($matriz as $indice => $linha) {
            $normalizadas = array_map(
                static fn (mixed $celula): string => self::normalizar($celula),
                $linha,
            );

            $encontradas = 0;

            // str_contains, nao igualdade: casa "nome" tanto em "Nome" quanto
            // em "Nome Completo". Risco aceito para os dois formatos
            // conhecidos — uma terceira exportacao com coluna "Sobrenome"
            // tambem casaria aqui, colunas() mapearia para o rotulo cru
            // "Sobrenome" (sem entrada em CANONICOS), e o dados['Nome'] em
            // linhas() nunca existiria: toda linha cairia no guard de "sem
            // nome" e a planilha inteira sairia vazia, em silencio. Nao
            // restringir so por causa disso — dois arquivos nao justificam.
            foreach (self::OBRIGATORIAS as $obrigatoria) {
                foreach ($normalizadas as $nome) {
                    if ($nome !== '' && str_contains($nome, $obrigatoria)) {
                        $encontradas++;

                        break;
                    }
                }
            }

            if ($encontradas === count(self::OBRIGATORIAS)) {
                return $indice;
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $cabecalho
     * @return array<int, string>
     */
    private static function colunas(array $cabecalho): array
    {
        $colunas = [];

        foreach ($cabecalho as $posicao => $celula) {
            $normalizado = self::normalizar($celula);

            if ($normalizado === '') {
                continue;
            }

            $colunas[$posicao] = self::CANONICOS[$normalizado] ?? trim((string) $celula);
        }

        return $colunas;
    }

    /**
     * Chave de busca de coluna: sem caixa, sem acento, sem espaco sobrando.
     *
     * Usa Texto::semAcento() (ICU Transliterator) em vez de iconv direto —
     * iconv('UTF-8', 'ASCII//TRANSLIT', ...) troca o acento agudo por
     * apostrofo nesta plataforma ("Código" -> "c'odigo"), o que nunca bate
     * com as chaves de CANONICOS e faz a coluna cair pro rotulo cru.
     */
    private static function normalizar(mixed $valor): string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return '';
        }

        $texto = trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');

        return mb_strtolower(Texto::semAcento($texto));
    }
}
