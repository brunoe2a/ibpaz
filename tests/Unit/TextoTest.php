<?php

namespace Tests\Unit;

use App\Support\Texto;
use PHPUnit\Framework\TestCase;

class TextoTest extends TestCase
{
    public function test_sem_acento_converte_acentos(): void
    {
        $this->assertSame('Varzea', Texto::semAcento('Várzea'));
    }

    public function test_sem_acento_converte_codigo_com_cedilha(): void
    {
        $this->assertSame('Codigo', Texto::semAcento('Código'));
    }

    public function test_sem_acento_converte_diacono_com_acento(): void
    {
        $this->assertSame('Diacono', Texto::semAcento('Diácono'));
    }

    public function test_sem_acento_converte_endereco_com_til(): void
    {
        $this->assertSame('Endereco', Texto::semAcento('Endereço'));
    }

    public function test_sem_acento_preserva_maiusculas_e_minusculas(): void
    {
        $this->assertSame('Sao Paulo', Texto::semAcento('São Paulo'));
        $this->assertSame('SAO PAULO', Texto::semAcento('SÃO PAULO'));
    }

    public function test_sem_acento_sem_acentos_passa_intacto(): void
    {
        $this->assertSame('Saudade', Texto::semAcento('Saudade'));
    }
}
