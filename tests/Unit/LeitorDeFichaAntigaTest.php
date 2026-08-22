<?php

namespace Tests\Unit;

use App\Exceptions\PlanilhaIlegivel;
use App\Services\LeitorDeFichaAntiga;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PHPUnit\Framework\TestCase;

class LeitorDeFichaAntigaTest extends TestCase
{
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
     * Gera um .xls de verdade para o teste.
     *
     * As planilhas reais sao dado pessoal de 740 pessoas e nao entram no
     * repositorio — o fixture e construido aqui, com a mesma forma e dados
     * inventados.
     *
     * @param  list<list<mixed>>  $linhas
     */
    private function planilha(array $linhas): string
    {
        $planilha = new Spreadsheet;
        $aba = $planilha->getActiveSheet();
        $aba->setTitle('Consulta');
        $aba->fromArray($linhas, null, 'A1', true);

        $caminho = tempnam(sys_get_temp_dir(), 'ficha').'.xls';
        (new Xls($planilha))->save($caminho);
        $this->temporarios[] = $caminho;

        return $caminho;
    }

    public function test_le_layout_com_cabecalho_na_primeira_linha(): void
    {
        // Forma da ficha-2.
        $caminho = $this->planilha([
            ['Endereço', 'Data de Nasc', 'CPF', 'Nome', 'Cargo', 'Celular'],
            ['Rua I', '26/09/1984', '00413032108', 'ADÉLIA NONATA', 'Membro', '(65) 99695-5488'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertCount(1, $linhas);
        $this->assertSame('ADÉLIA NONATA', $linhas[0]['dados']['Nome']);
        $this->assertSame('Rua I', $linhas[0]['dados']['Endereço']);
        // O numero e o da linha na planilha, contando o cabecalho — e o que a
        // secretaria ve ao abrir o arquivo para conferir.
        $this->assertSame(2, $linhas[0]['numero']);
    }

    public function test_le_layout_com_cabecalho_na_terceira_linha(): void
    {
        // Forma da ficha-1: duas linhas de titulo antes do cabecalho.
        $caminho = $this->planilha([
            [null, null, null, null, null],
            ['Congregação => IGREJA BATISTA DA PAZ DE CUIABÁ', null, null, null, null],
            ['Código', 'Nome', 'Cargo', 'Data de nascimento', 'CPF'],
            [5, 'LAÍZE SANTOS', null, 33239, '004.743.301-92'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertCount(1, $linhas);
        $this->assertSame('LAÍZE SANTOS', $linhas[0]['dados']['Nome']);
        $this->assertSame(4, $linhas[0]['numero']);
    }

    public function test_ignora_linhas_sem_nome(): void
    {
        $caminho = $this->planilha([
            ['Nome', 'CPF'],
            ['ANA', '00474330192'],
            ['   ', '06361063909'],
            [null, null],
        ]);

        $this->assertCount(1, LeitorDeFichaAntiga::linhas($caminho));
    }

    public function test_planilha_sem_cabecalho_reconhecivel_e_recusada(): void
    {
        $caminho = $this->planilha([
            ['Coluna A', 'Coluna B'],
            ['x', 'y'],
        ]);

        $this->expectException(PlanilhaIlegivel::class);

        LeitorDeFichaAntiga::linhas($caminho);
    }

    public function test_cabecalho_e_casado_sem_caixa_e_sem_acento(): void
    {
        // A mesma coluna aparece como "CPF", "Cpf" e "cpf " em exportacoes
        // diferentes do sistema antigo.
        $caminho = $this->planilha([
            ['  nome ', 'Cpf'],
            ['ANA', '00474330192'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertSame('ANA', $linhas[0]['dados']['Nome']);
        $this->assertSame('00474330192', $linhas[0]['dados']['CPF']);
    }

    public function test_cabecalho_com_acento_e_casado_para_o_nome_canonico(): void
    {
        // Regressao: iconv('UTF-8', 'ASCII//TRANSLIT', ...) troca o acento
        // agudo por apostrofo nesta plataforma ("código" -> "c'odigo"), o que
        // nunca bate com a chave 'codigo' do mapa CANONICOS.
        //
        // O cabecalho usa "código" em MINUSCULO de proposito: quando o
        // casamento falha, colunas() cai para o rotulo cru trim((string)
        // $celula) — e se o cabecalho fosse "Código" (com C maiusculo), o
        // rotulo cru ja seria identico ao valor canonico "Código", e o teste
        // passaria com as duas implementacoes sem discriminar nada. Com
        // "código" minusculo, o rotulo cru ("código") e o valor canonico
        // ("Código") sao strings diferentes: so bate se o casamento via
        // CANONICOS de fato aconteceu.
        $caminho = $this->planilha([
            ['código', 'Nome', 'Endereço', 'Data de Nasc', 'CPF'],
            [5, 'ANA', 'Rua I', '26/09/1984', '00474330192'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertSame(['Código', 'Nome', 'Endereço', 'Data de nascimento', 'CPF'], array_keys($linhas[0]['dados']));
        $this->assertSame(5, $linhas[0]['dados']['Código']);
        $this->assertSame('ANA', $linhas[0]['dados']['Nome']);
        $this->assertSame('Rua I', $linhas[0]['dados']['Endereço']);
        $this->assertSame('26/09/1984', $linhas[0]['dados']['Data de nascimento']);
        $this->assertSame('00474330192', $linhas[0]['dados']['CPF']);
    }

    public function test_arquivo_corrompido_e_recusado(): void
    {
        // Bytes aleatorios, nao texto: um .xls com texto puro tem mime
        // "text/plain", que o Reader\Csv do PhpSpreadsheet aceita
        // (canRead() inclui "text/plain" na lista de tipos suportados) —
        // IOFactory acabaria escolhendo o leitor de CSV, load() teria
        // sucesso, e o unico jeito de sobrar PlanilhaIlegivel seria pela
        // falta de cabecalho reconhecivel, o mesmo caminho que
        // test_planilha_sem_cabecalho_reconhecivel_e_recusada ja cobre.
        // random_bytes() e "application/octet-stream" (ou equivalente),
        // que nenhum leitor aceita: IOFactory nao acha reader, load()
        // lanca, e matriz() precisa converter isso em PlanilhaIlegivel —
        // nao deixar a excecao interna do PhpSpreadsheet vazar para quem
        // chama. E esse o branch que este teste cobre.
        $caminho = tempnam(sys_get_temp_dir(), 'ficha').'.xls';
        file_put_contents($caminho, random_bytes(2048));
        $this->temporarios[] = $caminho;

        $this->expectException(PlanilhaIlegivel::class);

        LeitorDeFichaAntiga::linhas($caminho);
    }
}
