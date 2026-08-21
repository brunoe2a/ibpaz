<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\CargoEclesiastico;
use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Services\ImportadorDeFichas;
use App\Support\ResultadoDaImportacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class ImportacaoTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $temporarios = [];

    protected function tearDown(): void
    {
        foreach ($this->temporarios as $caminho) {
            @unlink($caminho);
        }

        parent::tearDown();
    }

    /**
     * @param  list<list<mixed>>  $linhas
     */
    private function planilha(array $linhas): string
    {
        $planilha = new Spreadsheet;
        $planilha->getActiveSheet()->fromArray($linhas, null, 'A1', true);

        $caminho = tempnam(sys_get_temp_dir(), 'ficha').'.xls';
        (new Xls($planilha))->save($caminho);
        $this->temporarios[] = $caminho;

        return $caminho;
    }

    /** Forma da ficha-2: ficha completa, cabecalho na primeira linha. */
    private function planilhaCompleta(): string
    {
        return $this->planilha([
            ['Endereço', 'Data de Nasc', 'Fone Res.', 'Código', 'Bairro', 'RG', 'CPF', 'Cep', 'Cidade', 'Nome', 'Cargo', 'Celular', 'Batismo'],
            ['Rua I', '26/09/1984', '(65) 3251-9990', 186, 'Primeiro de Março', '15506797', '00413032108', '78.058-620', 'CUIABA', 'ADÉLIA NONATA DA SILVA', 'Diácono', '(65) 99695-5488', '29/04/2001'],
        ]);
    }

    /** Forma da ficha-1: ficha enxuta, cabecalho na terceira linha. */
    private function planilhaEnxuta(): string
    {
        return $this->planilha([
            [null, null, null, null, null, null, null],
            ['Congregação => IGREJA BATISTA DA PAZ DE CUIABÁ', null, null, null, null, null, null],
            ['Código', 'Nome', 'Cargo', 'Data de nascimento', 'CPF', 'Celular', 'Email'],
            [5, 'LAÍZE SANTOS', 'Membro', 33239, '004.743.301-92', '(65) 99629-9503', 'laize@exemplo.com '],
        ]);
    }

    private function importar(string $caminho, bool $simular = false): ResultadoDaImportacao
    {
        return app(ImportadorDeFichas::class)->importar(
            $caminho,
            Congregacao::factory()->sede()->create(),
            $simular,
        );
    }

    public function test_importa_a_ficha_completa_com_todos_os_campos(): void
    {
        $resultado = $this->importar($this->planilhaCompleta());

        $this->assertSame(1, $resultado->lidos);
        $this->assertSame(1, $resultado->criados);

        $proposta = PreCadastro::firstWhere('cpf', '00413032108');

        $this->assertNotNull($proposta);
        $this->assertSame('Adélia Nonata da Silva', $proposta->nome);
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->status);
        $this->assertSame(OrigemPreCadastro::Importacao, $proposta->origem);
        $this->assertSame(CargoEclesiastico::Diacono, $proposta->cargo);
        $this->assertSame('1984-09-26', $proposta->data_nascimento?->toDateString());
        $this->assertSame('2001-04-29', $proposta->batismo_data?->toDateString());
        $this->assertSame('Cuiabá', $proposta->cidade);
        $this->assertSame('78058620', $proposta->cep);
        $this->assertSame('65996955488', $proposta->celular);
        $this->assertSame('6532519990', $proposta->telefone_residencial);
        // O sexo nao existe em nenhuma das planilhas.
        $this->assertNull($proposta->sexo);
    }

    public function test_rg_nao_e_importado(): void
    {
        // Minimizacao LGPD: nenhum modulo do sistema usa RG.
        $this->importar($this->planilhaCompleta());

        $proposta = PreCadastro::firstWhere('cpf', '00413032108');

        $this->assertNotNull($proposta);
        $this->assertArrayNotHasKey('rg', $proposta->getAttributes());
    }

    public function test_importa_a_ficha_enxuta_com_serial_do_excel(): void
    {
        $this->importar($this->planilhaEnxuta());

        $proposta = PreCadastro::firstWhere('cpf', '00474330192');

        $this->assertNotNull($proposta);
        $this->assertSame('Laíze Santos', $proposta->nome);
        $this->assertSame('1991-01-01', $proposta->data_nascimento?->toDateString());
        $this->assertSame('laize@exemplo.com', $proposta->email);
    }

    public function test_guarda_a_referencia_da_linha_de_origem(): void
    {
        $caminho = $this->planilhaEnxuta();

        $this->importar($caminho);

        $proposta = PreCadastro::firstWhere('cpf', '00474330192');

        $this->assertNotNull($proposta->origem_referencia);
        // Basename do arquivo + o Codigo do sistema antigo: e o que permite
        // voltar na planilha e conferir a linha.
        $this->assertStringContainsString('#5', $proposta->origem_referencia);
    }

    public function test_linha_sem_cpf_e_rejeitada_e_nomeada_no_relatorio(): void
    {
        // Casos reais: Antonio dos Santos Mendonca e Joao Felipe Freire de
        // Souza, na ficha-1. Sem chave nao ha como evitar duplicata.
        $caminho = $this->planilha([
            ['Código', 'Nome', 'CPF'],
            [1, 'ANTÔNIO DOS SANTOS MENDONÇA', null],
        ]);

        $resultado = $this->importar($caminho);

        $this->assertSame(0, $resultado->criados);
        $this->assertSame(1, $resultado->rejeitados);
        $this->assertSame(0, PreCadastro::count());
        $this->assertStringContainsString('Antônio', $resultado->avisos[0]['nome']);
        $this->assertStringContainsString('CPF', $resultado->avisos[0]['motivo']);
    }

    public function test_data_invalida_entra_com_nascimento_nulo_e_gera_aviso(): void
    {
        // Caso real: Lauana Wobeto, com "0977-01-05" na ficha-1.
        $caminho = $this->planilha([
            ['Código', 'Nome', 'CPF', 'Data de nascimento'],
            [2, 'LAUANA WOBETO', '004.743.301-92', '0977-01-05'],
        ]);

        $resultado = $this->importar($caminho);

        $this->assertSame(1, $resultado->criados);
        $this->assertNull(PreCadastro::firstWhere('cpf', '00474330192')?->data_nascimento);
        $this->assertNotEmpty($resultado->avisos);
        $this->assertStringContainsString('nascimento', $resultado->avisos[0]['motivo']);
    }

    public function test_cargo_desconhecido_entra_nulo_com_aviso(): void
    {
        $caminho = $this->planilha([
            ['Código', 'Nome', 'CPF', 'Cargo'],
            [3, 'ANA MARIA', '004.743.301-92', 'Bispo Primaz'],
        ]);

        $resultado = $this->importar($caminho);

        $this->assertNull(PreCadastro::firstWhere('cpf', '00474330192')?->cargo);
        $this->assertStringContainsString('cargo', $resultado->avisos[0]['motivo']);
    }

    public function test_rodar_duas_vezes_atualiza_em_vez_de_duplicar(): void
    {
        $primeiro = $this->planilha([
            ['Código', 'Nome', 'CPF', 'Celular'],
            [5, 'LAÍZE SANTOS', '004.743.301-92', '(65) 99629-9503'],
        ]);

        $this->importar($primeiro);

        // Mesmo CPF, celular diferente na segunda planilha: so contar
        // "atualizados = 1" tambem passaria se a segunda rodada nao
        // escrevesse nada por cima da proposta pendente — o valor novo
        // precisa mesmo chegar no banco.
        $segundo = $this->planilha([
            ['Código', 'Nome', 'CPF', 'Celular'],
            [5, 'LAÍZE SANTOS', '004.743.301-92', '(65) 98888-7777'],
        ]);

        $resultado = $this->importar($segundo);

        $this->assertSame(0, $resultado->criados);
        $this->assertSame(1, $resultado->atualizados);
        $this->assertSame(1, PreCadastro::count());
        $this->assertSame('65988887777', PreCadastro::firstWhere('cpf', '00474330192')?->celular);
    }

    public function test_pula_quem_ja_e_membro(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);

        $resultado = $this->importar($this->planilhaEnxuta());

        $this->assertSame(0, $resultado->criados);
        $this->assertSame(1, $resultado->pulados);
        $this->assertSame(0, PreCadastro::count());
    }

    public function test_pula_quem_ja_e_membro_apagado_por_soft_delete(): void
    {
        // A ficha apagada ainda ocupa o CPF no indice unico de `membros` —
        // criar a proposta so adiaria o estouro para a hora da aprovacao.
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $membro->delete();

        $resultado = $this->importar($this->planilhaEnxuta());

        $this->assertSame(1, $resultado->pulados);
    }

    public function test_dry_run_nao_grava_nada(): void
    {
        $resultado = $this->importar($this->planilhaCompleta(), simular: true);

        $this->assertSame(1, $resultado->criados);
        $this->assertSame(0, PreCadastro::count());
    }

    public function test_comando_usa_a_sede_quando_nao_recebe_congregacao(): void
    {
        $sede = Congregacao::factory()->sede()->create();

        $this->artisan('ibpaz:importar-fichas', ['arquivos' => [$this->planilhaEnxuta()]])
            ->assertExitCode(0);

        $this->assertSame($sede->id, PreCadastro::first()?->congregacao_id);
    }

    public function test_comando_falha_quando_nao_ha_congregacao(): void
    {
        $this->artisan('ibpaz:importar-fichas', ['arquivos' => [$this->planilhaEnxuta()]])
            ->assertExitCode(1);
    }

    public function test_comando_falha_com_arquivo_inexistente(): void
    {
        Congregacao::factory()->sede()->create();

        $this->artisan('ibpaz:importar-fichas', ['arquivos' => ['/nao/existe.xls']])
            ->assertExitCode(1);
    }

    public function test_comando_nao_importa_nada_quando_um_dos_arquivos_nao_existe(): void
    {
        // Os caminhos sao conferidos todos antes de importar qualquer um —
        // senao um arquivo digitado errado no meio da lista deixaria o(s)
        // arquivo(s) anterior(es) gravado(s) sem que o operador soubesse.
        Congregacao::factory()->sede()->create();

        $this->artisan('ibpaz:importar-fichas', [
            'arquivos' => [$this->planilhaEnxuta(), '/nao/existe.xls'],
        ])->assertExitCode(1);

        $this->assertSame(0, PreCadastro::count());
    }

    public function test_comando_usa_a_congregacao_da_option(): void
    {
        Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        $this->artisan('ibpaz:importar-fichas', [
            'arquivos' => [$this->planilhaEnxuta()],
            '--congregacao' => $filial->id,
        ])->assertExitCode(0);

        $this->assertSame($filial->id, PreCadastro::first()?->congregacao_id);
    }

    public function test_comando_falha_com_congregacao_inexistente_e_nao_importa_nada(): void
    {
        Congregacao::factory()->sede()->create();

        $this->artisan('ibpaz:importar-fichas', [
            'arquivos' => [$this->planilhaEnxuta()],
            '--congregacao' => 999999,
        ])->assertExitCode(1);

        $this->assertSame(0, PreCadastro::count());
    }
}
