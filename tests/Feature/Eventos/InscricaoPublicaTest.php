<?php

namespace Tests\Feature\Eventos;

use App\Enums\PublicoDoEvento;
use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Enums\StatusMembro;
use App\Enums\StatusPagamento;
use App\Mail\InscricaoNoEvento;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\EventoPagamento;
use App\Models\Membro;
use App\Models\User;
use App\Support\IdentidadeDoInscrito;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class InscricaoPublicaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const CPF = '00474330192';

    private const NASCIMENTO = '1991-01-01';

    private const SEGREDO = 'segredo-do-webhook';

    private const ORDEM = 'ORD01KS5AJ6HTK2HRQ3XJ3C2JCKP9';

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
        config([
            'services.mercadopago.access_token' => 'TEST-token',
            'services.mercadopago.webhook_secret' => self::SEGREDO,
            'services.mercadopago.prazo_pagamento_dias' => 2,
        ]);

        $this->sede = Congregacao::factory()->sede()->create();
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function evento(array $atributos = []): Evento
    {
        return Evento::factory()->create([
            'congregacao_id' => $this->sede->id,
            'status' => StatusEvento::InscricoesAbertas,
            'data_inicio' => now()->addDays(10),
            'data_fim' => now()->addDays(12),
            'inscricao_publica' => true,
            'publico_inscricao' => PublicoDoEvento::Todos,
            ...$atributos,
        ]);
    }

    private function membro(): Membro
    {
        return Membro::factory()->create([
            'congregacao_id' => $this->sede->id,
            'nome' => 'Maria Aparecida Silva',
            'cpf' => self::CPF,
            'data_nascimento' => self::NASCIMENTO,
            'status' => StatusMembro::Ativo,
        ]);
    }

    private function identificado(Evento $evento, ?int $membroId = null): void
    {
        $identidade = IdentidadeDoInscrito::nova(self::CPF, self::NASCIMENTO, $membroId);

        $this->withSession([IdentidadeDoInscrito::chave($evento) => [
            'documento_hash' => $identidade->documentoHash,
            'membro_id' => $membroId,
            'expira_em' => $identidade->expiraEm,
        ]]);
    }

    private function fakeCriarOrdem(): void
    {
        Http::fake(['api.mercadopago.com/v1/orders' => Http::response([
            'id' => self::ORDEM,
            'status' => 'created',
            'checkout_url' => 'https://www.mercadopago.com.br/checkout/v1/redirect?order_id='.self::ORDEM,
        ], 201)]);
    }

    /**
     * @param  array<string, mixed>  $ordem
     */
    private function fakeConsultarOrdem(array $ordem): void
    {
        Http::fake(['api.mercadopago.com/v1/orders/*' => Http::response($ordem)]);
    }

    private function inscricaoPendente(Evento $evento): EventoPagamento
    {
        $inscricao = $evento->inscricoes()->create([
            'nome_visitante' => 'João Visitante',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Pendente,
            'token' => str_repeat('a', 48),
            'email' => 'joao@exemplo.com',
            'pagamento_expira_em' => now()->addDay(),
        ]);

        return $inscricao->pagamentos()->create([
            'gateway_id' => self::ORDEM,
            'status' => StatusPagamento::Aguardando,
            'valor' => '50.00',
            'url_pagamento' => 'https://www.mercadopago.com.br/checkout',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ordemPaga(EventoPagamento $pagamento, string $pago = '50.00'): array
    {
        return [
            'id' => self::ORDEM,
            'status' => 'processed',
            'status_detail' => 'accredited',
            'external_reference' => $pagamento->referenciaExterna(),
            'total_paid_amount' => $pago,
            'transactions' => ['payments' => [['payment_method' => ['id' => 'pix', 'type' => 'bank_transfer']]]],
        ];
    }

    private function webhook(?string $segredo = self::SEGREDO): TestResponse
    {
        $ts = '1704908010';
        $requestId = 'requisicao-1';
        $manifesto = 'id:'.strtolower(self::ORDEM).';request-id:'.$requestId.';ts:'.$ts.';';

        return $this->withHeaders([
            'x-signature' => 'ts='.$ts.',v1='.hash_hmac('sha256', $manifesto, (string) $segredo),
            'x-request-id' => $requestId,
        ])->postJson('/webhooks/mercadopago?data.id='.self::ORDEM.'&type=order', [
            'type' => 'order',
            'action' => 'order.processed',
            'data' => ['id' => self::ORDEM],
        ]);
    }

    public function test_evento_sem_link_publico_responde_404(): void
    {
        $evento = $this->evento(['inscricao_publica' => false, 'slug' => 'fechado']);

        $this->get('/inscricoes/fechado')->assertNotFound();
    }

    public function test_paginas_publicas_nao_entram_no_indice_e_trazem_preview_sem_javascript(): void
    {
        $evento = $this->evento(['nome' => 'Retiro de jovens']);

        $this->get('/inscricoes/'.$evento->slug)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertSee('property="og:title" content="Retiro de jovens"', false);
    }

    public function test_evento_so_para_membros_aceita_o_membro_conferido_na_ficha(): void
    {
        $membro = $this->membro();
        $evento = $this->evento(['publico_inscricao' => PublicoDoEvento::Membros]);

        $this->post("/inscricoes/{$evento->slug}/identificar", [
            'cpf' => self::CPF,
            'data_nascimento' => self::NASCIMENTO,
        ])->assertRedirect("/inscricoes/{$evento->slug}/dados");

        $this->assertSame($membro->id, session(IdentidadeDoInscrito::chave($evento))['membro_id']);
    }

    public function test_sessao_guarda_hash_e_nunca_o_cpf(): void
    {
        $this->membro();
        $evento = $this->evento();

        $this->post("/inscricoes/{$evento->slug}/identificar", [
            'cpf' => self::CPF,
            'data_nascimento' => self::NASCIMENTO,
        ]);

        $this->assertStringNotContainsString(self::CPF, (string) json_encode(session()->all()));
    }

    public function test_cpf_inexistente_e_data_errada_tem_a_mesma_recusa_em_evento_de_membros(): void
    {
        $this->membro();
        $evento = $this->evento(['publico_inscricao' => PublicoDoEvento::Membros]);

        $recusa = ['cpf' => 'Este evento é só para membros, e não encontramos uma ficha com estes dados. Se você é membro, procure a secretaria.'];

        $this->from("/inscricoes/{$evento->slug}")->post("/inscricoes/{$evento->slug}/identificar", [
            'cpf' => self::CPF,
            'data_nascimento' => '1980-05-05',
        ])->assertRedirect("/inscricoes/{$evento->slug}")->assertSessionHasErrors($recusa);

        $this->from("/inscricoes/{$evento->slug}")->post("/inscricoes/{$evento->slug}/identificar", [
            'cpf' => '52998224725',
            'data_nascimento' => self::NASCIMENTO,
        ])->assertRedirect("/inscricoes/{$evento->slug}")->assertSessionHasErrors($recusa);
    }

    public function test_membro_transferido_nao_conta_como_membro(): void
    {
        $membro = $this->membro();
        $membro->update(['status' => StatusMembro::Transferido]);
        $evento = $this->evento(['publico_inscricao' => PublicoDoEvento::Membros]);

        $this->post("/inscricoes/{$evento->slug}/identificar", [
            'cpf' => self::CPF,
            'data_nascimento' => self::NASCIMENTO,
        ])->assertSessionHasErrors('cpf');
    }

    public function test_evento_gratuito_confirma_na_hora_sem_chamar_o_gateway(): void
    {
        $membro = $this->membro();
        $evento = $this->evento(['valor_inscricao' => 0]);
        $this->identificado($evento, $membro->id);

        $resposta = $this->post("/inscricoes/{$evento->slug}/dados", [
            'email' => 'maria@exemplo.com',
            'consentimento' => true,
        ]);

        $inscricao = EventoInscricao::query()->sole();

        $resposta->assertRedirect("/inscricao/{$inscricao->token}");
        $this->assertSame(StatusInscricao::Confirmada, $inscricao->status);
        $this->assertSame($membro->id, $inscricao->membro_id);
        $this->assertSame(0, EventoPagamento::query()->count());
        Mail::assertQueued(InscricaoNoEvento::class);
    }

    public function test_sem_consentimento_nao_inscreve(): void
    {
        $evento = $this->evento(['valor_inscricao' => 0]);
        $this->identificado($evento);

        $this->post("/inscricoes/{$evento->slug}/dados", [
            'nome' => 'João Visitante',
            'telefone' => '65999998888',
            'email' => 'joao@exemplo.com',
        ])->assertSessionHasErrors('consentimento');

        $this->assertSame(0, EventoInscricao::query()->count());
    }

    public function test_evento_pago_cria_a_ordem_sem_mandar_cpf_ao_gateway(): void
    {
        $this->fakeCriarOrdem();
        $evento = $this->evento(['valor_inscricao' => 50]);
        $this->identificado($evento);

        $this->post("/inscricoes/{$evento->slug}/dados", [
            'nome' => 'João Visitante',
            'telefone' => '65999998888',
            'email' => 'joao@exemplo.com',
            'consentimento' => true,
        ]);

        $inscricao = EventoInscricao::query()->sole();
        $pagamento = EventoPagamento::query()->sole();

        $this->assertSame(StatusInscricao::Pendente, $inscricao->status);
        $this->assertNotNull($inscricao->pagamento_expira_em);
        $this->assertSame(self::ORDEM, $pagamento->gateway_id);

        Http::assertSent(function ($requisicao) use ($pagamento): bool {
            return $requisicao['external_reference'] === $pagamento->referenciaExterna()
                && $requisicao['total_amount'] === '50.00'
                && $requisicao->hasHeader('X-Idempotency-Key', 'ibpaz-cobranca-'.$pagamento->id)
                && ! str_contains($requisicao->body(), self::CPF);
        });
    }

    public function test_falha_no_gateway_devolve_a_vaga(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['message' => 'erro'], 500)]);
        $evento = $this->evento(['valor_inscricao' => 50, 'vagas' => 1]);
        $this->identificado($evento);

        $this->post("/inscricoes/{$evento->slug}/dados", [
            'nome' => 'João Visitante',
            'telefone' => '65999998888',
            'email' => 'joao@exemplo.com',
            'consentimento' => true,
        ])->assertSessionHasErrors('inscricao');

        $this->assertSame(StatusInscricao::Cancelada, EventoInscricao::query()->sole()->status);
        $this->assertTrue($evento->fresh()?->temVagaDisponivel());
    }

    public function test_quem_ja_esta_inscrito_nao_duplica_e_recebe_o_link_por_email(): void
    {
        $membro = $this->membro();
        $evento = $this->evento(['valor_inscricao' => 0]);
        $this->identificado($evento, $membro->id);

        $this->post("/inscricoes/{$evento->slug}/dados", ['email' => 'maria@exemplo.com', 'consentimento' => true]);

        Mail::fake();
        $this->identificado($evento, $membro->id);

        $this->post("/inscricoes/{$evento->slug}/dados", ['email' => 'outro@exemplo.com', 'consentimento' => true])
            ->assertSessionHasErrors('inscricao');

        $this->assertSame(1, EventoInscricao::query()->count());
        Mail::assertQueued(InscricaoNoEvento::class, fn (InscricaoNoEvento $mail): bool => $mail->hasTo('maria@exemplo.com'));
    }

    public function test_ultima_vaga_nao_aceita_segunda_inscricao(): void
    {
        $evento = $this->evento(['valor_inscricao' => 0, 'vagas' => 1]);
        $evento->inscricoes()->create([
            'nome_visitante' => 'Primeira pessoa',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada,
        ]);
        $this->identificado($evento);

        $this->post("/inscricoes/{$evento->slug}/dados", [
            'nome' => 'João Visitante',
            'telefone' => '65999998888',
            'email' => 'joao@exemplo.com',
            'consentimento' => true,
        ])->assertSessionHasErrors('inscricao');

        $this->assertSame(1, EventoInscricao::query()->count());
    }

    public function test_evento_em_planejamento_nao_recebe_inscricao_pelo_link(): void
    {
        $evento = $this->evento(['valor_inscricao' => 0, 'status' => StatusEvento::Planejamento]);
        $this->identificado($evento);

        $this->post("/inscricoes/{$evento->slug}/dados", [
            'nome' => 'João Visitante',
            'telefone' => '65999998888',
            'email' => 'joao@exemplo.com',
            'consentimento' => true,
        ])->assertSessionHasErrors('inscricao');
    }

    public function test_token_desconhecido_responde_404(): void
    {
        $this->get('/inscricao/'.str_repeat('z', 48))->assertNotFound();
    }

    public function test_webhook_sem_assinatura_valida_e_recusado_sem_consultar_a_api(): void
    {
        Http::fake();

        $this->webhook('segredo-errado')->assertUnauthorized();

        config(['services.mercadopago.webhook_secret' => '']);
        $this->webhook('')->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_pagamento_aprovado_confirma_e_lanca_no_financeiro_uma_vez_so(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $this->fakeConsultarOrdem($this->ordemPaga($pagamento));

        $this->webhook()->assertOk();
        $this->webhook()->assertOk();

        $inscricao = $pagamento->inscricao->fresh();

        $this->assertSame(StatusInscricao::Confirmada, $inscricao?->status);
        $this->assertSame('50.00', $inscricao?->valor_pago);
        $this->assertSame('Pix', $inscricao?->forma_pagamento);
        $this->assertSame(StatusPagamento::Pago, $pagamento->fresh()?->status);
        $this->assertSame(1, $inscricao?->movimentos()->count());
        Mail::assertQueued(InscricaoNoEvento::class, 1);
    }

    public function test_falha_ao_consultar_a_ordem_pede_reentrega(): void
    {
        $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        Http::fake(['api.mercadopago.com/*' => Http::response([], 500)]);

        $this->webhook()->assertStatus(503);
    }

    public function test_valor_menor_que_o_devido_nao_confirma(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $this->fakeConsultarOrdem($this->ordemPaga($pagamento, '10.00'));

        $this->webhook()->assertOk();

        $this->assertSame(StatusInscricao::Pendente, $pagamento->inscricao->fresh()?->status);
        $this->assertTrue($pagamento->fresh()?->requer_revisao);
    }

    public function test_pagamento_de_inscricao_ja_cancelada_vai_para_revisao(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $pagamento->update(['status' => StatusPagamento::Cancelado]);
        $pagamento->inscricao->update(['status' => StatusInscricao::Cancelada]);
        $this->fakeConsultarOrdem($this->ordemPaga($pagamento));

        $this->webhook()->assertOk();

        $this->assertSame(StatusInscricao::Cancelada, $pagamento->inscricao->fresh()?->status);
        $this->assertSame(StatusPagamento::Pago, $pagamento->fresh()?->status);
        $this->assertTrue($pagamento->fresh()?->requer_revisao);
    }

    public function test_ordem_cancelada_libera_a_vaga(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $this->fakeConsultarOrdem([
            'status' => 'canceled',
            'status_detail' => 'expired',
            'external_reference' => $pagamento->referenciaExterna(),
        ]);

        $this->webhook()->assertOk();

        $this->assertSame(StatusInscricao::Cancelada, $pagamento->inscricao->fresh()?->status);
    }

    public function test_estorno_feito_no_painel_do_gateway_cancela_e_lanca_a_saida(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        Http::fake(['api.mercadopago.com/v1/orders/*' => Http::sequence()
            ->push($this->ordemPaga($pagamento))
            ->push([
                'status' => 'refunded',
                'status_detail' => 'refunded',
                'external_reference' => $pagamento->referenciaExterna(),
            ])]);

        $this->webhook()->assertOk();
        $this->webhook()->assertOk();

        $this->assertSame(StatusInscricao::Cancelada, $pagamento->inscricao->fresh()?->status);
        $this->assertSame(StatusPagamento::Estornado, $pagamento->fresh()?->status);
        $this->assertSame(0.0, $pagamento->inscricao->evento->fresh()?->saldo());
    }

    public function test_cancelar_pelo_painel_estorna_de_verdade_no_gateway(): void
    {
        $evento = $this->evento(['valor_inscricao' => 50]);
        $pagamento = $this->inscricaoPendente($evento);
        $pagamento->update(['status' => StatusPagamento::Pago]);
        $pagamento->inscricao->update(['status' => StatusInscricao::Confirmada, 'valor_pago' => 50]);
        Http::fake(['api.mercadopago.com/v1/orders/*/refund' => Http::response(['status' => 'refunded'], 201)]);

        $this->actingAs($this->administrador())
            ->post("/eventos/{$evento->id}/inscricoes/{$pagamento->evento_inscricao_id}/cancelar")
            ->assertRedirect();

        $this->assertSame(StatusInscricao::Cancelada, $pagamento->inscricao->fresh()?->status);
        $this->assertSame(StatusPagamento::Estornado, $pagamento->fresh()?->status);
        Http::assertSent(fn ($r): bool => $r->hasHeader('X-Idempotency-Key', 'ibpaz-estorno-'.self::ORDEM));
    }

    public function test_estorno_recusado_mantem_a_inscricao_e_nao_mexe_no_financeiro(): void
    {
        $evento = $this->evento(['valor_inscricao' => 50]);
        $pagamento = $this->inscricaoPendente($evento);
        $pagamento->update(['status' => StatusPagamento::Pago]);
        $pagamento->inscricao->update(['status' => StatusInscricao::Confirmada, 'valor_pago' => 50]);
        Http::fake(['api.mercadopago.com/*' => Http::response(['message' => 'sem saldo'], 400)]);

        $this->actingAs($this->administrador())
            ->post("/eventos/{$evento->id}/inscricoes/{$pagamento->evento_inscricao_id}/cancelar");

        $this->assertSame(StatusInscricao::Confirmada, $pagamento->inscricao->fresh()?->status);
        $this->assertSame(StatusPagamento::Pago, $pagamento->fresh()?->status);
        $this->assertSame(0, $evento->movimentos()->count());
    }

    public function test_abrir_link_de_evento_pago_exige_mercado_pago_configurado(): void
    {
        config(['services.mercadopago.access_token' => '']);
        $evento = $this->evento(['valor_inscricao' => 50, 'inscricao_publica' => false]);

        $this->actingAs($this->administrador())
            ->put("/eventos/{$evento->id}/inscricao-publica", [
                'inscricao_publica' => true,
                'publico_inscricao' => 'todos',
            ])->assertSessionHasErrors('inscricao_publica');

        $this->assertFalse($evento->fresh()?->inscricao_publica);
    }

    public function test_abrir_o_link_gera_o_endereco_do_evento(): void
    {
        $evento = $this->evento(['valor_inscricao' => 0, 'inscricao_publica' => false, 'nome' => 'Retiro de jovens']);

        $this->actingAs($this->administrador())
            ->put("/eventos/{$evento->id}/inscricao-publica", [
                'inscricao_publica' => true,
                'publico_inscricao' => 'membros',
            ])->assertSessionHasNoErrors();

        $this->assertStringStartsWith('retiro-de-jovens-', (string) $evento->fresh()?->slug);
    }

    public function test_usuario_de_outra_congregacao_nao_mexe_no_link(): void
    {
        $filial = Congregacao::factory()->create();
        $evento = $this->evento(['valor_inscricao' => 0, 'inscricao_publica' => false]);
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $filial->id]);

        $this->actingAs($usuario)
            ->put("/eventos/{$evento->id}/inscricao-publica", [
                'inscricao_publica' => true,
                'publico_inscricao' => 'todos',
            ])->assertForbidden();
    }

    public function test_expiracao_libera_a_vaga_e_cancela_a_ordem(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $pagamento->inscricao->update(['pagamento_expira_em' => now()->subHour()]);

        Http::fake([
            'api.mercadopago.com/v1/orders/*/cancel' => Http::response(['status' => 'canceled']),
            'api.mercadopago.com/v1/orders/*' => Http::response([
                'status' => 'created',
                'status_detail' => 'created',
                'external_reference' => $pagamento->referenciaExterna(),
            ]),
        ]);

        $this->artisan('ibpaz:expirar-inscricoes')->assertSuccessful();

        $this->assertSame(StatusInscricao::Cancelada, $pagamento->inscricao->fresh()?->status);
        $this->assertSame(StatusPagamento::Cancelado, $pagamento->fresh()?->status);
    }

    public function test_expiracao_confirma_quem_pagou_e_teve_o_webhook_perdido(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $pagamento->inscricao->update(['pagamento_expira_em' => now()->subHour()]);
        $this->fakeConsultarOrdem($this->ordemPaga($pagamento));

        $this->artisan('ibpaz:expirar-inscricoes')->assertSuccessful();

        $this->assertSame(StatusInscricao::Confirmada, $pagamento->inscricao->fresh()?->status);
    }

    public function test_mercado_pago_fora_do_ar_nao_derruba_a_inscricao_na_expiracao(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $pagamento->inscricao->update(['pagamento_expira_em' => now()->subHour()]);
        Http::fake(['api.mercadopago.com/*' => Http::response([], 503)]);

        $this->artisan('ibpaz:expirar-inscricoes')->assertSuccessful();

        $this->assertSame(StatusInscricao::Pendente, $pagamento->inscricao->fresh()?->status);
    }

    public function test_anonimizar_membro_apaga_contato_e_link_da_inscricao(): void
    {
        $membro = $this->membro();
        $evento = $this->evento(['valor_inscricao' => 0]);
        $inscricao = $evento->inscricoes()->create([
            'membro_id' => $membro->id,
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada,
            'token' => str_repeat('b', 48),
            'email' => 'maria@exemplo.com',
            'documento_hash' => 'hash',
            'consentimento_ip' => '10.0.0.1',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])->assertSuccessful();

        $inscricao->refresh();
        $this->assertNull($inscricao->email);
        $this->assertNull($inscricao->token);
        $this->assertNull($inscricao->documento_hash);
        $this->assertNull($inscricao->consentimento_ip);
    }

    private function administrador(): User
    {
        return $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
    }
}
