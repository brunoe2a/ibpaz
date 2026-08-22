<?php

namespace Tests\Feature\Services;

use App\Exceptions\FalhaAoMoverArquivo;
use App\Services\ArquivoDoSistema;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * `mover()` apaga arquivo de verdade (a origem, depois de copiar) — sem teste
 * proprio, um erro de logica ali passaria batido ate alguem notar uma foto
 * sumida em producao.
 *
 * De proposito **sem** `RefreshDatabase`: `mover()` adia o `delete()` da
 * origem para `DB::afterCommit()`, e esse callback so roda de fato fora de
 * uma transacao (ou quando ela confirma). Sob `RefreshDatabase` — que envolve
 * cada teste numa transacao que so e revertida, nunca confirmada — o
 * callback nunca dispararia, e os testes de "a origem sumiu" quebrariam por
 * um motivo que nao tem nada a ver com o que estao provando.
 */
class ArquivoDoSistemaTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    private function servico(): ArquivoDoSistema
    {
        return app(ArquivoDoSistema::class);
    }

    public function test_mover_copia_o_arquivo_para_o_disco_padrao_e_apaga_a_origem(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        Storage::disk('local')->put('privado/pre-cadastros/foto.jpg', 'conteudo-da-foto');

        $destino = $this->servico()->mover('privado/pre-cadastros/foto.jpg', 'local', 'membros');

        $this->assertNotNull($destino);
        Storage::disk('public')->assertExists($destino);
        $this->assertSame('conteudo-da-foto', Storage::disk('public')->get($destino));
        Storage::disk('local')->assertMissing('privado/pre-cadastros/foto.jpg');
    }

    public function test_mover_nao_apaga_a_origem_se_a_transacao_reverter_depois(): void
    {
        // `mover()` e chamado de dentro do `DB::transaction()` de
        // `AprovarPreCadastro::aprovar()`. Se algo DEPOIS da copia falhar
        // (sincronizar filhos, salvar a proposta), a transacao reverte — e a
        // origem tem que continuar existindo, senao a proposta volta a
        // pendente apontando para um caminho que ja nao existe mais.
        Storage::fake('local');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        Storage::disk('local')->put('privado/foto.jpg', 'conteudo-da-foto');

        try {
            DB::transaction(function (): void {
                $this->servico()->mover('privado/foto.jpg', 'local', 'membros');

                throw new RuntimeException('falha simulada depois da copia');
            });

            $this->fail('esperava RuntimeException simulada');
        } catch (RuntimeException $e) {
            $this->assertSame('falha simulada depois da copia', $e->getMessage());
        }

        Storage::disk('local')->assertExists('privado/foto.jpg');
    }

    public function test_mover_devolve_null_quando_nao_ha_origem(): void
    {
        $this->assertNull($this->servico()->mover(null, 'local', 'membros'));
        $this->assertNull($this->servico()->mover('', 'local', 'membros'));
    }

    public function test_mover_devolve_null_quando_a_origem_nao_existe(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        $destino = $this->servico()->mover('privado/nao-existe.jpg', 'local', 'membros');

        $this->assertNull($destino);
    }

    public function test_mover_nao_copia_arquivo_de_conteudo_vazio(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);

        Storage::disk('local')->put('privado/vazio.jpg', '');

        $destino = $this->servico()->mover('privado/vazio.jpg', 'local', 'membros');

        $this->assertNull($destino);
        // Um arquivo de 0 bytes nao e "sucesso" — a origem continua intacta,
        // nao apagada como se a copia tivesse dado certo.
        Storage::disk('local')->assertExists('privado/vazio.jpg');
    }

    public function test_mover_lanca_excecao_quando_a_escrita_no_destino_falha(): void
    {
        config(['filesystems.default' => 'public']);

        $origem = Mockery::mock(Filesystem::class);
        $origem->shouldReceive('exists')->once()->with('privado/foto.jpg')->andReturnTrue();
        $origem->shouldReceive('get')->once()->with('privado/foto.jpg')->andReturn('conteudo-da-foto');
        $origem->shouldNotReceive('delete');

        $destino = Mockery::mock(Filesystem::class);
        $destino->shouldReceive('put')->once()->andReturnFalse();

        Storage::shouldReceive('disk')->with('local')->andReturn($origem);
        Storage::shouldReceive('disk')->with('public')->andReturn($destino);

        $this->expectException(FalhaAoMoverArquivo::class);

        $this->servico()->mover('privado/foto.jpg', 'local', 'membros');
    }
}
