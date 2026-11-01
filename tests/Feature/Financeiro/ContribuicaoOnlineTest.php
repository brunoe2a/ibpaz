<?php

namespace Tests\Feature\Financeiro;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Mail\ReciboDeContribuicaoEmail;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\Contribuicao;
use App\Models\ContribuicaoConfiguracao;
use App\Models\ContribuicaoPagamento;
use App\Models\ContribuicaoTipo;
use App\Models\EventoPagamento;
use App\Models\FinanceiroConfiguracao;
use App\Models\Fundo;
use App\Models\Lancamento;
use App\Models\Membro;
use App\Services\ConciliarOrdemDoMercadoPago;
use App\Services\DispararLembretes;
use App\Services\Financeiro\FechamentoMensal;
use App\Services\Financeiro\LivroCaixa;
use App\Support\Permissoes;
use Database\Seeders\FinanceiroSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ContribuicaoOnlineTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const CPF = '52998224725';

    private Congregacao $sede;

    private ContaFinanceira $conta;

    private ContribuicaoTipo $tipo;

    private ConciliarOrdemDoMercadoPago $conciliar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->semearPermissoes();
        $this->seed(FinanceiroSeeder::class);
        Mail::fake();
        config()->set('services.mercadopago.access_token', 'token-de-teste');
        config()->set('services.mercadopago.public_key', 'chave');

        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->conta = ContaFinanceira::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Mercado Pago', 'tipo' => 'digital', 'data_saldo_inicial' => '2026-01-01',
        ]);
        $this->tipo = ContribuicaoTipo::query()->where('nome', 'Missões')->firstOrFail();
        $this->conciliar = app(ConciliarOrdemDoMercadoPago::class);
    }

    private function pagamento(array $atributos = []): ContribuicaoPagamento
    {
        return ContribuicaoPagamento::create([
            'congregacao_id' => $this->sede->id, 'tipo_id' => $this->tipo->id, 'valor' => 50,
            'metodo' => 'pix', 'canal' => 'publico', 'gateway_id' => 'ORD1', ...$atributos,
        ]);
    }

    private function ordem(ContribuicaoPagamento $pagamento, array $extra = []): array
    {
        return [
            'id' => 'ORD1', 'status' => 'processed', 'status_detail' => 'accredited',
            'external_reference' => $pagamento->referenciaExterna(), 'total_paid_amount' => '50.00', ...$extra,
        ];
    }

    private function membro(): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Ana Lima', 'cpf' => self::CPF, 'data_nascimento' => '1990-05-10',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
    }

    private function iniciar(array $dados = []): TestResponse
    {
        return $this->withSession(['contribuir.iniciado_em' => now()->subMinute()->getTimestamp()])
            ->post(route('contribuicao.iniciar'), [
                'tipo_id' => $this->tipo->id, 'valor' => 50, 'metodo' => 'pix', ...$dados,
            ]);
    }

    public function test_aprovado_gera_contribuicao_e_lancamento_uma_vez_no_fundo_certo(): void
    {
        $pagamento = $this->pagamento(['email' => 'ana@exemplo.com']);
        $ordem = $this->ordem($pagamento);

        $this->conciliar->aplicar($ordem, 'ORD1');
        $this->conciliar->aplicar($ordem, 'ORD1');

        $lancamento = Lancamento::query()->sole();
        $this->assertSame($this->conta->id, $lancamento->conta_id);
        $this->assertSame(Fundo::query()->where('nome', 'Missões')->value('id'), $lancamento->fundo_id);
        $this->assertSame($this->tipo->plano_conta_id, $lancamento->plano_conta_id);
        $this->assertSame('online', Contribuicao::query()->sole()->origem);
        Mail::assertQueued(ReciboDeContribuicaoEmail::class, 1);
    }

    public function test_referencia_antiga_de_evento_continua_no_fluxo_de_evento(): void
    {
        $this->assertSame(77, EventoPagamento::idDaReferencia('evento-pagamento-77'));
        $this->assertNull(ContribuicaoPagamento::idDaReferencia('evento-pagamento-77'));
        $this->assertNull(EventoPagamento::idDaReferencia('contribuicao-pagamento-77'));

        $this->conciliar->aplicar(['id' => 'X', 'status' => 'processed', 'status_detail' => 'accredited', 'external_reference' => 'evento-pagamento-77'], 'X');

        $this->assertSame(0, Lancamento::count());
    }

    public function test_ordem_de_outro_gateway_id_e_ignorada(): void
    {
        $pagamento = $this->pagamento(['gateway_id' => 'OUTRA']);

        $this->conciliar->aplicar($this->ordem($pagamento), 'ORD1');

        $this->assertSame(ContribuicaoPagamento::AGUARDANDO, $pagamento->fresh()->status);
    }

    public function test_estorno_desfaz_lancamento_e_contribuicao(): void
    {
        $pagamento = $this->pagamento();
        $this->conciliar->aplicar($this->ordem($pagamento), 'ORD1');

        $this->conciliar->aplicar($this->ordem($pagamento, ['status' => 'refunded', 'status_detail' => 'refunded']), 'ORD1');
        $this->conciliar->aplicar($this->ordem($pagamento, ['status' => 'refunded', 'status_detail' => 'refunded']), 'ORD1');

        $this->assertSame('0.00', app(LivroCaixa::class)->saldoDaConta($this->conta));
        $this->assertNotNull(Contribuicao::query()->sole()->estornada_em);
        $this->assertSame(ContribuicaoPagamento::ESTORNADO, $pagamento->fresh()->status);
    }

    public function test_estorno_de_mes_fechado_cai_no_mes_aberto(): void
    {
        $this->travelTo('2026-10-20 12:00:00');
        FinanceiroConfiguracao::create(['data_inicio' => '2026-10-01']);
        $pagamento = $this->pagamento();
        $this->conciliar->aplicar($this->ordem($pagamento), 'ORD1');

        $this->travelTo('2026-11-15 12:00:00');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO);
        app(FechamentoMensal::class)->fechar($this->sede->id, '2026-10-01', $usuario);

        $this->conciliar->aplicar($this->ordem($pagamento, ['status' => 'refunded', 'status_detail' => 'refunded']), 'ORD1');

        $contrario = Lancamento::query()->whereNotNull('estorno_de_id')->sole();
        $this->assertSame('2026-11-15', $contrario->data_competencia->toDateString());
    }

    public function test_valor_divergente_fica_para_conferir_e_avisa(): void
    {
        $tesoureiro = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO);
        $pagamento = $this->pagamento();

        $this->conciliar->aplicar($this->ordem($pagamento, ['total_paid_amount' => '40.00']), 'ORD1');

        $this->assertTrue($pagamento->fresh()->conferir);
        $this->assertSame(0, Lancamento::count());
        $this->assertSame(1, $tesoureiro->notifications()->count());
    }

    public function test_chargeback_e_estorno_parcial_ficam_para_conferir(): void
    {
        $um = $this->pagamento();
        $this->conciliar->aplicar($this->ordem($um), 'ORD1');
        $this->conciliar->aplicar($this->ordem($um, ['status' => 'charged_back', 'status_detail' => 'charged_back']), 'ORD1');
        $this->assertTrue($um->fresh()->conferir);

        $dois = $this->pagamento(['gateway_id' => 'ORD2']);
        $this->conciliar->aplicar([...$this->ordem($dois), 'id' => 'ORD2'], 'ORD2');
        $this->conciliar->aplicar([...$this->ordem($dois), 'id' => 'ORD2', 'status_detail' => 'partially_refunded'], 'ORD2');
        $this->assertTrue($dois->fresh()->conferir);
    }

    public function test_sem_conta_do_gateway_nao_perde_o_rastro(): void
    {
        $this->conta->update(['ativa' => false]);
        $pagamento = $this->pagamento();

        $this->conciliar->aplicar($this->ordem($pagamento), 'ORD1');

        $this->assertSame(ContribuicaoPagamento::APROVADO, $pagamento->fresh()->status);
        $this->assertTrue($pagamento->fresh()->conferir);
        $this->assertSame(0, Contribuicao::count());

        $this->conta->update(['ativa' => true]);
        $tesoureiro = $this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO);
        $this->actingAs($tesoureiro)->post(route('financeiro.contribuicoes-online.resolver', $pagamento), ['acao' => 'lancar'])->assertRedirect();

        $this->assertSame(1, Lancamento::count());
        $this->assertFalse($pagamento->fresh()->conferir);
    }

    public function test_link_publico_anonimo_nao_grava_pessoa(): void
    {
        $this->iniciar()->assertRedirect();

        $pagamento = ContribuicaoPagamento::query()->sole();
        $this->assertNull($pagamento->membro_id);
        $this->assertNull($pagamento->consentimento_em);
        $this->assertSame($this->sede->id, $pagamento->congregacao_id);
    }

    public function test_identificacao_nao_revela_cadastro_e_cpf_nao_fica(): void
    {
        $this->membro();
        Log::spy();
        $base = ['nome' => 'Quem', 'consentimento' => true];

        $certo = $this->iniciar([...$base, 'cpf' => self::CPF, 'data_nascimento' => '1990-05-10']);
        $errado = $this->iniciar([...$base, 'cpf' => self::CPF, 'data_nascimento' => '1991-01-01']);

        $this->assertSame($certo->status(), $errado->status());
        $this->assertNotSame($certo->headers->get('Location'), '');
        $this->assertStringContainsString('/contribuicao/', (string) $errado->headers->get('Location'));

        $linhas = ContribuicaoPagamento::query()->orderBy('id')->get();
        $this->assertNotNull($linhas[0]->membro_id);
        $this->assertNull($linhas[1]->membro_id);
        $this->assertStringNotContainsString(self::CPF, json_encode(DB::table('contribuicao_pagamentos')->get()));
        Log::shouldNotHaveReceived('info');
    }

    public function test_consentimento_e_exigido_para_quem_informa_dado(): void
    {
        $this->iniciar(['email' => 'a@b.com'])->assertSessionHasErrors('consentimento');
    }

    public function test_valor_fora_do_limite_e_tipo_nao_oferecido_sao_recusados(): void
    {
        $this->iniciar(['valor' => 2])->assertSessionHasErrors('valor');

        ContribuicaoConfiguracao::create(['tipos_online' => [ContribuicaoTipo::query()->where('nome', 'Oferta')->value('id')]]);
        $this->iniciar()->assertSessionHasErrors('tipo_id');
    }

    public function test_honeypot_e_pressa_nao_criam_pagamento(): void
    {
        $this->iniciar(['site' => 'http://robo'])->assertRedirect(route('contribuicao.formulario'));

        $this->withSession(['contribuir.iniciado_em' => now()->getTimestamp()])
            ->post(route('contribuicao.iniciar'), ['tipo_id' => $this->tipo->id, 'valor' => 50, 'metodo' => 'pix'])
            ->assertRedirect(route('contribuicao.formulario'));

        $this->assertSame(0, ContribuicaoPagamento::count());
    }

    public function test_interruptor_desliga_cartao_publico_e_mantem_pix(): void
    {
        ContribuicaoConfiguracao::create(['cartao_publico' => false]);

        $this->iniciar(['metodo' => 'cartao'])->assertSessionHasErrors('metodo');
        $this->iniciar(['metodo' => 'pix'])->assertSessionHasNoErrors();

        $aberto = $this->pagamento(['metodo' => 'cartao', 'gateway_id' => null]);
        $this->post(route('contribuicao.pagar', $aberto->token), [])->assertSessionHasErrors('pagamento');
    }

    public function test_limitador_de_cartao_barra_a_quarta_tentativa_e_nao_o_pix(): void
    {
        RateLimiter::clear('contribuicao-pagamento');
        $cartao = $this->pagamento(['metodo' => 'cartao', 'gateway_id' => null]);

        foreach (range(1, 3) as $vez) {
            $this->post(route('contribuicao.pagar', $cartao->token), [])->assertStatus(302);
        }

        $this->post(route('contribuicao.pagar', $cartao->token), [])->assertTooManyRequests();
    }

    public function test_pix_cria_ordem_sem_cpf_com_a_referencia_propria(): void
    {
        Http::fake(['*/v1/orders' => Http::response([
            'id' => 'ORD9', 'status' => 'action_required', 'external_reference' => 'x',
            'transactions' => ['payments' => [['payment_method' => ['qr_code' => 'COPIA', 'qr_code_base64' => 'QR']]]],
        ])]);
        $pagamento = $this->pagamento(['gateway_id' => null]);

        $this->post(route('contribuicao.pagar', $pagamento->token), [])->assertSessionHasNoErrors();
        $this->post(route('contribuicao.pagar', $pagamento->token), [])->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['external_reference'] === $pagamento->referenciaExterna()
            && ! isset($r['payer']['identification'])
            && $r->hasHeader('X-Idempotency-Key', $pagamento->chaveDeIdempotencia()));
        $this->assertSame('COPIA', $pagamento->fresh()->pix_copia_e_cola);
    }

    public function test_cartao_recusado_fecha_o_token_e_conta_recusa(): void
    {
        Http::fake(['*/v1/orders' => Http::response(['id' => 'ORD9', 'status' => 'failed', 'external_reference' => 'x'], 402)]);
        ContribuicaoConfiguracao::create(['recusas_por_hora' => 0]);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $pagamento = $this->pagamento(['metodo' => 'cartao', 'gateway_id' => null]);
        Http::fake(['*/v1/orders' => Http::response([
            'id' => 'ORD9', 'status' => 'failed', 'external_reference' => $pagamento->referenciaExterna(),
        ], 402)]);

        $this->post(route('contribuicao.pagar', $pagamento->token), [
            'cpf' => self::CPF, 'token' => 'tok', 'payment_method_id' => 'visa', 'payment_type' => 'credit_card', 'email' => 'a@b.com',
        ])->assertSessionHasErrors('pagamento');

        $this->assertSame(ContribuicaoPagamento::RECUSADO, $pagamento->fresh()->status);
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertStringNotContainsString(self::CPF, json_encode(DB::table('contribuicao_pagamentos')->get()));
    }

    public function test_expiracao_consulta_antes_e_gateway_fora_nao_cancela(): void
    {
        $velho = $this->pagamento();
        $this->travel(25)->hours();
        Http::fake(['*/v1/orders/ORD1' => Http::sequence()->push([], 500)->push($this->ordem($velho))]);

        $this->artisan('ibpaz:expirar-inscricoes')->assertSuccessful();
        $this->assertSame(ContribuicaoPagamento::AGUARDANDO, $velho->fresh()->status);

        $this->artisan('ibpaz:expirar-inscricoes')->assertSuccessful();
        $this->assertSame(ContribuicaoPagamento::APROVADO, $velho->fresh()->status);
    }

    public function test_portal_mostra_so_a_propria_pessoa_e_recibo_alheio_da_404(): void
    {
        $membro = $this->membro();
        $outro = Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Rui', 'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        $base = ['congregacao_id' => $this->sede->id, 'tipo_id' => $this->tipo->id, 'valor' => 10, 'data' => '2026-11-10', 'forma' => 'pix', 'origem' => 'online'];
        $minha = Contribuicao::create([...$base, 'membro_id' => $membro->id]);
        $alheia = Contribuicao::create([...$base, 'membro_id' => $outro->id, 'valor' => 999]);

        $this->actingAs($usuario)->get(route('portal.index'))
            ->assertInertia(fn ($pagina) => $pagina->has('contribuir.historico', 1)->where('contribuir.historico.0.id', $minha->id));
        $this->actingAs($usuario)->get(route('portal.contribuicoes.recibo', $minha))->assertOk();
        $this->actingAs($usuario)->get(route('portal.contribuicoes.recibo', $alheia))->assertNotFound();
        $this->actingAs($usuario)->get(route('portal.contribuicoes.informe', 2026))->assertOk();
    }

    public function test_portal_inicia_pagamento_da_ficha_logada(): void
    {
        $membro = $this->membro();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);

        $this->actingAs($usuario)->post(route('portal.contribuir'), [
            'tipo_id' => $this->tipo->id, 'valor' => 50, 'metodo' => 'pix', 'membro_id' => 999,
        ]);

        $this->assertSame($membro->id, ContribuicaoPagamento::query()->sole()->membro_id);
        $this->assertSame('portal', ContribuicaoPagamento::query()->sole()->canal);
    }

    public function test_lembrete_mensal_so_para_quem_pediu_e_sem_valor(): void
    {
        $membro = $this->membro();
        $membro->forceFill(['lembrete_contribuicao' => true])->save();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);

        $this->travelTo('2026-12-05 12:00:00');
        $motor = app(DispararLembretes::class);
        $motor->executar();
        $motor->executar();

        $avisos = $usuario->notifications()->get();
        $this->assertCount(1, $avisos);
        $this->assertStringNotContainsString('R$', (string) $avisos->first()?->data['texto']);
    }

    public function test_csp_libera_o_mercado_pago_so_na_contribuicao(): void
    {
        $this->get(route('contribuicao.formulario'))->assertOk()
            ->assertHeader('X-Robots-Tag')
            ->assertSee('Contribua com a IBPaz', false);
        $this->assertStringContainsString('sdk.mercadopago.com', (string) $this->get(route('contribuicao.formulario'))->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('sdk.mercadopago.com', (string) $this->get(route('login'))->headers->get('Content-Security-Policy'));
    }

    public function test_recibo_publico_so_com_contribuicao_valida(): void
    {
        $pagamento = $this->pagamento();
        $this->get(route('contribuicao.recibo', $pagamento->token))->assertNotFound();

        $this->conciliar->aplicar($this->ordem($pagamento), 'ORD1');
        $this->get(route('contribuicao.recibo', $pagamento->token))->assertOk();
    }

    public function test_tela_interna_pede_a_permissao(): void
    {
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_PASTOR))->get(route('financeiro.contribuicoes-online.index'))->assertForbidden();
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_TESOUREIRO))->get(route('financeiro.contribuicoes-online.index'))->assertOk();
    }
}
