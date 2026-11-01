<?php

namespace Tests\Feature\Financeiro;

use App\Enums\CategoriaMovimentoEvento;
use App\Enums\FormaEntrada;
use App\Enums\StatusInscricao;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ContagemCulto;
use App\Models\Contribuicao;
use App\Models\ContribuicaoTipo;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Fechamento;
use App\Models\FinanceiroConfiguracao;
use App\Models\Fundo;
use App\Models\Lancamento;
use App\Models\Membro;
use App\Models\PlanoConta;
use App\Models\User;
use App\Services\Financeiro\ContagemDoCulto;
use App\Services\Financeiro\FechamentoMensal;
use App\Services\Financeiro\LivroCaixa;
use App\Services\Financeiro\RelatorioFinanceiro;
use App\Services\FinanceiroDoEvento;
use App\Services\PainelDaIgreja;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Database\Seeders\FinanceiroSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class TesourariaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private ContaFinanceira $caixa;

    private ContaFinanceira $banco;

    private User $tesoureiro;

    private LivroCaixa $livro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->seed(FinanceiroSeeder::class);

        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $this->caixa = $this->conta('Caixa', 100);
        $this->banco = $this->conta('Banco', 0);
        $this->tesoureiro = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->sede->id]);
        $this->livro = app(LivroCaixa::class);
    }

    private function conta(string $nome, float $saldo, ?Congregacao $congregacao = null): ContaFinanceira
    {
        return ContaFinanceira::create([
            'congregacao_id' => ($congregacao ?? $this->sede)->id, 'nome' => $nome, 'tipo' => 'caixa',
            'saldo_inicial' => $saldo, 'data_saldo_inicial' => '2026-01-01',
        ]);
    }

    private function plano(string $codigo): PlanoConta
    {
        return PlanoConta::query()->where('codigo', $codigo)->firstOrFail();
    }

    private function lancar(string $tipo = 'saida', float $valor = 10, string $data = '2026-11-10', array $extra = []): Lancamento
    {
        return $this->livro->registrar([
            'congregacao_id' => $this->sede->id, 'conta_id' => $this->caixa->id,
            'plano_conta_id' => $this->plano($tipo === 'saida' ? '2.04' : '1.02')->id, 'tipo' => $tipo,
            'valor' => $valor, 'data_competencia' => $data, 'descricao' => 'Teste', ...$extra,
        ], $this->tesoureiro);
    }

    private function membro(): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Ana Lima',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
    }

    private function contagem(?User $primeiro = null): ContagemCulto
    {
        return ContagemCulto::create([
            'congregacao_id' => $this->sede->id, 'data' => '2026-11-08', 'conta_id' => $this->caixa->id,
            'contado_por_1' => ($primeiro ?? $this->tesoureiro)->id,
        ]);
    }

    public function test_saldo_vem_dos_lancamentos_com_estorno_e_transferencia(): void
    {
        $this->lancar('entrada', 50);
        $saida = $this->lancar('saida', 30);
        $this->livro->transferir(['origem_id' => $this->caixa->id, 'destino_id' => $this->banco->id, 'valor' => 20, 'data' => '2026-11-11'], $this->tesoureiro);
        $this->assertSame('100.00', $this->livro->saldoDaConta($this->caixa));

        $this->livro->estornar($saida, $this->tesoureiro);

        $this->assertSame('130.00', $this->livro->saldoDaConta($this->caixa));
        $this->assertSame('20.00', $this->livro->saldoDaConta($this->banco));
        $this->assertSame(Lancamento::ESTORNADO, $saida->fresh()->status);
    }

    public function test_conta_inativa_nao_entra_no_saldo_do_dashboard(): void
    {
        $this->conta('Antiga', 1000)->update(['ativa' => false]);

        $painel = app(PainelDaIgreja::class)->tesouraria($this->tesoureiro, $this->sede->id);

        $this->assertSame((string) number_format((float) $this->livro->saldoDaConta($this->caixa), 2, '.', ''), $painel['saldo']);
    }

    public function test_previsto_nao_entra_no_saldo(): void
    {
        $this->lancar('saida', 30, extra: ['status' => Lancamento::PREVISTO]);

        $this->assertSame('100.00', $this->livro->saldoDaConta($this->caixa));
    }

    public function test_estornar_duas_vezes_e_recusado(): void
    {
        $lancamento = $this->lancar();
        $this->livro->estornar($lancamento, $this->tesoureiro);

        $this->expectException(ValidationException::class);
        $this->livro->estornar($lancamento->fresh(), $this->tesoureiro);
    }

    public function test_transferencia_fica_fora_de_receita_e_despesa_e_estorna_as_duas_pontas(): void
    {
        $this->livro->transferir(['origem_id' => $this->caixa->id, 'destino_id' => $this->banco->id, 'valor' => 20, 'data' => '2026-11-11'], $this->tesoureiro);

        $total = app(RelatorioFinanceiro::class)->resultado($this->sede->id, '2026-11-01', '2026-11-30');
        $this->assertSame(0.0, $total['receitas'] + $total['despesas']);

        $this->livro->estornar(Lancamento::query()->where('conta_id', $this->banco->id)->firstOrFail(), $this->tesoureiro);

        $this->assertSame('100.00', $this->livro->saldoDaConta($this->caixa));
        $this->assertSame('0.00', $this->livro->saldoDaConta($this->banco));
    }

    public function test_estorno_abate_a_receita_e_nao_vira_despesa(): void
    {
        $this->livro->estornar($this->lancar('entrada', 50), $this->tesoureiro);

        $total = app(RelatorioFinanceiro::class)->resultado($this->sede->id, '2026-11-01', '2026-11-30');

        $this->assertSame(0.0, $total['receitas']);
        $this->assertSame(0.0, $total['despesas']);
    }

    public function test_soma_com_centavos_nao_erra(): void
    {
        foreach (range(1, 30) as $vez) {
            $this->lancar('entrada', 0.10);
        }
        $this->lancar('entrada', 0.07);

        $this->assertSame('103.07', $this->livro->saldoDaConta($this->caixa));
    }

    public function test_saida_acima_do_fundo_pede_confirmacao_e_registra(): void
    {
        $fundo = Fundo::query()->where('nome', 'Missões')->firstOrFail();
        $dados = [
            'congregacao_id' => $this->sede->id, 'conta_id' => $this->caixa->id, 'plano_conta_id' => $this->plano('2.05')->id,
            'tipo' => 'saida', 'valor' => 10, 'data_competencia' => '2026-11-10', 'descricao' => 'Missionário',
            'status' => 'realizado', 'fundo_id' => $fundo->id,
        ];

        $this->actingAs($this->tesoureiro)->post(route('financeiro.lancamentos.store'), $dados)->assertSessionHasErrors('confirmar_fundo');
        $this->assertSame(0, Lancamento::count());

        $this->actingAs($this->tesoureiro)->post(route('financeiro.lancamentos.store'), [...$dados, 'confirmar_fundo' => true])->assertRedirect();
        $this->assertSame(1, Lancamento::count());
        $this->assertTrue(Activity::query()->where('log_name', 'fundo')->exists());
    }

    public function test_plano_automatico_e_de_outro_tipo_sao_recusados_a_mao(): void
    {
        $base = [
            'congregacao_id' => $this->sede->id, 'conta_id' => $this->caixa->id, 'tipo' => 'entrada', 'valor' => 10,
            'data_competencia' => '2026-11-10', 'descricao' => 'X', 'status' => 'realizado',
        ];

        $this->actingAs($this->tesoureiro)->post(route('financeiro.lancamentos.store'), [...$base, 'plano_conta_id' => $this->plano('1.05')->id])->assertSessionHasErrors('plano_conta_id');
        $this->actingAs($this->tesoureiro)->post(route('financeiro.lancamentos.store'), [...$base, 'plano_conta_id' => $this->plano('2.04')->id])->assertSessionHasErrors('plano_conta_id');
    }

    public function test_conta_do_plano_com_movimento_so_inativa(): void
    {
        $plano = $this->plano('2.04');
        $this->lancar();
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->delete(route('financeiro.plano.destroy', $plano))->assertRedirect();

        $this->assertFalse($plano->fresh()->ativa);
    }

    private function configurar(string $inicio = '2026-09-01'): void
    {
        FinanceiroConfiguracao::create(['data_inicio' => $inicio]);
    }

    public function test_mes_fechado_recusa_lancar_e_baixar_e_estorno_cai_no_mes_aberto(): void
    {
        $this->configurar();
        $antes = $this->lancar('saida', 10, '2026-09-10');
        $previsto = $this->lancar('saida', 10, '2026-09-11', ['status' => Lancamento::PREVISTO]);
        $fechamento = app(FechamentoMensal::class)->fechar($this->sede->id, '2026-09-01', $this->tesoureiro);
        $this->assertSame('90.00', $fechamento->saldo_final[$this->caixa->id]);

        try {
            $this->lancar('saida', 10, '2026-09-12');
            $this->fail('Aceitou lancamento em mes fechado');
        } catch (ValidationException) {
        }

        try {
            $this->livro->baixar($previsto, '2026-11-15', $this->tesoureiro);
            $this->fail('Aceitou baixa em mes fechado');
        } catch (ValidationException) {
        }

        $this->livro->estornar($antes, $this->tesoureiro);

        $contrario = Lancamento::query()->where('estorno_de_id', $antes->id)->firstOrFail();
        $this->assertSame('2026-11-15', $contrario->data_competencia->toDateString());
        $this->assertSame('90.00', $this->livro->saldoDaConta($this->caixa, '2026-09-30'));
    }

    public function test_fechar_exige_anteriores_e_nao_aceita_mes_corrente(): void
    {
        $this->configurar();
        $servico = app(FechamentoMensal::class);

        $this->expectException(ValidationException::class);
        $servico->fechar($this->sede->id, '2026-10-01', $this->tesoureiro);
    }

    public function test_mes_corrente_nao_fecha(): void
    {
        $this->configurar('2026-11-01');

        $this->expectException(ValidationException::class);
        app(FechamentoMensal::class)->fechar($this->sede->id, '2026-11-01', $this->tesoureiro);
    }

    public function test_reabrir_pede_permissao_e_motivo_e_deixa_rastro(): void
    {
        $this->configurar();
        $fechamento = app(FechamentoMensal::class)->fechar($this->sede->id, '2026-09-01', $this->tesoureiro);
        $conselho = $this->usuarioComPapel(Permissoes::PAPEL_CONSELHO_FISCAL);

        $this->actingAs($conselho)->post(route('financeiro.fechamento.reabrir', $fechamento), ['motivo' => 'Nota esquecida'])->assertForbidden();
        $this->actingAs($this->tesoureiro)->post(route('financeiro.fechamento.reabrir', $fechamento), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->actingAs($this->tesoureiro)->post(route('financeiro.fechamento.reabrir', $fechamento), ['motivo' => 'Nota esquecida'])->assertRedirect();

        $this->assertNull($fechamento->fresh()->fechado_em);
        $this->assertSame('Nota esquecida', $fechamento->fresh()->motivo_reabertura);
        $this->assertTrue(Activity::query()->where('log_name', 'fechamento')->where('event', 'updated')->exists());
        $this->lancar('saida', 5, '2026-09-20');
    }

    public function test_so_o_ultimo_mes_fechado_reabre(): void
    {
        $this->configurar();
        $servico = app(FechamentoMensal::class);
        $setembro = $servico->fechar($this->sede->id, '2026-09-01', $this->tesoureiro);
        $servico->fechar($this->sede->id, '2026-10-01', $this->tesoureiro);

        $this->expectException(ValidationException::class);
        $servico->reabrir($setembro, 'Motivo', $this->tesoureiro);
    }

    public function test_contagem_exige_segunda_pessoa_e_lancar_nao_duplica(): void
    {
        $segundo = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->sede->id]);
        $tipo = ContribuicaoTipo::query()->where('nome', 'Dízimo')->firstOrFail();
        $oferta = ContribuicaoTipo::query()->where('nome', 'Oferta')->firstOrFail();
        $membro = $this->membro();
        $contagem = $this->contagem();

        $this->actingAs($this->tesoureiro)->put(route('financeiro.contagens.itens', $contagem), ['itens' => [
            ['tipo_id' => $tipo->id, 'forma' => 'dinheiro', 'valor' => 50, 'membro_id' => $membro->id],
            ['tipo_id' => $tipo->id, 'forma' => 'dinheiro', 'valor' => 25.5, 'membro_id' => null],
            ['tipo_id' => $oferta->id, 'forma' => 'pix', 'valor' => 10],
        ]])->assertRedirect();

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contagens.lancar', $contagem))->assertSessionHasErrors('status');
        $this->actingAs($this->tesoureiro)->post(route('financeiro.contagens.conferir', $contagem))->assertSessionHasErrors('status');
        $this->actingAs($segundo)->post(route('financeiro.contagens.conferir', $contagem))->assertSessionHasNoErrors();

        $servico = app(ContagemDoCulto::class);
        $servico->lancar($contagem->fresh(), $segundo);
        $servico->lancar($contagem->fresh(), $segundo);

        $this->assertSame(2, Lancamento::count());
        $this->assertSame('75.50', Lancamento::query()->where('plano_conta_id', $tipo->plano_conta_id)->firstOrFail()->valor);
        $this->assertSame(3, Contribuicao::count());
        $this->assertSame(2, Contribuicao::query()->whereNull('membro_id')->count());
        $this->assertSame('185.50', $this->livro->saldoDaConta($this->caixa));
    }

    public function test_contagem_conferida_nao_aceita_itens(): void
    {
        $contagem = $this->contagem();
        $contagem->update(['status' => ContagemCulto::CONFERIDA]);
        $tipo = ContribuicaoTipo::query()->firstOrFail();

        $this->actingAs($this->tesoureiro)->put(route('financeiro.contagens.itens', $contagem), ['itens' => [
            ['tipo_id' => $tipo->id, 'forma' => 'pix', 'valor' => 10],
        ]]);

        $this->assertSame(0, $contagem->itens()->count());
    }

    private function evento(): Evento
    {
        return Evento::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Retiro', 'data_inicio' => '2026-11-20',
            'data_fim' => '2026-11-22', 'status' => 'planejamento',
        ]);
    }

    private function inscricao(Evento $evento, float $valor, string $data = '2026-11-15'): EventoInscricao
    {
        return $evento->inscricoes()->create([
            'nome_visitante' => 'Rita', 'data_inscricao' => $data, 'valor_pago' => $valor,
            'forma_pagamento' => 'Pix', 'status' => StatusInscricao::Confirmada,
        ]);
    }

    public function test_espelho_respeita_data_inicio_e_configuracao(): void
    {
        $financeiro = app(FinanceiroDoEvento::class);
        $evento = $this->evento();

        $financeiro->sincronizarInscricao($this->inscricao($evento, 100));
        $this->assertSame(0, Lancamento::count());

        $this->configurar('2026-11-01');
        $financeiro->sincronizarInscricao($this->inscricao($evento, 50, '2026-10-20'));
        $this->assertSame(0, Lancamento::count());

        $financeiro->sincronizarInscricao($this->inscricao($evento, 30));

        $espelho = Lancamento::query()->sole();
        $this->assertSame('30.00', $espelho->valor);
        $this->assertSame('pix', $espelho->forma);
        $this->assertSame('1.05', $espelho->plano->codigo);
    }

    public function test_editar_sem_mudar_o_valor_nao_suja_o_livro(): void
    {
        $this->configurar('2026-11-01');
        $financeiro = app(FinanceiroDoEvento::class);
        $inscricao = $this->inscricao($this->evento(), 30);

        $financeiro->sincronizarInscricao($inscricao);
        $financeiro->sincronizarInscricao($inscricao);
        $this->assertSame(1, Lancamento::count());

        $inscricao->update(['valor_pago' => 40]);
        $financeiro->sincronizarInscricao($inscricao);

        $this->assertSame('140.00', $this->livro->saldoDaConta($this->caixa));
    }

    public function test_estorno_do_evento_estorna_o_espelho(): void
    {
        $this->configurar('2026-11-01');
        $financeiro = app(FinanceiroDoEvento::class);
        $evento = $this->evento();
        $inscricao = $this->inscricao($evento, 30);
        $financeiro->sincronizarInscricao($inscricao);

        $financeiro->estornarInscricao($inscricao);

        $this->assertSame('100.00', $this->livro->saldoDaConta($this->caixa));
        $this->assertSame(['entradas' => 30.0, 'saidas' => 30.0], array_intersect_key($financeiro->resumo($evento->fresh()), ['entradas' => 1, 'saidas' => 1]));
    }

    public function test_estorno_de_entrada_anterior_ao_financeiro_e_saida_nova(): void
    {
        $financeiro = app(FinanceiroDoEvento::class);
        $inscricao = $this->inscricao($this->evento(), 30);
        $financeiro->sincronizarInscricao($inscricao);
        $this->configurar('2026-11-01');

        $financeiro->estornarInscricao($inscricao);

        $this->assertSame('70.00', $this->livro->saldoDaConta($this->caixa));
    }

    public function test_movimento_manual_do_evento_espelha_e_remover_estorna(): void
    {
        $this->configurar('2026-11-01');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $financeiro = app(FinanceiroDoEvento::class);
        $evento = $this->evento();

        $financeiro->registrarManual($evento, [
            'tipo' => 'saida', 'categoria' => CategoriaMovimentoEvento::Decoracao->value, 'descricao' => 'Flores', 'valor' => 20, 'data' => '2026-11-15',
        ], $usuario);
        $this->assertSame('80.00', $this->livro->saldoDaConta($this->caixa));

        $financeiro->removerManual($evento->movimentos()->firstOrFail(), $usuario);
        $this->assertSame('100.00', $this->livro->saldoDaConta($this->caixa));
    }

    public function test_espelho_em_mes_fechado_cai_no_mes_aberto_e_nao_quebra_o_evento(): void
    {
        $this->configurar('2026-09-01');
        app(FechamentoMensal::class)->fechar($this->sede->id, '2026-09-01', $this->tesoureiro);

        app(FinanceiroDoEvento::class)->sincronizarInscricao($this->inscricao($this->evento(), 30, '2026-09-10'));

        $this->assertSame('2026-11-15', Lancamento::query()->sole()->data_competencia->toDateString());
    }

    public function test_pastor_e_conselho_nao_veem_contribuicao_individual(): void
    {
        $membro = $this->membro();
        $tipo = ContribuicaoTipo::query()->firstOrFail();
        $contribuicao = Contribuicao::create([
            'congregacao_id' => $this->sede->id, 'membro_id' => $membro->id, 'tipo_id' => $tipo->id,
            'valor' => 500, 'data' => '2026-11-10', 'forma' => 'pix', 'origem' => 'manual',
        ]);

        foreach ([Permissoes::PAPEL_PASTOR, Permissoes::PAPEL_CONSELHO_FISCAL] as $papel) {
            $usuario = $this->usuarioComPapel($papel);

            $this->actingAs($usuario)->get(route('financeiro.contribuicoes.index'))->assertForbidden();
            $this->actingAs($usuario)->get(route('financeiro.contribuicoes.exportar'))->assertForbidden();
            $this->actingAs($usuario)->get(route('financeiro.contribuicoes.recibo', $contribuicao))->assertForbidden();
            $this->actingAs($usuario)->get(route('financeiro.contribuicoes.informe', $membro))->assertForbidden();
            $this->actingAs($usuario)->get(route('financeiro.index'))
                ->assertOk()
                ->assertDontSee('Ana Lima');
        }
    }

    public function test_grade_da_contagem_vem_somada_para_quem_nao_ve_pessoa(): void
    {
        $tipo = ContribuicaoTipo::query()->firstOrFail();
        $contagem = $this->contagem();
        $contagem->itens()->create(['tipo_id' => $tipo->id, 'forma' => 'pix', 'valor' => 500, 'membro_id' => $this->membro()->id]);
        $contagem->itens()->create(['tipo_id' => $tipo->id, 'forma' => 'pix', 'valor' => 20]);

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_PASTOR))->get(route('financeiro.contagens.show', $contagem))
            ->assertInertia(fn ($pagina) => $pagina
                ->has('itens', 1)
                ->where('itens.0.valor', 520)
                ->where('itens.0.membro_nome', null)
                ->where('membros', []));
    }

    public function test_livro_nao_leva_o_nome_de_quem_contribuiu(): void
    {
        $membro = $this->membro();

        $this->actingAs($this->tesoureiro)->post(route('financeiro.contribuicoes.store'), [
            'congregacao_id' => $this->sede->id, 'conta_id' => $this->caixa->id, 'membro_id' => $membro->id,
            'tipo_id' => ContribuicaoTipo::query()->firstOrFail()->id, 'valor' => 50, 'data_contribuicao' => '2026-11-10', 'forma' => 'pix',
        ])->assertRedirect();

        $this->assertStringNotContainsString('Ana', Lancamento::query()->sole()->descricao);
    }

    public function test_consulta_por_pessoa_e_excel_ficam_registrados(): void
    {
        $membro = $this->membro();

        $this->actingAs($this->tesoureiro)->get(route('financeiro.contribuicoes.index', ['membro_id' => $membro->id]))->assertOk();
        $this->actingAs($this->tesoureiro)->get(route('financeiro.contribuicoes.exportar'))->assertOk();

        $this->assertSame(2, Activity::query()->where('log_name', 'contribuicoes')->count());
    }

    public function test_recibo_informe_e_balancete_geram_pdf(): void
    {
        $membro = $this->membro();
        $contribuicao = Contribuicao::create([
            'congregacao_id' => $this->sede->id, 'membro_id' => $membro->id, 'tipo_id' => ContribuicaoTipo::query()->firstOrFail()->id,
            'valor' => 50, 'data' => '2025-11-10', 'forma' => 'pix', 'origem' => 'manual',
        ]);
        $this->lancar();

        $this->actingAs($this->tesoureiro)->get(route('financeiro.contribuicoes.recibo', $contribuicao))->assertOk();
        $this->actingAs($this->tesoureiro)->get(route('financeiro.contribuicoes.informe', $membro))->assertOk();
        $this->actingAs($this->tesoureiro)->get(route('financeiro.balancete', ['competencia' => '2026-11']))->assertOk();
    }

    public function test_isolamento_entre_congregacoes(): void
    {
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO, ['congregacao_id' => $this->filial->id]);
        $lancamento = $this->lancar();
        $contagem = $this->contagem();
        $membro = $this->membro();

        $this->actingAs($alheio)->post(route('financeiro.lancamentos.estornar', $lancamento))->assertForbidden();
        $this->actingAs($alheio)->get(route('financeiro.contagens.show', $contagem))->assertForbidden();
        $this->actingAs($alheio)->get(route('financeiro.contribuicoes.informe', $membro))->assertForbidden();
        $this->actingAs($alheio)->get(route('financeiro.contribuicoes.index', ['membro_id' => $membro->id]))->assertNotFound();
        $this->actingAs($alheio)->get(route('financeiro.lancamentos.index'))
            ->assertInertia(fn ($pagina) => $pagina->has('lancamentos.data', 0));
        $this->actingAs($alheio)->get(route('financeiro.index'))
            ->assertInertia(fn ($pagina) => $pagina->has('contas', 0)->has('fundos', 0));
        $this->actingAs($alheio)->post(route('financeiro.lancamentos.store'), [
            'congregacao_id' => $this->filial->id, 'conta_id' => $this->caixa->id, 'plano_conta_id' => $this->plano('2.04')->id,
            'tipo' => 'saida', 'valor' => 10, 'data_competencia' => '2026-11-10', 'descricao' => 'X', 'status' => 'realizado',
        ])->assertSessionHasErrors('conta_id');
    }

    public function test_anonimizar_tira_a_pessoa_e_deixa_o_valor(): void
    {
        $membro = $this->membro();
        $contribuicao = Contribuicao::create([
            'congregacao_id' => $this->sede->id, 'membro_id' => $membro->id, 'tipo_id' => ContribuicaoTipo::query()->firstOrFail()->id,
            'valor' => 50, 'data' => '2026-11-10', 'forma' => 'pix', 'origem' => 'manual',
        ]);

        VinculosDePessoa::anonimizar('membro_id', $membro->id);

        $this->assertNull($contribuicao->fresh()->membro_id);
        $this->assertSame('50.00', $contribuicao->fresh()->valor);
    }

    public function test_fechamento_tem_trava_por_mes(): void
    {
        Fechamento::create(['congregacao_id' => $this->sede->id, 'competencia' => '2026-08-01', 'fechado_em' => now()]);

        $this->assertTrue($this->livro->mesFechado($this->sede->id, '2026-08-31'));
        $this->assertFalse($this->livro->mesFechado($this->filial->id, '2026-08-31'));
    }
}
