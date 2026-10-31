<?php

namespace Tests\Feature\Ui;

use Tests\TestCase;

class MarcaTest extends TestCase
{
    public function test_arquivos_da_marca_estao_publicados(): void
    {
        foreach (['icone-colorida.png', 'icone-branca.png', 'logo-colorida.png'] as $arquivo) {
            $this->assertFileExists(public_path('marca/'.$arquivo));
        }
    }

    public function test_cores_do_manual_estao_nos_tokens_do_tema(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        foreach (['#10182a', '#192846', '#1d79a6', '#7fceea'] as $cor) {
            $this->assertStringContainsString($cor, $css);
        }

        $this->assertStringNotContainsString('--primary: #2563eb', $css);
    }
}
