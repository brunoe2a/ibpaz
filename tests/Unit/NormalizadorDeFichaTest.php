<?php

namespace Tests\Unit;

use App\Services\NormalizadorDeFicha;
use PHPUnit\Framework\TestCase;

class NormalizadorDeFichaTest extends TestCase
{
    public function test_cpf_tira_a_mascara(): void
    {
        $this->assertSame('00474330192', NormalizadorDeFicha::cpf('004.743.301-92'));
    }

    public function test_cpf_invalido_vira_null(): void
    {
        $this->assertNull(NormalizadorDeFicha::cpf('004.743.301-93'));
        $this->assertNull(NormalizadorDeFicha::cpf(''));
        $this->assertNull(NormalizadorDeFicha::cpf(null));
    }

    public function test_nome_sai_da_caixa_alta_com_preposicoes_minusculas(): void
    {
        // As duas planilhas guardam nome em CAIXA ALTA.
        $this->assertSame(
            'Marici Raquel dos Santos',
            NormalizadorDeFicha::nome('MARICI RAQUEL DOS SANTOS '),
        );
        $this->assertSame(
            'Adélia Nonata da Silva',
            NormalizadorDeFicha::nome('ADÉLIA NONATA DA SILVA'),
        );
    }

    public function test_nome_colapsa_espacos_repetidos(): void
    {
        $this->assertSame('Ana Maria', NormalizadorDeFicha::nome('  ANA    MARIA  '));
    }

    public function test_data_aceita_serial_do_excel(): void
    {
        // ficha-1 guarda data como numero serial.
        $this->assertSame('1991-01-01', NormalizadorDeFicha::data(33239)?->toDateString());
        $this->assertSame('1986-06-07', NormalizadorDeFicha::data(31570)?->toDateString());
    }

    public function test_data_aceita_dia_mes_ano(): void
    {
        // ficha-2 guarda data como texto dd/mm/aaaa.
        $this->assertSame('1984-09-26', NormalizadorDeFicha::data('26/09/1984')?->toDateString());
    }

    public function test_data_absurda_vira_null(): void
    {
        // Caso real: Lauana Wobeto, ficha-1, com "0977-01-05".
        $this->assertNull(NormalizadorDeFicha::data('0977-01-05'));
        $this->assertNull(NormalizadorDeFicha::data(''));
        $this->assertNull(NormalizadorDeFicha::data(null));
    }

    public function test_data_no_futuro_vira_null(): void
    {
        // Ninguem nasce amanha; e erro de digitacao, nao dado.
        $this->assertNull(NormalizadorDeFicha::data('01/01/2099'));
    }

    public function test_data_com_dia_invalido_overflow_vira_null(): void
    {
        // createFromFormat nao e strict: 31/02/2000 vira 2000-03-02.
        // Re-formatar evita gravar data errada com cara de certa.
        $this->assertNull(NormalizadorDeFicha::data('31/02/2000'));
        $this->assertNull(NormalizadorDeFicha::data('30/02/2020'));
    }

    public function test_data_leap_day_valido_passa(): void
    {
        // 29/02 em ano bissexto e valido.
        $this->assertSame('2020-02-29', NormalizadorDeFicha::data('29/02/2020')?->toDateString());
    }

    public function test_data_sem_zero_a_esquerda_e_aceita(): void
    {
        // Regressao: comparar a saida formatada (que sempre tem zero a esquerda)
        // contra o texto original rejeitava datas legitimas como esta.
        $this->assertSame('1991-01-01', NormalizadorDeFicha::data('1/1/1991')?->toDateString());
        $this->assertSame('1984-09-26', NormalizadorDeFicha::data('26/9/1984')?->toDateString());
    }

    public function test_data_29_de_fevereiro_fora_de_ano_bissexto_vira_null(): void
    {
        // 2021 nao e bissexto — prova que quem decide e o checkdate(), nao so o regex.
        $this->assertNull(NormalizadorDeFicha::data('29/02/2021'));
    }

    public function test_telefone_mantem_dez_e_onze_digitos(): void
    {
        $this->assertSame('65981197693', NormalizadorDeFicha::telefone('(65) 98119-7693   '));
        $this->assertSame('6532519990', NormalizadorDeFicha::telefone('(65) 3251-9990'));
    }

    public function test_telefone_curto_demais_vira_null(): void
    {
        // Abaixo de 10 digitos o numero nao passaria no `digits_between:10,11`
        // da ficha — entraria na proposta e travaria a edicao depois.
        $this->assertNull(NormalizadorDeFicha::telefone('92509990'));
        $this->assertNull(NormalizadorDeFicha::telefone('65'));
        $this->assertNull(NormalizadorDeFicha::telefone(''));
    }

    public function test_cep_fica_so_com_digitos(): void
    {
        $this->assertSame('78058620', NormalizadorDeFicha::cep('78.058-620'));
        $this->assertNull(NormalizadorDeFicha::cep('7805'));
        $this->assertNull(NormalizadorDeFicha::cep(''));
    }

    public function test_cidade_normaliza_grafia(): void
    {
        foreach (['VARZEA GRANDE', 'Várzea grande', 'várzea grande '] as $entrada) {
            $this->assertSame('Várzea Grande', NormalizadorDeFicha::cidade($entrada));
        }

        $this->assertSame('Cuiabá', NormalizadorDeFicha::cidade('CUIABA'));
        $this->assertSame('Cuiabá', NormalizadorDeFicha::cidade('Cuiabá'));

        // Entrada com acento errado ainda bate o mapa porque semAcento normaliza.
        $this->assertSame('Várzea Grande', NormalizadorDeFicha::cidade('Varzéa Grande'));
    }

    public function test_cidade_desconhecida_so_ganha_caixa_de_titulo(): void
    {
        $this->assertSame(
            'Nossa Senhora do Livramento',
            NormalizadorDeFicha::cidade('NOSSA SENHORA DO LIVRAMENTO'),
        );
    }

    public function test_uf_vira_caixa_alta_de_duas_letras(): void
    {
        $this->assertSame('MT', NormalizadorDeFicha::uf('mt'));
        $this->assertNull(NormalizadorDeFicha::uf('Mato Grosso'));
        $this->assertNull(NormalizadorDeFicha::uf(''));
    }

    public function test_email_e_aparado_e_minusculo(): void
    {
        $this->assertSame('marici.raquel@gmail.com', NormalizadorDeFicha::email('  Marici.Raquel@Gmail.com '));
    }

    public function test_email_invalido_vira_null(): void
    {
        $this->assertNull(NormalizadorDeFicha::email('nao-e-email'));
        $this->assertNull(NormalizadorDeFicha::email(''));
        $this->assertNull(NormalizadorDeFicha::email(null));
    }
}
