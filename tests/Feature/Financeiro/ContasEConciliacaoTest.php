<?php

namespace Tests\Feature\Financeiro;

use App\Enums\FormaEntrada;
use App\Enums\PrioridadeChamado;
use App\Enums\StatusChamado;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Http\Controllers\Financeiro\RelatorioFinanceiroController;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ContaPagar;
use App\Models\ContribuicaoTipo;
use App\Models\ExtratoLinha;
use App\Models\FinanceiroConfiguracao;
use App\Models\Lancamento;
use App\Models\Membro;
use App\Models\Orcamento;
use App\Models\PlanoConta;
use App\Models\Setor;
use App\Models\User;
use App\Services\DispararLembretes;
use App\Services\Financeiro\ConciliarExtrato;
use App\Services\Financeiro\ContasAPagar;
use App\Services\Financeiro\ExportacaoContabil;
use App\Services\Financeiro\FechamentoMensal;
use App\Services\Financeiro\ImportarExtrato;
use App\Services\Financeiro\LivroCaixa;
use App\Services\Financeiro\RelatorioFinanceiro;
use App\Support\Permissoes;
use Database\Seeders\FinanceiroSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ContasEConciliacaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private ContaFinanceira $banco;

    private User $tesoureiro;

    private User $outro;

    private ContasAPagar $contas;

    private LivroCaixa $livro;

    private const OFX = <<<'OFX'
    OFXHEADER:100
    <OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKTRANLIST>
    <STMTTRN>
    <TRNTYPE>DEBIT
    <DTPOSTED>20261110120000[-3:BRT]
    <TRNAMT>-12.50
    <FITID>A1
    <MEMO>Tarifa bancaria
    </STMTTRN>
    <STMTTRN>
    <TRNTYPE>CREDIT
    <DTPOSTED>20261111
    <TRNAMT>100,00
    <FITID>A2
    <NAME>Pix recebido
    </BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>
    OFX;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->seed(FinanceiroSeeder::class);

        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $this->banco = ContaFinanceira::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Banco', 'tipo' => 'banco',
            'saldo_inicial' => 1000, 'data_saldo_inicial' => '2026-01-01',
        ]);
        $this->tesoureiro = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->sede->id]);
        $this->outro = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->sede->id]);
        $this->contas = app(ContasAPagar::class);
        $this->livro = app(LivroCaixa::class);
    }

    private function plano(string $codigo = '2.02'): int
    {
        return PlanoConta::query()->where('codigo', $codigo)->value('id');
    }

    private function dados(float $valor = 100): array
    {
        return [
            'congregacao_id' => $this->sede->id, 'descricao' => 'Luz', 'plano_conta_id' => $this->plano(),
            'valor' => $valor, 'vencimento' => '2026-11-20', 'competencia' => '2026-11-20',
        ];
    }

    private function conta(float $valor = 100): ContaPagar
    {
        return $this->contas->criar($this->dados($valor), 1, false, $this->tesoureiro)[0];
    }

    private function baixa(): array
    {
        return ['conta_id' => $this->banco->id, 'data_pagamento' => '2026-11-15'];
    }

    public function test_abaixo_da_alcada_aprova_sozinho(): void
    {
        $this->assertSame(ContaPagar::APROVADA, $this->conta(1000)->status);
        $this->assertSame(ContaPagar::ABERTA, $this->conta(1000.01)->status);
    }

    public function test_quem_cadastrou_nao_aprova_e_outra_pessoa_aprova(): void
    {
        $conta = $this->conta(5000);

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.aprovar', $conta))->assertSessionHasErrors('status');
        $this->assertSame(ContaPagar::ABERTA, $conta->fresh()->status);

        $this->actingAs($this->outro)->post(route('financeiro.contas-pagar.aprovar', $conta))->assertSessionHasNoErrors();
        $this->assertSame(ContaPagar::APROVADA, $conta->fresh()->status);
    }

    public function test_alcada_configuravel(): void
    {
        FinanceiroConfiguracao::create(['data_inicio' => '2026-01-01', 'alcada_aprovacao' => 50]);

        $this->assertSame(ContaPagar::ABERTA, $this->conta(100)->status);
    }

    public function test_parcelas_somam_o_total_exato(): void
    {
        $parcelas = $this->contas->criar($this->dados(100), 3, false, $this->tesoureiro);

        $this->assertSame(['33.33', '33.33', '33.34'], array_map(fn (ContaPagar $p) => $p->valor, $parcelas));
        $this->assertSame('2027-01-20', $parcelas[2]->vencimento->toDateString());
        $this->assertSame(1, collect($parcelas)->pluck('grupo_id')->unique()->count());
    }

    public function test_alcada_olha_o_total_da_compra_e_aprovar_vale_para_o_grupo(): void
    {
        $parcelas = $this->contas->criar($this->dados(3000), 3, false, $this->tesoureiro);

        $this->assertSame(ContaPagar::ABERTA, $parcelas[0]->status);

        $this->contas->aprovar($parcelas[0], $this->outro);

        $this->assertSame(3, ContaPagar::query()->where('status', ContaPagar::APROVADA)->count());
    }

    public function test_baixa_gera_um_lancamento_e_estorno_devolve_a_conta(): void
    {
        $conta = $this->conta();
        $this->contas->baixar($conta, $this->baixa(), $this->tesoureiro);

        $this->assertSame(ContaPagar::PAGA, $conta->fresh()->status);
        $this->assertSame('900.00', $this->livro->saldoDaConta($this->banco));

        try {
            $this->contas->baixar($conta->fresh(), $this->baixa(), $this->tesoureiro);
            $this->fail('Baixou duas vezes');
        } catch (ValidationException) {
        }

        $this->assertSame(1, Lancamento::count());

        $this->livro->estornar(Lancamento::firstOrFail(), $this->tesoureiro);

        $this->assertSame(ContaPagar::APROVADA, $conta->fresh()->status);
        $this->assertNull($conta->fresh()->lancamento_id);
        $this->assertSame('1000.00', $this->livro->saldoDaConta($this->banco));

        $this->contas->baixar($conta->fresh(), $this->baixa(), $this->tesoureiro);
        $this->assertSame('900.00', $this->livro->saldoDaConta($this->banco));
    }

    public function test_recorrencia_gera_a_proxima_uma_vez_so(): void
    {
        $conta = $this->contas->criar($this->dados(), 1, true, $this->tesoureiro)[0];

        $this->contas->baixar($conta, $this->baixa(), $this->tesoureiro);
        $this->assertSame(2, ContaPagar::count());
        $this->assertSame('2026-12-20', ContaPagar::query()->whereKeyNot($conta->id)->firstOrFail()->vencimento->toDateString());

        $this->livro->estornar(Lancamento::firstOrFail(), $this->tesoureiro);
        $this->contas->baixar($conta->fresh(), $this->baixa(), $this->tesoureiro);

        $this->assertSame(2, ContaPagar::count());
    }

    public function test_mes_fechado_impede_baixa(): void
    {
        FinanceiroConfiguracao::create(['data_inicio' => '2026-10-01']);
        app(FechamentoMensal::class)->fechar($this->sede->id, '2026-10-01', $this->tesoureiro);
        $conta = $this->contas->criar([...$this->dados(), 'competencia' => '2026-10-20'], 1, false, $this->tesoureiro)[0];

        $this->expectException(ValidationException::class);
        $this->contas->baixar($conta, $this->baixa(), $this->tesoureiro);
    }

    public function test_cancelar_pede_motivo_e_paga_nao_cancela(): void
    {
        $conta = $this->conta();

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.cancelar', $conta), ['motivo' => ''])->assertSessionHasErrors('motivo');

        $this->contas->baixar($conta, $this->baixa(), $this->tesoureiro);
        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.cancelar', $conta), ['motivo' => 'Errado'])->assertSessionHasErrors('status');
    }

    public function test_lembrete_vai_para_quem_edita_o_financeiro_da_congregacao(): void
    {
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->filial->id]);
        $this->contas->criar([...$this->dados(), 'vencimento' => '2026-11-10'], 1, false, $this->tesoureiro);
        $this->contas->criar([...$this->dados(), 'vencimento' => '2026-11-18'], 1, false, $this->tesoureiro);

        $motor = app(DispararLembretes::class);
        $motor->executar();
        $motor->executar();

        $this->assertSame(2, $this->tesoureiro->notifications()->count());
        $this->assertSame(0, $alheio->notifications()->count());
    }

    private function chamado(array $atributos = []): ChamadoManutencao
    {
        return ChamadoManutencao::create([
            'congregacao_id' => $this->sede->id,
            'setor_id' => Setor::create(['congregacao_id' => $this->sede->id, 'nome' => 'Templo', 'ativo' => true])->id,
            'titulo' => 'Trocar lâmpadas', 'descricao' => 'X', 'prioridade' => PrioridadeChamado::Media,
            'status' => StatusChamado::Concluido, 'data_abertura' => '2026-11-01', 'custo' => 250,
            'aberto_por' => $this->tesoureiro->id, ...$atributos,
        ]);
    }

    public function test_chamado_concluido_gera_conta_uma_vez(): void
    {
        $chamado = $this->chamado();

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.do-chamado', $chamado))->assertRedirect();
        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.do-chamado', $chamado))->assertRedirect();

        $conta = ContaPagar::query()->sole();
        $this->assertStringContainsString('Templo', $conta->descricao);
        $this->assertSame($chamado->id, $conta->origem_id);
    }

    public function test_chamado_aberto_nao_gera_conta(): void
    {
        $this->actingAs($this->tesoureiro)
            ->post(route('financeiro.contas-pagar.do-chamado', $this->chamado(['status' => StatusChamado::Aberto])))
            ->assertStatus(422);
    }

    public function test_anexo_rejeita_tipo_errado_e_so_baixa_quem_tem_acesso(): void
    {
        Storage::fake(config('filesystems.default'));
        $conta = $this->conta();
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->filial->id]);

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.anexos.store', $conta), [
            'arquivo' => UploadedFile::fake()->create('x.php', 5, 'text/plain'),
        ])->assertSessionHasErrors('arquivo');

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contas-pagar.anexos.store', $conta), [
            'arquivo' => UploadedFile::fake()->create('nota.pdf', 5, 'application/pdf'),
        ]);
        $anexo = $conta->anexos()->firstOrFail();

        $this->actingAs($this->tesoureiro)->get(route('financeiro.contas-pagar.anexos.baixar', [$conta, $anexo]))->assertOk();
        $this->actingAs($alheio)->get(route('financeiro.contas-pagar.anexos.baixar', [$conta, $anexo]))->assertForbidden();
    }

    public function test_ofx_sem_fechamento_e_reimportacao_nao_duplica(): void
    {
        $importador = app(ImportarExtrato::class);

        $this->assertSame(['importadas' => 2, 'ignoradas' => 0], $importador->importar($this->banco, self::OFX, 'x.ofx'));
        $this->assertSame(['importadas' => 0, 'ignoradas' => 2], $importador->importar($this->banco, self::OFX, 'x.ofx'));

        $linha = ExtratoLinha::query()->where('documento', 'A1')->firstOrFail();
        $this->assertSame('-12.50', $linha->valor);
        $this->assertSame('2026-11-10', $linha->data->toDateString());
        $this->assertSame('Pix recebido', ExtratoLinha::query()->where('documento', 'A2')->value('descricao'));
    }

    public function test_csv_sem_documento_reimporta_e_mantem_movimentos_iguais(): void
    {
        $csv = "Data;Historico;Valor\n10/11/2026;Pix;1.234,56\n10/11/2026;Pix;1.234,56\n11/11/2026;Tarifa;-5,00\n";
        $importador = app(ImportarExtrato::class);

        $this->assertSame(3, $importador->importar($this->banco, $csv, 'x.csv')['importadas']);
        $this->assertSame(0, $importador->importar($this->banco, $csv, 'x.csv')['importadas']);
        $this->assertSame('1234.56', ExtratoLinha::query()->firstOrFail()->valor);
    }

    public function test_arquivo_em_latin1_entra(): void
    {
        app(ImportarExtrato::class)->importar($this->banco, mb_convert_encoding("10/11/2026;Manutenção;-5,00\n", 'ISO-8859-1', 'UTF-8'), 'x.csv');

        $this->assertSame('Manutenção', ExtratoLinha::query()->value('descricao'));
    }

    public function test_upload_rejeita_tipo_errado_e_conta_alheia(): void
    {
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->filial->id]);
        $arquivo = UploadedFile::fake()->createWithContent('extrato.ofx', self::OFX);

        $this->actingAs($this->tesoureiro)->post(route('financeiro.conciliacao.importar'), [
            'conta_id' => $this->banco->id, 'arquivo' => UploadedFile::fake()->create('virus.exe', 5),
        ])->assertSessionHasErrors('arquivo');

        $this->actingAs($alheio)->post(route('financeiro.conciliacao.importar'), [
            'conta_id' => $this->banco->id, 'arquivo' => $arquivo,
        ])->assertSessionHasErrors('conta_id');

        $this->actingAs($this->tesoureiro)->post(route('financeiro.conciliacao.importar'), [
            'conta_id' => $this->banco->id, 'arquivo' => $arquivo,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, ExtratoLinha::count());
    }

    private function linha(float $valor = -100, string $data = '2026-11-15'): ExtratoLinha
    {
        app(ImportarExtrato::class)->importar($this->banco, "{$data};Pagamento;".str_replace('.', ',', (string) $valor)."\n", 'x.csv');

        return ExtratoLinha::query()->latest('id')->firstOrFail();
    }

    private function lancamento(string $data = '2026-11-13'): Lancamento
    {
        return $this->livro->registrar([
            'congregacao_id' => $this->sede->id, 'conta_id' => $this->banco->id, 'plano_conta_id' => $this->plano(),
            'tipo' => 'saida', 'valor' => 100, 'data_competencia' => $data, 'descricao' => 'Luz',
        ], $this->tesoureiro);
    }

    public function test_sugere_mesmo_valor_em_tres_dias_e_nao_concilia_sozinho(): void
    {
        $perto = $this->lancamento('2026-11-13');
        $this->lancamento('2026-11-05');
        $linha = $this->linha();

        $this->assertSame([$perto->id], app(ConciliarExtrato::class)->candidatos($linha)->pluck('id')->all());
        $this->assertSame(ExtratoLinha::PENDENTE, $linha->fresh()->status);
    }

    public function test_conciliado_nao_estorna_sem_desfazer(): void
    {
        $lancamento = $this->lancamento();
        $linha = $this->linha();
        $servico = app(ConciliarExtrato::class);
        $servico->conciliar($linha, $lancamento);

        try {
            $this->livro->estornar($lancamento, $this->tesoureiro);
            $this->fail('Estornou conciliado');
        } catch (ValidationException) {
        }

        $servico->desconciliar($linha->fresh());
        $this->livro->estornar($lancamento->fresh(), $this->tesoureiro);

        $this->assertSame(ExtratoLinha::PENDENTE, $linha->fresh()->status);
    }

    public function test_lancamento_nao_concilia_duas_linhas_nem_valor_diferente(): void
    {
        $lancamento = $this->lancamento();
        $servico = app(ConciliarExtrato::class);
        $servico->conciliar($this->linha(), $lancamento);

        $this->expectException(ValidationException::class);
        $servico->conciliar($this->linha(-100, '2026-11-14'), $lancamento);
    }

    public function test_criar_lancamento_da_linha_e_ignorar_com_motivo(): void
    {
        $linha = $this->linha(-12.5);

        $this->actingAs($this->tesoureiro)->post(route('financeiro.conciliacao.lancar', $linha), ['plano_conta_id' => $this->plano('1.02')])->assertSessionHasErrors('plano_conta_id');
        $this->actingAs($this->tesoureiro)->post(route('financeiro.conciliacao.lancar', $linha), ['plano_conta_id' => $this->plano('2.09')])->assertSessionHasNoErrors();

        $this->assertSame('987.50', $this->livro->saldoDaConta($this->banco));
        $this->assertSame(ExtratoLinha::CONCILIADO, $linha->fresh()->status);

        $outra = $this->linha(-1, '2026-11-14');
        $this->actingAs($this->tesoureiro)->post(route('financeiro.conciliacao.ignorar', $outra), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->actingAs($this->tesoureiro)->post(route('financeiro.conciliacao.ignorar', $outra), ['motivo' => 'Duplicado'])->assertSessionHasNoErrors();
    }

    public function test_conciliacao_isola_congregacao(): void
    {
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->filial->id]);
        $linha = $this->linha();

        $this->actingAs($alheio)->post(route('financeiro.conciliacao.ignorar', $linha), ['motivo' => 'Duplicado'])->assertForbidden();
        $this->actingAs($alheio)->post(route('financeiro.contas-pagar.aprovar', $this->conta(5000)))->assertForbidden();
    }

    public function test_previsto_contra_realizado_sem_transferencia_e_com_estorno(): void
    {
        $orcamento = Orcamento::create(['congregacao_id' => $this->sede->id, 'ano' => 2026]);
        $orcamento->itens()->create(['plano_conta_id' => $this->plano(), 'mes' => 11, 'valor' => 200]);
        $this->lancamento();
        $this->livro->estornar($this->lancamento(), $this->tesoureiro);
        $destino = ContaFinanceira::create(['congregacao_id' => $this->sede->id, 'nome' => 'Caixa', 'tipo' => 'caixa', 'data_saldo_inicial' => '2026-01-01']);
        $this->livro->transferir(['origem_id' => $this->banco->id, 'destino_id' => $destino->id, 'valor' => 50, 'data' => '2026-11-10'], $this->tesoureiro);

        $this->actingAs($this->tesoureiro)->get(route('financeiro.orcamento.index', ['ano' => 2026, 'mes' => 11]))
            ->assertInertia(fn ($pagina) => $pagina
                ->has('comparativo.planos', 1)
                ->where('comparativo.planos.0.previsto_mes', 200)
                ->where('comparativo.planos.0.realizado_mes', 100)
                ->where('comparativo.planos.0.variacao', -100)
                ->where('comparativo.planos.0.percentual', -50));
    }

    public function test_copiar_com_reajuste_e_alterar_aprovado_deixa_rastro(): void
    {
        $anterior = Orcamento::create(['congregacao_id' => $this->sede->id, 'ano' => 2025]);
        $anterior->itens()->create(['plano_conta_id' => $this->plano(), 'mes' => 1, 'valor' => 100]);

        $this->actingAs($this->tesoureiro)->post(route('financeiro.orcamento.copiar'), ['congregacao_id' => $this->sede->id, 'ano' => 2026, 'percentual' => 10]);

        $novo = Orcamento::query()->where('ano', 2026)->firstOrFail();
        $this->assertSame('110.00', $novo->itens()->firstOrFail()->valor);

        $this->actingAs($this->tesoureiro)->post(route('financeiro.orcamento.aprovar'), ['congregacao_id' => $this->sede->id, 'ano' => 2026]);
        $this->actingAs($this->tesoureiro)->put(route('financeiro.orcamento.guardar'), [
            'congregacao_id' => $this->sede->id, 'ano' => 2026, 'itens' => [['plano_conta_id' => $this->plano(), 'mes' => 2, 'valor' => 50]],
        ]);

        $this->assertTrue(Activity::query()->where('description', 'Orçamento aprovado alterado')->exists());
        $this->assertSame(1, $novo->itens()->count());
    }

    private function completarCodigos(): void
    {
        $this->banco->update(['codigo_contabil' => '1.1.1']);
        PlanoConta::query()->update(['codigo_contabil' => '3.1']);
    }

    public function test_exportacao_lista_o_que_falta(): void
    {
        $this->lancamento();

        $pendencias = app(ExportacaoContabil::class)->pendencias($this->sede->id, '2026-11-01', '2026-11-30');

        $this->assertSame(['Conta Banco', 'Plano 2.02 Água, luz e internet'], $pendencias);
        $this->actingAs($this->tesoureiro)->get(route('financeiro.exportacao.csv', ['inicio' => '2026-11-01', 'fim' => '2026-11-30']))->assertRedirect();
    }

    public function test_csv_consolida_contribuicao_sem_nome(): void
    {
        $this->completarCodigos();
        $membro = Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Fulana de Tal',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
        $tipo = ContribuicaoTipo::query()->where('nome', 'Dízimo')->firstOrFail();

        foreach ([10.10, 20.20] as $valor) {
            $this->actingAs($this->tesoureiro)->post(route('financeiro.contribuicoes.store'), [
                'congregacao_id' => $this->sede->id, 'conta_id' => $this->banco->id, 'membro_id' => $membro->id,
                'tipo_id' => $tipo->id, 'valor' => $valor, 'data_contribuicao' => '2026-11-10', 'forma' => 'pix',
            ])->assertSessionHasNoErrors();
        }

        $csv = app(ExportacaoContabil::class)->csv($this->sede->id, '2026-11-01', '2026-11-30', ['separador' => ';', 'data' => 'd/m/Y', 'decimal' => ',']);

        $this->assertStringNotContainsString('Fulana', $csv);
        $this->assertStringContainsString('10/11/2026;1.1.1;3.1;30,30;Dízimos;', $csv);
        $this->assertCount(2, array_filter(explode("\n", $csv)));
    }

    public function test_csv_neutraliza_formula(): void
    {
        $this->completarCodigos();
        $this->livro->registrar([
            'congregacao_id' => $this->sede->id, 'conta_id' => $this->banco->id, 'plano_conta_id' => $this->plano(),
            'tipo' => 'saida', 'valor' => 1, 'data_competencia' => '2026-11-10', 'descricao' => '=HYPERLINK("x")',
        ], $this->tesoureiro);

        $csv = app(ExportacaoContabil::class)->csv($this->sede->id, '2026-11-01', '2026-11-30', ['separador' => ';', 'data' => 'd/m/Y', 'decimal' => ',']);

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_relatorios_saem_para_o_conselho_e_respeitam_a_congregacao(): void
    {
        $this->lancamento();
        $conselho = $this->usuarioComPapel(Permissoes::PAPEL_CONSELHO_FISCAL);
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->filial->id]);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        foreach (RelatorioFinanceiroController::RELATORIOS as $relatorio) {
            $this->actingAs($conselho)->get(route('financeiro.relatorios', ['relatorio' => $relatorio]))->assertOk();
        }

        $this->actingAs($conselho)->get(route('financeiro.relatorios', ['relatorio' => 'demonstrativo', 'formato' => 'excel']))->assertOk();
        $this->actingAs($conselho)->get(route('relatorios.index'))->assertOk();
        $this->actingAs($secretaria)->get(route('financeiro.relatorios', ['relatorio' => 'demonstrativo']))->assertForbidden();

        $this->actingAs($alheio);
        $this->get(route('financeiro.conciliacao.index'))->assertOk();
        $this->assertSame(0.0, app(RelatorioFinanceiro::class)->resultado($this->filial->id, '2026-11-01', '2026-11-30')['despesas']);
    }

    public function test_conselho_le_e_nao_escreve(): void
    {
        $conselho = $this->usuarioComPapel(Permissoes::PAPEL_CONSELHO_FISCAL);

        $this->actingAs($conselho)->get(route('financeiro.contas-pagar.index'))->assertOk();
        $this->actingAs($conselho)->get(route('financeiro.orcamento.index'))->assertOk();
        $this->actingAs($conselho)->post(route('financeiro.contas-pagar.store'), $this->dados())->assertForbidden();
        $this->actingAs($conselho)->post(route('financeiro.contas-pagar.aprovar', $this->conta(5000)))->assertForbidden();
    }
}
