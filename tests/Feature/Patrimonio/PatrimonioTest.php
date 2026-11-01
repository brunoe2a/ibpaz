<?php

namespace Tests\Feature\Patrimonio;

use App\Enums\FormaEntrada;
use App\Enums\PrioridadeChamado;
use App\Enums\StatusChamado;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Models\Bem;
use App\Models\BemMovimento;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\Departamento;
use App\Models\DepartamentoLider;
use App\Models\Inventario;
use App\Models\Lancamento;
use App\Models\Membro;
use App\Models\PatrimonioCategoria;
use App\Models\PlanoConta;
use App\Models\Setor;
use App\Models\User;
use App\Services\Financeiro\LivroCaixa;
use App\Services\Patrimonio\CadastroDeBens;
use App\Services\Patrimonio\InventarioDeBens;
use App\Services\Patrimonio\MovimentarBem;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PatrimonioTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private Setor $templo;

    private Setor $cozinha;

    private PatrimonioCategoria $categoria;

    private User $pastor;

    private CadastroDeBens $cadastro;

    private MovimentarBem $movimentos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $this->templo = Setor::create(['congregacao_id' => $this->sede->id, 'nome' => 'Templo', 'ativo' => true]);
        $this->cozinha = Setor::create(['congregacao_id' => $this->sede->id, 'nome' => 'Cozinha', 'ativo' => true]);
        $this->categoria = PatrimonioCategoria::create(['nome' => 'Som', 'tipo' => 'equipamento', 'vida_util_meses' => 100]);
        $this->pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->cadastro = app(CadastroDeBens::class);
        $this->movimentos = app(MovimentarBem::class);
    }

    private function bem(array $extra = []): Bem
    {
        return $this->cadastro->cadastrar([
            'congregacao_id' => $this->sede->id, 'categoria_id' => $this->categoria->id, 'nome' => 'Mesa de som',
            'setor_id' => $this->templo->id, 'valor_aquisicao' => '500.00', 'data_aquisicao' => '2026-01-15', ...$extra,
        ]);
    }

    private function compra(string $valor = '100.00', bool $imobilizado = true): Lancamento
    {
        $conta = ContaFinanceira::create(['congregacao_id' => $this->sede->id, 'nome' => 'Caixa', 'tipo' => 'caixa', 'saldo_inicial' => 0, 'data_saldo_inicial' => '2026-01-01', 'ativa' => true]);
        $plano = PlanoConta::create(['codigo' => '2.10.'.random_int(1, 999), 'nome' => 'Imobilizado', 'tipo' => 'despesa', 'imobilizado' => $imobilizado, 'aceita_lancamento' => true]);

        return Lancamento::create([
            'congregacao_id' => $this->sede->id, 'conta_id' => $conta->id, 'plano_conta_id' => $plano->id, 'tipo' => 'saida',
            'valor' => $valor, 'data_competencia' => '2026-11-10', 'data_pagamento' => '2026-11-10', 'status' => Lancamento::REALIZADO, 'descricao' => 'Compra',
        ]);
    }

    public function test_plaqueta_nao_repete_nem_volta_depois_de_excluir(): void
    {
        $primeiro = $this->bem();
        $segundo = $this->bem();
        $segundo->delete();
        $terceiro = $this->bem();

        $this->assertSame(['IBP-000001', 'IBP-000003'], [$primeiro->plaqueta, $terceiro->plaqueta]);
    }

    public function test_qr_leva_a_ficha_e_exige_login(): void
    {
        $bem = $this->bem();

        $this->get(route('patrimonio.plaqueta', $bem->plaqueta))->assertRedirect(route('login'));
        $this->actingAs($this->pastor)->get(route('patrimonio.plaqueta', $bem->plaqueta))->assertRedirect(route('patrimonio.show', $bem));
    }

    public function test_compra_imobilizada_aguarda_tombamento_e_outra_nao(): void
    {
        $compra = $this->compra();
        $this->compra('50.00', false);

        $this->assertSame([$compra->id], $this->cadastro->aguardando($this->pastor)->pluck('id')->all());
    }

    public function test_tombamento_acontece_uma_vez_so(): void
    {
        $compra = $this->compra();
        $dados = ['nome' => 'Cadeira', 'categoria_id' => $this->categoria->id, 'setor_id' => $this->templo->id, 'unidades' => 1];

        $this->actingAs($this->pastor)->post(route('patrimonio.tombamento.store', $compra), $dados)->assertSessionHasNoErrors();
        $this->actingAs($this->pastor)->post(route('patrimonio.tombamento.store', $compra), $dados)->assertSessionHasErrors('lancamento');

        $this->assertSame(1, Bem::count());
        $this->assertSame(0, $this->cadastro->aguardando($this->pastor)->count());
    }

    public function test_rateio_fecha_com_os_centavos(): void
    {
        $compra = $this->compra('100.00');

        $bens = $this->cadastro->tombar($compra, ['nome' => 'Cadeira', 'categoria_id' => $this->categoria->id, 'setor_id' => $this->templo->id], 3, $this->pastor);

        $this->assertSame(['33.33', '33.33', '33.34'], array_map(fn (Bem $b) => $b->valor_aquisicao, $bens));
        $this->assertSame('2026-11-10', $bens[0]->data_aquisicao->toDateString());
    }

    public function test_estorno_avisa_e_nao_apaga_o_bem(): void
    {
        $compra = $this->compra();
        $this->cadastro->tombar($compra, ['nome' => 'Cadeira', 'categoria_id' => $this->categoria->id, 'setor_id' => $this->templo->id], 1, $this->pastor);

        app(LivroCaixa::class)->estornar($compra, $this->pastor);

        $this->assertSame(1, Bem::count());
        $this->assertSame('Compra estornada', $this->pastor->notifications()->sole()->data['titulo']);
    }

    public function test_doacao_entra_sem_financeiro_e_exige_doador(): void
    {
        $dados = ['congregacao_id' => $this->sede->id, 'categoria_id' => $this->categoria->id, 'nome' => 'Piano', 'forma_aquisicao' => 'doacao'];

        $this->actingAs($this->pastor)->post(route('patrimonio.store'), $dados)->assertSessionHasErrors('doador');
        $this->actingAs($this->pastor)->post(route('patrimonio.store'), [...$dados, 'doador' => 'Família Lima'])->assertRedirect();

        $this->assertNull(Bem::query()->sole()->lancamento_id);
    }

    public function test_baixa_dentro_da_alcada_acontece_e_grava_historico(): void
    {
        $bem = $this->bem();

        $this->assertTrue($this->movimentos->baixar($bem, ['motivo' => 'quebra'], $this->pastor));

        $this->assertSame('baixado', $bem->fresh()->status);
        $this->assertSame('baixa', BemMovimento::query()->sole()->tipo);
        $this->assertSame(0, Bem::query()->emUso()->count());
    }

    public function test_baixa_acima_da_alcada_pede_outra_pessoa(): void
    {
        $bem = $this->bem(['valor_aquisicao' => '5000.00']);

        $this->assertFalse($this->movimentos->baixar($bem, ['motivo' => 'furto'], $this->pastor));
        $this->assertSame('ativo', $bem->fresh()->status);

        try {
            $this->movimentos->baixar($bem->fresh(), ['motivo' => 'furto'], $this->pastor);
            $this->fail('A mesma pessoa aprovou a propria baixa.');
        } catch (ValidationException) {
            $this->assertSame('ativo', $bem->fresh()->status);
        }

        $this->assertTrue($this->movimentos->baixar($bem->fresh(), ['motivo' => 'furto'], $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR)));
        $this->assertSame('baixado', $bem->fresh()->status);
    }

    public function test_venda_gera_uma_entrada_so(): void
    {
        $conta = ContaFinanceira::create(['congregacao_id' => $this->sede->id, 'nome' => 'Caixa', 'tipo' => 'caixa', 'saldo_inicial' => 0, 'data_saldo_inicial' => '2026-01-01', 'ativa' => true]);
        PlanoConta::create(['codigo' => '1.09', 'nome' => 'Outras receitas', 'tipo' => 'receita', 'aceita_lancamento' => true]);
        $bem = $this->bem();
        $this->movimentos->baixar($bem, ['motivo' => 'venda', 'valor' => '200.00'], $this->pastor);

        $lancamento = $this->movimentos->lancarVenda($bem->fresh(), $conta->id, $this->pastor);

        $this->assertSame('entrada', $lancamento->tipo);
        $this->assertSame($bem->id, $lancamento->origem_id);

        $this->expectException(ValidationException::class);
        $this->movimentos->lancarVenda($bem->fresh(), $conta->id, $this->pastor);
    }

    public function test_transferencia_entre_congregacoes_exige_as_duas(): void
    {
        $bem = $this->bem();
        $secretariaSede = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR, ['congregacao_id' => $this->sede->id]);
        $editor = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $editor->givePermissionTo('patrimonio.editar');
        $setorFilial = Setor::create(['congregacao_id' => $this->filial->id, 'nome' => 'Salão', 'ativo' => true]);
        $dados = ['congregacao_id' => $this->filial->id, 'setor_id' => $setorFilial->id];

        $this->actingAs($editor)->post(route('patrimonio.transferir', $bem), $dados)->assertSessionHasErrors('congregacao_id');
        $this->assertSame($this->sede->id, $bem->fresh()->congregacao_id);

        $this->actingAs($secretariaSede)->post(route('patrimonio.transferir', $bem), $dados)->assertSessionHasNoErrors();
        $this->assertSame($this->filial->id, $bem->fresh()->congregacao_id);
        $this->assertSame($this->sede->id, BemMovimento::query()->sole()->origem_congregacao_id);
    }

    public function test_emprestimo_exige_pessoa_e_data_e_atrasado_vira_pendencia(): void
    {
        $bem = $this->bem();

        $this->actingAs($this->pastor)->post(route('patrimonio.emprestar', $bem), [])->assertSessionHasErrors(['pessoa', 'previsao_devolucao']);
        $this->actingAs($this->pastor)->post(route('patrimonio.emprestar', $bem), ['pessoa' => 'João', 'previsao_devolucao' => '2026-11-20'])->assertSessionHasNoErrors();
        $this->assertSame('emprestado', $bem->fresh()->status);

        $this->travelTo('2026-11-25 12:00:00');
        $this->actingAs($this->pastor)->get(route('patrimonio.index'))->assertInertia(fn ($p) => $p->has('pendencias', 1));

        $this->actingAs($this->pastor)->post(route('patrimonio.devolver', $bem))->assertRedirect();
        $this->assertSame('ativo', $bem->fresh()->status);
    }

    public function test_inventario_fotografa_e_nao_muda_cadastro(): void
    {
        $certo = $this->bem();
        $errado = $this->bem();
        $sumido = $this->bem();
        $servico = app(InventarioDeBens::class);
        $inventario = $servico->abrir(['congregacao_id' => $this->sede->id, 'nome' => 'Anual'], $this->pastor);
        $this->bem();

        $this->assertSame(3, $inventario->itens()->count());

        $servico->conferir($inventario, route('patrimonio.plaqueta', $certo->plaqueta), $this->templo->id, 'bom', $this->pastor);
        $item = $servico->conferir($inventario, $errado->plaqueta, $this->cozinha->id, 'ruim', $this->pastor);

        $this->assertSame('outro_setor', $item->situacao);
        $this->assertSame($this->templo->id, $errado->fresh()->setor_id);

        $servico->concluir($inventario);

        $this->assertSame('nao_encontrado', $inventario->itens()->where('bem_id', $sumido->id)->value('situacao'));
        $this->assertSame('ativo', $sumido->fresh()->status);

        $servico->corrigirSetores($inventario->fresh(), [$item->id], $this->pastor);
        $this->assertSame($this->cozinha->id, $errado->fresh()->setor_id);
    }

    public function test_conferencia_por_qr_devolve_o_que_falta(): void
    {
        $bem = $this->bem();
        $inventario = app(InventarioDeBens::class)->abrir(['congregacao_id' => $this->sede->id, 'nome' => 'Anual'], $this->pastor);

        $this->actingAs($this->pastor)->postJson(route('patrimonio.inventarios.conferir', $inventario), [
            'codigo' => route('patrimonio.plaqueta', $bem->plaqueta), 'setor_id' => $this->templo->id, 'estado' => 'bom',
        ])->assertOk()->assertJson(['faltam' => 0, 'outro_setor' => false]);
    }

    public function test_setor_com_bem_nao_sai(): void
    {
        $this->bem(['setor_id' => $this->cozinha->id]);

        $this->actingAs($this->pastor)->delete(route('manutencao.setores.destroy', $this->cozinha))->assertRedirect();
        $this->assertNotNull($this->cozinha->fresh());
        $this->assertTrue($this->cozinha->fresh()->ativo);
    }

    public function test_chamado_ligado_ao_bem_so_para_o_uso_com_a_marca(): void
    {
        $bem = $this->bem();
        $dados = [
            'congregacao_id' => $this->sede->id, 'setor_id' => $this->templo->id, 'bem_id' => $bem->id, 'titulo' => 'Barulho',
            'prioridade' => PrioridadeChamado::Media->value, 'data_abertura' => '2026-11-15',
        ];

        $this->actingAs($this->pastor)->post(route('manutencao.store'), $dados)->assertSessionHasNoErrors();
        $this->assertSame('ativo', $bem->fresh()->status);

        $this->actingAs($this->pastor)->post(route('manutencao.store'), [...$dados, 'bem_em_manutencao' => true])->assertSessionHasNoErrors();
        $this->assertSame('em_manutencao', $bem->fresh()->status);

        ChamadoManutencao::query()->update(['custo' => '40.50', 'status' => StatusChamado::Concluido]);
        $this->actingAs($this->pastor)->get(route('patrimonio.show', $bem))
            ->assertInertia(fn ($p) => $p->where('bem.custo_manutencao', '81.00')->has('chamados', 2));
    }

    public function test_chamado_nao_aceita_bem_de_outro_setor(): void
    {
        $bem = $this->bem(['setor_id' => $this->cozinha->id]);

        $this->actingAs($this->pastor)->post(route('manutencao.store'), [
            'congregacao_id' => $this->sede->id, 'setor_id' => $this->templo->id, 'bem_id' => $bem->id, 'titulo' => 'X',
            'prioridade' => PrioridadeChamado::Media->value, 'data_abertura' => '2026-11-15',
        ])->assertSessionHasErrors('bem_id');
    }

    public function test_valor_some_para_quem_so_le(): void
    {
        $bem = $this->bem();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)->get(route('patrimonio.show', $bem))->assertInertia(fn ($p) => $p->where('bem.valor_aquisicao', null));
        $this->actingAs($secretaria)->get(route('patrimonio.index'))->assertInertia(fn ($p) => $p->where('indicadores.valor_total', null)->where('bens.data.0.valor', null));
        $this->actingAs($secretaria)->get(route('patrimonio.relatorios', 'valor'))->assertForbidden();
        $this->actingAs($secretaria)->post(route('patrimonio.emprestar', $bem), [])->assertForbidden();
    }

    public function test_lider_ve_so_o_proprio_departamento(): void
    {
        $membro = Membro::create(['congregacao_id' => $this->sede->id, 'nome' => 'Ana', 'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial]);
        $departamento = Departamento::factory()->create(['congregacao_id' => $this->sede->id]);
        DepartamentoLider::create(['departamento_id' => $departamento->id, 'membro_id' => $membro->id]);
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['membro_id' => $membro->id, 'congregacao_id' => $this->sede->id]);
        $meu = $this->bem(['departamento_id' => $departamento->id]);
        $outro = $this->bem();

        $this->actingAs($lider)->get(route('patrimonio.show', $meu))->assertOk();
        $this->actingAs($lider)->get(route('patrimonio.show', $outro))->assertNotFound();
    }

    public function test_isolamento_por_congregacao(): void
    {
        $bem = $this->bem();
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);

        $this->actingAs($alheio)->get(route('patrimonio.show', $bem))->assertNotFound();
        $this->actingAs($alheio)->get(route('patrimonio.index'))->assertInertia(fn ($p) => $p->has('bens.data', 0));
    }

    public function test_depreciacao_linear_sem_passar_de_zero(): void
    {
        $bem = $this->bem(['valor_aquisicao' => '1000.00', 'data_aquisicao' => '2026-01-15']);

        $this->assertSame('900.00', $bem->load('categoria')->valorDepreciado(now('America/Cuiaba')->setDate(2026, 11, 15)));
        $this->assertSame('0.00', $bem->valorDepreciado(now()->addYears(20)));
    }

    public function test_anonimizacao_tira_o_responsavel(): void
    {
        $membro = Membro::create(['congregacao_id' => $this->sede->id, 'nome' => 'Ana', 'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial]);
        $bem = $this->bem(['responsavel_membro_id' => $membro->id]);
        $this->movimentos->emprestar($bem, ['membro_id' => $membro->id, 'previsao_devolucao' => '2026-12-01'], $this->pastor);

        VinculosDePessoa::anonimizar('membro_id', $membro->id);

        $this->assertNull($bem->fresh()->responsavel_membro_id);
        $this->assertNull(BemMovimento::query()->sole()->destino_membro_id);
    }

    public function test_etiquetas_saem_em_pdf(): void
    {
        $this->bem();

        $resposta = $this->actingAs($this->pastor)->get(route('patrimonio.etiquetas', ['setor_id' => $this->templo->id]));

        $resposta->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $resposta->getContent());
    }

    public function test_congregacao_com_bem_tem_vinculo(): void
    {
        $this->bem();

        $this->assertTrue($this->sede->temVinculos());
        $this->assertSame(0, Inventario::count());
    }

    public function test_edicao_do_bem_grava_os_dados_e_nao_move_de_setor(): void
    {
        $bem = $this->bem();

        $this->actingAs($this->pastor)->put(route('patrimonio.update', $bem), [
            'categoria_id' => $this->categoria->id, 'nome' => 'Mesa digital', 'marca' => 'Yamaha', 'forma_aquisicao' => 'compra',
            'valor_aquisicao' => '750.00', 'setor_id' => $this->cozinha->id, 'congregacao_id' => $this->filial->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bem->refresh();
        $this->assertSame('Mesa digital', $bem->nome);
        $this->assertSame('Yamaha', $bem->marca);
        $this->assertSame('750.00', $bem->valor_aquisicao);
        // Setor e congregação só mudam por transferência, com histórico.
        $this->assertSame($this->templo->id, $bem->setor_id);
        $this->assertSame($this->sede->id, $bem->congregacao_id);
    }

    public function test_ficha_do_bem_entrega_os_ids_para_o_formulario_de_edicao(): void
    {
        $bem = $this->bem();

        $this->actingAs($this->pastor)->get(route('patrimonio.show', $bem))->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('bem.categoria_id', $this->categoria->id)
                ->where('bem.forma_aquisicao', 'compra')
                ->has('opcoes.categorias')->has('opcoes.fornecedores')->has('opcoes.departamentos'));
    }

    public function test_edicao_de_categoria_altera_e_inativa(): void
    {
        $this->actingAs($this->pastor)->put(route('patrimonio.categorias.update', $this->categoria), [
            'nome' => 'Áudio', 'tipo' => 'equipamento', 'vida_util_meses' => 60, 'ativa' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->categoria->refresh();
        $this->assertSame('Áudio', $this->categoria->nome);
        $this->assertSame(60, $this->categoria->vida_util_meses);
        $this->assertFalse($this->categoria->ativa);
    }
}
