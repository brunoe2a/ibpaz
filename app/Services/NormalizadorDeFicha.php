<?php

namespace App\Services;

use App\Rules\CpfValido;
use App\Support\Texto;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as DataDoExcel;
use Throwable;

/**
 * Limpeza dos dados que vem das planilhas do sistema antigo.
 *
 * Sao funcoes puras de proposito: entram 740 linhas de dado sujo e cada uma
 * precisa ser conferida sem tocar em banco, sem lancar excecao e sem parar a
 * importacao. **Todo metodo devolve o valor limpo ou `null`** — quem chama
 * decide o que fazer com o `null`, e o comando reporta.
 *
 * O criterio geral e conservador: na duvida, `null` mais uma linha no
 * relatorio valem mais que um dado errado gravado com cara de certo.
 */
class NormalizadorDeFicha
{
    /** Preposicoes que ficam minusculas no meio do nome. */
    private const PARTICULAS = ['de', 'da', 'do', 'das', 'dos', 'e', 'di', 'du', 'del', 'van', 'von'];

    /**
     * Grafias que aparecem nas planilhas e a forma correta.
     *
     * So as duas cidades que respondem por 406 dos 409 enderecos. Qualquer
     * outra cai no caso geral (caixa de titulo) — a lista existe para acertar
     * o acento, nao para catalogar o Brasil.
     */
    private const CIDADES = [
        'varzea grande' => 'Várzea Grande',
        'cuiaba' => 'Cuiabá',
    ];

    public static function cpf(mixed $valor): ?string
    {
        $digitos = self::digitos($valor);

        return $digitos !== null && CpfValido::passa($digitos) ? $digitos : null;
    }

    public static function nome(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $palavras = explode(' ', mb_strtolower($texto));

        $formatadas = array_map(
            function (string $palavra, int $posicao): string {
                // Particula so fica minuscula no meio: "Dos Santos" vira
                // "dos Santos", mas "Da Silva" no comeco continua "Da Silva".
                if ($posicao > 0 && in_array($palavra, self::PARTICULAS, true)) {
                    return $palavra;
                }

                return mb_convert_case($palavra, MB_CASE_TITLE);
            },
            $palavras,
            array_keys($palavras),
        );

        return implode(' ', $formatadas);
    }

    /**
     * Data de nascimento ou de batismo.
     *
     * Aceita os dois formatos das planilhas: serial do Excel (ficha-1) e
     * `dd/mm/aaaa` (ficha-2). Data no futuro e recusada — ninguem nasce ou se
     * batiza amanha, entao e erro de digitacao.
     */
    public static function data(mixed $valor): ?CarbonImmutable
    {
        if (is_numeric($valor) && (float) $valor > 0) {
            try {
                $convertida = CarbonImmutable::instance(
                    DataDoExcel::excelToDateTimeObject((float) $valor),
                );
            } catch (Throwable) {
                return null;
            }

            return self::plausivel($convertida->startOfDay());
        }

        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        // createFromFormat('d/m/Y', ...) nao e strict (31/02/2000 vira 2000-03-02
        // sem reclamar) e comparar a saida formatada contra o texto rejeita dia/mes
        // sem zero a esquerda (1/1/1991 tambem seria descartado, sendo valido).
        // Extrair as partes e validar com checkdate() resolve os dois problemas.
        if (! preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $texto, $partes)) {
            return null;
        }

        [, $dia, $mes, $ano] = array_map('intval', $partes);

        if (! checkdate($mes, $dia, $ano)) {
            return null;
        }

        $convertida = CarbonImmutable::create($ano, $mes, $dia);

        return $convertida === null ? null : self::plausivel($convertida->startOfDay());
    }

    /**
     * Telefone com DDD.
     *
     * O corte e em 10 digitos porque e o piso do `digits_between:10,11` da
     * ficha. Deixar entrar um numero de 8 digitos gravaria uma proposta que a
     * secretaria nao conseguiria salvar depois de aprovar sem antes corrigir
     * o telefone — o dado incompleto atrapalharia mais do que ajuda.
     */
    public static function telefone(mixed $valor): ?string
    {
        $digitos = self::digitos($valor);

        if ($digitos === null) {
            return null;
        }

        $tamanho = strlen($digitos);

        return $tamanho === 10 || $tamanho === 11 ? $digitos : null;
    }

    public static function cep(mixed $valor): ?string
    {
        $digitos = self::digitos($valor);

        return $digitos !== null && strlen($digitos) === 8 ? $digitos : null;
    }

    public static function cidade(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $chave = mb_strtolower(Texto::semAcento($texto));

        return self::CIDADES[$chave] ?? self::nome($texto);
    }

    public static function email(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $minusculo = mb_strtolower($texto);

        return filter_var($minusculo, FILTER_VALIDATE_EMAIL) === false ? null : $minusculo;
    }

    public static function uf(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null || mb_strlen($texto) !== 2) {
            return null;
        }

        return mb_strtoupper($texto);
    }

    /** Texto aparado, com espacos internos colapsados, ou null se vazio. */
    private static function texto(mixed $valor): ?string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return null;
        }

        $limpo = trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');

        return $limpo === '' ? null : $limpo;
    }

    private static function digitos(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $texto) ?? '';

        return $digitos === '' ? null : $digitos;
    }

    /** Recusa data fora da faixa em que um ser humano vivo poderia ter nascido. */
    private static function plausivel(CarbonImmutable $data): ?CarbonImmutable
    {
        if ($data->isFuture() || $data->year < 1900) {
            return null;
        }

        return $data;
    }
}
