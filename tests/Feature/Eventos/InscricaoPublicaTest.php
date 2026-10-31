<?php

namespace Tests\Feature\Eventos;

use App\Enums\PublicoDoEvento;
use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Enums\StatusMembro;
use App\Enums\StatusPagamento;
use App\Exceptions\FalhaNoGateway;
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
use Illuminate\Support\Facades\Exceptions;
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
            'services.mercadopago.access_token' => 'APP_USR-token',
            'services.mercadopago.public_key' => 'APP_USR-chave-publica',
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

    private function fakeCriarPix(): void
    {
        Http::fake(['api.mercadopago.com/v1/orders' => Http::response([
            'id' => self::ORDEM,
            'status' => 'action_required',
            'status_detail' => 'waiting_transfer',
            'transactions' => ['payments' => [['payment_method' => [
                'qr_code' => '00020126-pix-copia-e-cola',
                'qr_code_base64' => 'aW1hZ2Vt',
            ]]]],
        ], 201)]);
    }

    private function inscricaoSemPagamento(Evento $evento): EventoInscricao
    {
        return $evento->inscricoes()->create([
            'nome_visitante' => 'João Visitante',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Pendente,
            'token' => str_repeat('a', 48),
            'email' => 'joao@exemplo.com',
            'pagamento_expira_em' => now()->addDay(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDoCartao(): array
    {
        return [
            'metodo' => 'cartao',
            'cpf' => self::CPF,
            'token' => 'token-do-cartao',
            'payment_method_id' => 'visa',
            'payment_type' => 'credit_card',
            'email' => 'joao@exemplo.com',
        ];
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
        return $this->inscricaoSemPagamento($evento)->pagamentos()->create([
            'gateway_id' => self::ORDEM,
            'status' => StatusPagamento::Aguardando,
            'valor' => '50.00',
            'pix_copia_e_cola' => '00020126-pix-copia-e-cola',
            'pix_qr_base64' => 'aW1hZ2Vt',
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

    public function test_evento_pago_reserva_a_vaga_sem_cobrar_ainda(): void
    {
        Http::fake();
        $evento = $this->evento(['valor_inscricao' => 50]);
        $this->identificado($evento);

        $this->post("/inscricoes/{$evento->slug}/dados", [
            'nome' => 'João Visitante',
            'telefone' => '65999998888',
            'email' => 'joao@exemplo.com',
            'consentimento' => true,
        ]);

        $inscricao = EventoInscricao::query()->sole();

        $this->assertSame(StatusInscricao::Pendente, $inscricao->status);
        $this->assertNotNull($inscricao->pagamento_expira_em);
        $this->assertSame(0, EventoPagamento::query()->count());
        Http::assertNothingSent();
    }

    public function test_pix_gera_o_qr_code_na_tela_e_nao_grava_o_cpf(): void
    {
        $this->fakeCriarPix();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasNoErrors();

        $pagamento = EventoPagamento::query()->sole();

        $this->assertSame(self::ORDEM, $pagamento->gateway_id);
        $this->assertSame('00020126-pix-copia-e-cola', $pagamento->pix_copia_e_cola);
        $this->assertStringNotContainsString(self::CPF, (string) json_encode($pagamento->getAttributes()));
        $this->assertStringNotContainsString(self::CPF, (string) json_encode($inscricao->fresh()?->getAttributes()));

        Http::assertSent(function ($requisicao) use ($pagamento): bool {
            return $requisicao['processing_mode'] === 'automatic'
                && $requisicao['external_reference'] === $pagamento->referenciaExterna()
                && $requisicao['total_amount'] === '50.00'
                && data_get($requisicao->data(), 'transactions.payments.0.payment_method.id') === 'pix'
                && data_get($requisicao->data(), 'payer.identification.number') === self::CPF
                && $requisicao->hasHeader('X-Idempotency-Key', 'ibpaz-cobranca-'.$pagamento->id);
        });
    }

    public function test_pedir_o_pix_de_novo_reaproveita_o_mesmo(): void
    {
        $this->fakeCriarPix();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF]);
        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF]);

        $this->assertSame(1, EventoPagamento::query()->count());
        Http::assertSentCount(1);
    }

    public function test_valor_mandado_pelo_cliente_e_ignorado(): void
    {
        $this->fakeCriarPix();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF, 'total_amount' => '0.01']);

        Http::assertSent(fn ($requisicao): bool => $requisicao['total_amount'] === '50.00');
    }

    public function test_cartao_aprovado_confirma_na_hora_com_o_token_e_a_vista(): void
    {
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));
        Http::fake(['api.mercadopago.com/v1/orders' => fn ($requisicao) => Http::response([
            'id' => self::ORDEM,
            'status' => 'processed',
            'status_detail' => 'accredited',
            'external_reference' => $requisicao['external_reference'],
            'total_paid_amount' => '50.00',
            'transactions' => ['payments' => [['payment_method' => ['id' => 'visa', 'type' => 'credit_card']]]],
        ], 201)]);

        $this->post("/inscricao/{$inscricao->token}/pagar", $this->dadosDoCartao())->assertSessionHasNoErrors();

        $inscricao->refresh();
        $this->assertSame(StatusInscricao::Confirmada, $inscricao->status);
        $this->assertSame('Cartão de crédito', $inscricao->forma_pagamento);
        $this->assertSame(1, $inscricao->movimentos()->count());

        Http::assertSent(fn ($requisicao): bool => data_get($requisicao->data(), 'transactions.payments.0.payment_method.token') === 'token-do-cartao'
            && data_get($requisicao->data(), 'transactions.payments.0.payment_method.installments') === 1);
    }

    public function test_cartao_recusado_mantem_a_vaga_e_permite_tentar_de_novo(): void
    {
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));
        Http::fake(['api.mercadopago.com/v1/orders' => fn ($requisicao) => Http::response([
            'id' => 'ORD-'.$requisicao['external_reference'],
            'status' => 'failed',
            'status_detail' => 'failed',
            'external_reference' => $requisicao['external_reference'],
            'errors' => [['code' => 'failed_transaction']],
        ], 402)]);

        $this->post("/inscricao/{$inscricao->token}/pagar", $this->dadosDoCartao())->assertSessionHasErrors('pagamento');
        $this->post("/inscricao/{$inscricao->token}/pagar", $this->dadosDoCartao())->assertSessionHasErrors('pagamento');

        $this->assertSame(StatusInscricao::Pendente, $inscricao->fresh()?->status);
        $this->assertSame(2, EventoPagamento::query()->where('status', StatusPagamento::Cancelado->value)->count());
    }

    public function test_trocar_o_pix_por_cartao_cancela_a_ordem_antiga(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        Http::fake([
            'api.mercadopago.com/v1/orders/*/cancel' => Http::response(['status' => 'canceled']),
            'api.mercadopago.com/v1/orders' => Http::response(['id' => 'ORD2', 'status' => 'processing'], 201),
        ]);

        $this->post("/inscricao/{$pagamento->inscricao->token}/pagar", $this->dadosDoCartao())->assertSessionHasNoErrors();

        $this->assertSame(StatusPagamento::Cancelado, $pagamento->fresh()?->status);
        $this->assertSame(1, EventoPagamento::query()->where('status', StatusPagamento::Aguardando->value)->count());
    }

    public function test_sem_cancelar_a_ordem_antiga_nao_abre_outra(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        Http::fake(['api.mercadopago.com/v1/orders/*/cancel' => Http::response(['message' => 'ja paga'], 409)]);

        $this->post("/inscricao/{$pagamento->inscricao->token}/pagar", $this->dadosDoCartao())
            ->assertSessionHasErrors('pagamento');

        $this->assertSame(StatusPagamento::Aguardando, $pagamento->fresh()?->status);
        $this->assertSame(1, EventoPagamento::query()->count());
    }

    public function test_falha_no_gateway_nao_derruba_a_inscricao(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['message' => 'erro'], 500)]);
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasErrors('pagamento');

        $this->assertSame(StatusInscricao::Pendente, $inscricao->fresh()?->status);
        $this->assertSame(StatusPagamento::Cancelado, EventoPagamento::query()->sole()->status);
    }

    public function test_inscricao_fora_do_prazo_ou_ja_paga_nao_recebe_pagamento(): void
    {
        Http::fake();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $inscricao->update(['pagamento_expira_em' => now()->subMinute()]);
        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasErrors('pagamento');

        $inscricao->update(['pagamento_expira_em' => now()->addDay(), 'status' => StatusInscricao::Confirmada]);
        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasErrors('pagamento');

        Http::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function configComAmbiente(?string $ambiente): array
    {
        $variaveis = [
            'MERCADOPAGO_AMBIENTE' => $ambiente,
            'MERCADOPAGO_TESTE_ACCESS_TOKEN' => 'token-teste',
            'MERCADOPAGO_TESTE_PUBLIC_KEY' => 'chave-teste',
            'MERCADOPAGO_TESTE_WEBHOOK_SECRET' => 'segredo-teste',
            'MERCADOPAGO_PRODUCAO_ACCESS_TOKEN' => 'token-producao',
            'MERCADOPAGO_PRODUCAO_PUBLIC_KEY' => 'chave-producao',
            'MERCADOPAGO_PRODUCAO_WEBHOOK_SECRET' => 'segredo-producao',
        ];

        $servidor = $_SERVER;
        $ambienteDoPhp = $_ENV;
        $processo = [];

        // O env() lê $_SERVER, depois $_ENV e por último getenv(), e o Dotenv grava o .env
        // nos três. Gravar só em $_ENV perderia para o que veio do .env em $_SERVER.
        foreach ($variaveis as $nome => $valor) {
            $processo[$nome] = getenv($nome);

            unset($_SERVER[$nome], $_ENV[$nome]);
            putenv($nome);

            if ($valor !== null) {
                $_ENV[$nome] = $valor;
            }
        }

        try {
            return (require config_path('services.php'))['mercadopago'];
        } finally {
            $_SERVER = $servidor;
            $_ENV = $ambienteDoPhp;

            foreach ($processo as $nome => $valor) {
                putenv($valor === false ? $nome : "{$nome}={$valor}");
            }
        }
    }

    public function test_seletor_escolhe_o_conjunto_de_credenciais(): void
    {
        $producao = $this->configComAmbiente('producao');

        $this->assertSame('producao', $producao['ambiente']);
        $this->assertSame('token-producao', $producao['access_token']);
        $this->assertSame('chave-producao', $producao['public_key']);
        $this->assertSame('segredo-producao', $producao['webhook_secret']);

        $teste = $this->configComAmbiente('teste');

        $this->assertSame('teste', $teste['ambiente']);
        $this->assertSame('token-teste', $teste['access_token']);
        $this->assertSame('segredo-teste', $teste['webhook_secret']);
    }

    public function test_valor_errado_no_seletor_nunca_cai_em_producao(): void
    {
        foreach ([null, '', 'Producao', 'prod', 'production'] as $valor) {
            $this->assertSame('token-teste', $this->configComAmbiente($valor)['access_token']);
        }
    }

    public function test_tela_avisa_quando_o_ambiente_e_de_teste(): void
    {
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        config(['services.mercadopago.ambiente' => 'teste']);
        $this->get("/inscricao/{$inscricao->token}")
            ->assertInertia(fn ($pagina) => $pagina->where('ambiente_de_teste', true));

        config(['services.mercadopago.ambiente' => 'producao']);
        $this->get("/inscricao/{$inscricao->token}")
            ->assertInertia(fn ($pagina) => $pagina->where('ambiente_de_teste', false));
    }

    public function test_credencial_recusada_vai_para_o_log_com_o_codigo_do_mercado_pago(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['errors' => [['code' => 'invalid_credentials']]], 401)]);
        Exceptions::fake();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasErrors('pagamento');

        Exceptions::assertReported(fn (FalhaNoGateway $erro): bool => str_contains($erro->getMessage(), 'HTTP 401 invalid_credentials'));
    }

    public function test_pix_funciona_sem_a_chave_publica_e_a_aba_de_cartao_some(): void
    {
        config(['services.mercadopago.public_key' => '']);
        $this->fakeCriarPix();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::ORDEM, EventoPagamento::query()->sole()->gateway_id);
        $this->get("/inscricao/{$inscricao->token}")
            ->assertInertia(fn ($pagina) => $pagina->where('chave_publica', ''));
    }

    public function test_sem_access_token_o_log_diz_qual_variavel_falta(): void
    {
        config(['services.mercadopago.access_token' => '', 'services.mercadopago.ambiente' => 'teste']);
        Http::fake();
        Exceptions::fake();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $this->post("/inscricao/{$inscricao->token}/pagar", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertSessionHasErrors('pagamento');

        Http::assertNothingSent();
        Exceptions::assertReported(fn (FalhaNoGateway $erro): bool => str_contains($erro->getMessage(), 'MERCADOPAGO_TESTE_ACCESS_TOKEN'));
    }

    public function test_tela_de_pagamento_libera_o_sdk_e_o_restante_do_sistema_nao(): void
    {
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));

        $tela = $this->get("/inscricao/{$inscricao->token}")->assertOk();
        $this->assertStringContainsString('https://sdk.mercadopago.com', (string) $tela->headers->get('Content-Security-Policy'));

        $login = $this->get('/login');
        $this->assertStringNotContainsString('mercadopago', (string) $login->headers->get('Content-Security-Policy'));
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

    public function test_ordem_expirada_fecha_a_tentativa_e_a_pessoa_ainda_pode_pagar(): void
    {
        $pagamento = $this->inscricaoPendente($this->evento(['valor_inscricao' => 50]));
        $this->fakeConsultarOrdem([
            'status' => 'canceled',
            'status_detail' => 'expired',
            'external_reference' => $pagamento->referenciaExterna(),
        ]);

        $this->webhook()->assertOk();

        $this->assertSame(StatusPagamento::Cancelado, $pagamento->fresh()?->status);
        $this->assertSame(StatusInscricao::Pendente, $pagamento->inscricao->fresh()?->status);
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
        config(['services.mercadopago.public_key' => '']);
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

    public function test_expiracao_libera_a_vaga_de_quem_nunca_tentou_pagar(): void
    {
        Http::fake();
        $inscricao = $this->inscricaoSemPagamento($this->evento(['valor_inscricao' => 50]));
        $inscricao->update(['pagamento_expira_em' => now()->subHour()]);

        $this->artisan('ibpaz:expirar-inscricoes')->assertSuccessful();

        $this->assertSame(StatusInscricao::Cancelada, $inscricao->fresh()?->status);
        Http::assertNothingSent();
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
