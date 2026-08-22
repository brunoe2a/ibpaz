<?php

namespace Tests\Unit;

use App\Rules\CpfValido;
use PHPUnit\Framework\TestCase;

class CpfValidoTest extends TestCase
{
    public function test_aceita_cpfs_reais_das_planilhas(): void
    {
        // Extraidos das fichas do sistema antigo — sao os que a importacao
        // precisa engolir sem reclamar.
        foreach (['00474330192', '06361063909', '41572548134', '00413032108'] as $cpf) {
            $this->assertTrue(CpfValido::passa($cpf), "CPF {$cpf} deveria ser valido");
        }
    }

    public function test_recusa_digito_verificador_errado(): void
    {
        $this->assertFalse(CpfValido::passa('00474330193'));
    }

    public function test_recusa_tamanho_diferente_de_onze(): void
    {
        $this->assertFalse(CpfValido::passa('0047433019'));
        $this->assertFalse(CpfValido::passa('004743301921'));
    }

    public function test_recusa_sequencia_repetida(): void
    {
        // 111.111.111-11 passa na conta do digito verificador, mas nao existe.
        $this->assertFalse(CpfValido::passa('11111111111'));
    }

    public function test_recusa_texto_com_mascara(): void
    {
        // A regra recebe digitos; mascara e responsabilidade de quem chama.
        $this->assertFalse(CpfValido::passa('004.743.301-92'));
    }
}
