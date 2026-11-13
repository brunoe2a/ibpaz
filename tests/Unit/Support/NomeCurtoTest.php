<?php

namespace Tests\Unit\Support;

use App\Support\NomeCurto;
use PHPUnit\Framework\TestCase;

class NomeCurtoTest extends TestCase
{
    public function test_fica_com_primeiro_e_ultimo_nome(): void
    {
        $this->assertSame('Marcelo Silva', NomeCurto::de('Marcelo Azevedo da Silva'));
        $this->assertSame('Ana Souza', NomeCurto::de('Ana Souza'));
    }

    public function test_nome_de_uma_palavra_volta_igual(): void
    {
        $this->assertSame('Ana', NomeCurto::de('Ana'));
    }

    public function test_ignora_espacos_extras(): void
    {
        $this->assertSame('Maria Lima', NomeCurto::de("  Maria   Clara \t Lima  "));
        $this->assertSame('', NomeCurto::de('   '));
    }

    public function test_particula_no_fim_nao_conta_como_sobrenome(): void
    {
        $this->assertSame('João Silva', NomeCurto::de('João Silva de'));
        $this->assertSame('João Silva', NomeCurto::de('João Pedro Silva dos'));
        $this->assertSame('João', NomeCurto::de('João da'));
    }

    public function test_acentos_e_maiusculas_nas_particulas(): void
    {
        $this->assertSame('Álvaro Santos', NomeCurto::de('Álvaro Luiz Santos'));
        $this->assertSame('Ana Costa', NomeCurto::de('Ana Maria Costa DA'));
    }
}
