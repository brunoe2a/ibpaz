<?php

namespace Tests\Feature\Comunicacao;

use App\Enums\FormaEntrada;
use App\Enums\StatusCampanha;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Jobs\EnviarWhatsApp;
use App\Jobs\ProcessarCampanha;
use App\Models\Campanha;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\User;
use App\Models\Visitante;
use App\Models\WhatsAppConexao;
use App\Models\WhatsAppMensagem;
use App\Services\ConfiguracaoDeComunicacao;
use App\Services\DispararLembretes;
use App\Services\PublicoDaComunicacao;
use App\Services\WhatsApp\AgendaDeEnvio;
use App\Services\WhatsApp\ClienteDaEvolution;
use App\Services\WhatsApp\EnfileirarWhatsApp;
use App\Services\WhatsApp\EnvioWhatsAppFalhou;
use App\Services\WhatsApp\EstadoConexao;
use App\Services\WhatsApp\GerenciarConexao;
use App\Services\WhatsApp\OptOutWhatsApp;
use App\Services\WhatsApp\ProcessarEventoWhatsApp;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const BASE = 'https://evo.test';

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        config(['app.url' => 'https://ibpaz.test']);
    }

    private function conexao(array $estado = []): WhatsAppConexao
    {
        $conexao = WhatsAppConexao::create([
            'nome' => 'Secretaria', 'base_url' => self::BASE, 'api_key' => 'chave-secreta',
            'instancia' => 'ibpaz', 'padrao' => true, 'ativa' => true,
        ]);
        $conexao->forceFill(['estado' => EstadoConexao::CONECTADO, ...$estado])->save();

        return $conexao->fresh();
    }

    private function fakeConectado(): void
    {
        Http::fake([
            '*/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            '*/instance/fetchInstances*' => Http::response([['name' => 'ibpaz', 'ownerJid' => '5565999998888@s.whatsapp.net']]),
        ]);
    }

    private function membro(string $nome = 'Ana Lima', array $atributos = []): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => $nome, 'celular' => '65999990000',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial, ...$atributos,
        ]);
    }

    private function webhook(array $payload, ?string $token = 'token-certo', string $instancia = 'ibpaz')
    {
        return $this->postJson("/webhooks/whatsapp/{$instancia}", $payload, array_filter(['X-Webhook-Token' => $token]));
    }

    public function test_so_o_administrador_mexe_nas_conexoes(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($secretaria)->get(route('whatsapp.conexoes.index'))->assertForbidden();
        $this->actingAs($pastor)->get(route('whatsapp.conexoes.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('whatsapp.conexoes.index'))->assertOk();
    }

    public function test_cadastro_de_instancia_existente_confere_antes_de_salvar(): void
    {
        $this->fakeConectado();
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('whatsapp.conexoes.store'), [
            'modo' => 'existente', 'nome' => 'Sede', 'base_url' => self::BASE,
            'api_key' => 'chave-secreta', 'instancia' => 'ibpaz', 'ativa' => true,
        ])->assertRedirect();

        $conexao = WhatsAppConexao::first();

        $this->assertSame(EstadoConexao::CONECTADO, $conexao->estado);
        $this->assertSame('5565999998888', $conexao->numero);
        $this->assertTrue($conexao->padrao);
        $this->assertStringNotContainsString('chave-secreta', (string) DB::table('whatsapp_conexoes')->value('api_key'));
    }

    public function test_cadastro_com_instancia_fora_do_ar_nao_salva(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('whatsapp.conexoes.store'), [
            'modo' => 'existente', 'nome' => 'Sede', 'base_url' => self::BASE,
            'api_key' => 'chave', 'instancia' => 'ibpaz',
        ])->assertSessionHasErrors('base_url');

        $this->assertSame(0, WhatsAppConexao::count());
    }

    public function test_criar_instancia_nova_chama_a_evolution(): void
    {
        Http::fake([
            '*/instance/create' => Http::response(['hash' => 'x']),
            '*/instance/connectionState/*' => Http::response(['instance' => ['state' => 'close']]),
        ]);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('whatsapp.conexoes.store'), [
            'modo' => 'nova', 'nome' => 'Sede', 'base_url' => self::BASE,
            'api_key' => 'chave', 'instancia' => 'nova-ibpaz',
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn ($pedido) => str_ends_with($pedido->url(), '/instance/create')
            && $pedido['integration'] === 'WHATSAPP-BAILEYS');
    }

    public function test_chave_nunca_vai_para_a_tela(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $this->conexao();

        $resposta = $this->actingAs($admin)->get(route('whatsapp.conexoes.index'));

        $this->assertStringNotContainsString('chave-secreta', $resposta->getContent());
    }

    public function test_edicao_sem_chave_mantem_a_atual(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $conexao = $this->conexao();

        $this->actingAs($admin)->put(route('whatsapp.conexoes.update', $conexao), [
            'nome' => 'Outro nome', 'base_url' => self::BASE, 'instancia' => 'ibpaz', 'api_key' => '',
        ])->assertRedirect();

        $this->assertSame('chave-secreta', $conexao->fresh()->api_key);
        $this->assertSame('Outro nome', $conexao->fresh()->nome);
    }

    /** @return array<string, array{int, array<mixed>, string}> */
    public static function respostasDeEstado(): array
    {
        return [
            'nao existe' => [404, [], EstadoConexao::INEXISTENTE],
            'erro do servidor' => [500, [], EstadoConexao::INDISPONIVEL],
            'limite' => [429, [], EstadoConexao::INDISPONIVEL],
            'reconectando' => [200, ['instance' => ['state' => 'connecting']], EstadoConexao::RECONECTANDO],
            'fechada' => [200, ['instance' => ['state' => 'close']], EstadoConexao::DESCONECTADO],
        ];
    }

    #[DataProvider('respostasDeEstado')]
    public function test_traducao_do_estado(int $status, array $corpo, string $esperado): void
    {
        Http::fake(['*' => Http::response($corpo, $status)]);

        $this->assertSame($esperado, (new ClienteDaEvolution($this->conexao()))->estado()->estado);
    }

    public function test_open_sem_numero_pareado_e_aguardando_qr(): void
    {
        Http::fake([
            '*/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
            '*/instance/fetchInstances*' => Http::response([['name' => 'ibpaz', 'ownerJid' => null]]),
        ]);

        $this->assertSame(EstadoConexao::AGUARDANDO_QR, (new ClienteDaEvolution($this->conexao()))->estado()->estado);
    }

    public function test_erro_5xx_nao_derruba_uma_conexao_ativa(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $conexao = $this->conexao();

        app(GerenciarConexao::class)->verificar($conexao);

        $this->assertSame(EstadoConexao::CONECTADO, $conexao->fresh()->estado);
        $this->assertNotNull($conexao->fresh()->ultima_verificacao_em);
        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_queda_confirmada_avisa_o_administrador(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $conexao = $this->conexao();

        app(GerenciarConexao::class)->aplicar($conexao, new EstadoConexao(EstadoConexao::DESCONECTADO));

        $this->assertSame(EstadoConexao::DESCONECTADO, $conexao->fresh()->estado);
        $this->assertNotNull($conexao->fresh()->desconectado_em);
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_reconectar_libera_as_retidas(): void
    {
        Queue::fake();
        $conexao = $this->conexao(['estado' => EstadoConexao::DESCONECTADO]);
        $retida = $conexao->mensagens()->create(['telefone' => '5565999990000', 'texto' => 'oi', 'status' => 'aguardando_conexao']);

        app(GerenciarConexao::class)->aplicar($conexao, new EstadoConexao(EstadoConexao::CONECTADO, '5565999998888'));

        $this->assertSame('pendente', $retida->fresh()->status);
        Queue::assertPushed(EnviarWhatsApp::class);
    }

    public function test_configurar_webhook_grava_so_o_hash(): void
    {
        Http::fake(['*/webhook/set/*' => Http::response(['ok' => true])]);
        $conexao = $this->conexao();

        app(GerenciarConexao::class)->configurarWebhook($conexao);

        $token = null;
        Http::assertSent(function ($pedido) use (&$token) {
            $token = $pedido['webhook']['headers']['X-Webhook-Token'];

            return $pedido['webhook']['url'] === 'https://ibpaz.test/webhooks/whatsapp/ibpaz'
                && $pedido['webhook']['events'] === ClienteDaEvolution::EVENTOS_DO_WEBHOOK;
        });

        $this->assertSame(hash('sha256', $token), $conexao->fresh()->webhook_token_hash);
        $this->assertSame(ClienteDaEvolution::assinaturaDosEventos(), $conexao->fresh()->webhook_eventos);
    }

    /** @return array<string, array{array<mixed>, string}> */
    public static function webhooksNaEvolution(): array
    {
        $url = 'https://ibpaz.test/webhooks/whatsapp/ibpaz';
        $eventos = ['CONNECTION_UPDATE', 'MESSAGES_UPSERT', 'MESSAGES_UPDATE'];

        return [
            'certo' => [['url' => $url, 'events' => $eventos], 'configurado'],
            'outra url' => [['url' => 'https://outro.test/x', 'events' => $eventos], 'divergente'],
            'faltando evento' => [['url' => $url, 'events' => ['MESSAGES_UPSERT']], 'divergente'],
            'vazio' => [[], 'ausente'],
        ];
    }

    #[DataProvider('webhooksNaEvolution')]
    public function test_conferir_webhook(array $resposta, string $esperado): void
    {
        Http::fake(['*/webhook/find/*' => Http::response($resposta)]);

        $this->assertSame($esperado, app(GerenciarConexao::class)->conferirWebhook($this->conexao())['situacao']);
    }

    public function test_boot_so_reconfigura_quem_esta_desatualizado(): void
    {
        Http::fake(['*/webhook/set/*' => Http::response(['ok' => true])]);
        $this->conexao(['webhook_configurado_em' => now(), 'webhook_eventos' => 'CONNECTION_UPDATE']);

        $this->artisan('ibpaz:atualizar-webhooks-whatsapp')->assertSuccessful();
        Http::assertSentCount(1);

        $this->artisan('ibpaz:atualizar-webhooks-whatsapp')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_webhook_recusa_token_errado_ausente_e_instancia_inexistente(): void
    {
        $this->conexao(['webhook_token_hash' => hash('sha256', 'token-certo')]);

        $this->webhook(['event' => 'connection.update'], 'errado')->assertUnauthorized();
        $this->webhook(['event' => 'connection.update'], null)->assertUnauthorized();
        $this->webhook(['event' => 'connection.update'], 'token-certo', 'nao-existe')->assertUnauthorized();
    }

    public function test_webhook_sem_hash_configurado_recusa(): void
    {
        $this->conexao();

        $this->webhook(['event' => 'connection.update'])->assertUnauthorized();
    }

    public function test_webhook_com_payload_estranho_responde_200(): void
    {
        $this->conexao(['webhook_token_hash' => hash('sha256', 'token-certo')]);

        $this->webhook(['event' => ['nao' => 'texto'], 'data' => 'x'])->assertOk();
    }

    public function test_quem_pede_parar_sai_e_o_texto_nao_e_gravado(): void
    {
        $this->conexao(['webhook_token_hash' => hash('sha256', 'token-certo')]);
        $membro = $this->membro();
        $visitante = Visitante::create(['congregacao_id' => $this->sede->id, 'nome' => 'Rita', 'celular' => '6599990000']);

        $this->webhook([
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '5565999990000@s.whatsapp.net', 'id' => 'ABC', 'fromMe' => false],
                'message' => ['conversation' => 'parar'],
            ],
        ])->assertOk();

        $this->assertNotNull($membro->fresh()->whatsapp_optout_em);
        $this->assertNotNull($visitante->fresh()->whatsapp_optout_em);
        $this->assertSame(0, WhatsAppMensagem::count());
    }

    public function test_conversa_comum_nao_vira_opt_out(): void
    {
        $this->assertFalse(ProcessarEventoWhatsApp::ehPedidoDeParar('Vou parar na igreja hoje'));
        $this->assertTrue(ProcessarEventoWhatsApp::ehPedidoDeParar('  Não quero mais! '));
    }

    public function test_status_de_entrega_nao_volta_atras(): void
    {
        $conexao = $this->conexao(['webhook_token_hash' => hash('sha256', 'token-certo')]);
        $mensagem = $conexao->mensagens()->create(['mensagem_externa_id' => 'XYZ', 'status' => 'enviada']);

        $evento = fn (string $status) => $this->webhook(['event' => 'MESSAGES_UPDATE', 'data' => ['keyId' => 'XYZ', 'status' => $status]]);

        $evento('READ');
        $this->assertSame('lida', $mensagem->fresh()->status);

        $evento('DELIVERY_ACK');
        $this->assertSame('lida', $mensagem->fresh()->status);
    }

    private function mensagemPendente(WhatsAppConexao $conexao, array $atributos = []): WhatsAppMensagem
    {
        return $conexao->mensagens()->create([
            'telefone' => '5565999990000', 'texto' => 'Olá', 'status' => 'pendente', ...$atributos,
        ]);
    }

    public function test_envio_grava_o_id_e_apaga_o_texto(): void
    {
        Http::fake(['*/message/sendText/*' => Http::response(['key' => ['id' => 'ID1']])]);
        $mensagem = $this->mensagemPendente($this->conexao());

        (new EnviarWhatsApp($mensagem->id))->handle(app(OptOutWhatsApp::class));

        $this->assertSame('enviada', $mensagem->fresh()->status);
        $this->assertSame('ID1', $mensagem->fresh()->mensagem_externa_id);
        $this->assertNull($mensagem->fresh()->texto);
    }

    public function test_resposta_200_sem_id_e_falha(): void
    {
        $this->expectException(EnvioWhatsAppFalhou::class);
        Http::fake(['*' => Http::response(['ok' => true])]);

        (new ClienteDaEvolution($this->conexao()))->enviarTexto('65999990000', 'oi');
    }

    public function test_chave_nao_aparece_no_erro_gravado(): void
    {
        Http::fake([
            '*/message/sendText/*' => Http::response('falhou com chave-secreta', 500),
            '*/instance/connectionState/*' => Http::response('', 500),
        ]);
        $mensagem = $this->mensagemPendente($this->conexao());

        (new EnviarWhatsApp($mensagem->id))->handle(app(OptOutWhatsApp::class));

        $this->assertSame('falhou', $mensagem->fresh()->status);
        $this->assertStringNotContainsString('chave-secreta', $mensagem->fresh()->erro);
    }

    public function test_opt_out_vence_a_fila(): void
    {
        Http::fake();
        $membro = $this->membro();
        $membro->forceFill(['whatsapp_optout_em' => now()])->save();
        $mensagem = $this->mensagemPendente($this->conexao(), ['membro_id' => $membro->id]);

        (new EnviarWhatsApp($mensagem->id))->handle(app(OptOutWhatsApp::class));

        $this->assertSame('optout', $mensagem->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_conexao_fora_do_ar_guarda_sem_chamar_a_evolution(): void
    {
        Http::fake();
        $mensagem = $this->mensagemPendente($this->conexao(['estado' => EstadoConexao::DESCONECTADO]));

        (new EnviarWhatsApp($mensagem->id))->handle(app(OptOutWhatsApp::class));

        $this->assertSame('aguardando_conexao', $mensagem->fresh()->status);
        $this->assertSame('Olá', $mensagem->fresh()->texto);
        Http::assertNothingSent();
    }

    public function test_job_repetido_nao_envia_duas_vezes(): void
    {
        Http::fake(['*/message/sendText/*' => Http::response(['key' => ['id' => 'ID1']])]);
        $mensagem = $this->mensagemPendente($this->conexao());

        (new EnviarWhatsApp($mensagem->id))->handle(app(OptOutWhatsApp::class));
        (new EnviarWhatsApp($mensagem->id))->handle(app(OptOutWhatsApp::class));

        Http::assertSentCount(1);
    }

    public function test_telefone_invalido_nao_vira_tentativa(): void
    {
        Queue::fake();

        $this->assertNull(app(EnfileirarWhatsApp::class)->enfileirar($this->conexao(), '12345', 'oi'));
        Queue::assertNothingPushed();
    }

    public function test_intervalo_entre_mensagens_respeita_o_minimo(): void
    {
        config(['ibpaz.whatsapp.intervalo_min' => 30, 'ibpaz.whatsapp.intervalo_max' => 90]);
        $this->travelTo('2026-11-03 14:00:00'); // 10h em Cuiaba
        $conexao = $this->conexao();
        $agenda = app(AgendaDeEnvio::class);

        $primeira = $agenda->reservar($conexao);
        $segunda = $agenda->reservar($conexao);

        $this->assertGreaterThanOrEqual(30, $primeira->diffInSeconds($segunda));
        $this->assertLessThanOrEqual(90, $primeira->diffInSeconds($segunda));
    }

    public function test_fora_da_janela_fica_para_a_manha(): void
    {
        $this->travelTo('2026-11-04 02:00:00'); // 22h de 03/11 em Cuiaba

        $horario = app(AgendaDeEnvio::class)->reservar($this->conexao())->setTimezone('America/Cuiaba');

        $this->assertSame('2026-11-04 08:00', $horario->format('Y-m-d H:i'));
    }

    public function test_teto_do_dia_empurra_para_o_dia_seguinte(): void
    {
        config(['ibpaz.whatsapp.teto_diario' => 2]);
        $this->travelTo('2026-11-03 14:00:00');
        $conexao = $this->conexao();

        foreach (range(1, 2) as $vez) {
            $this->mensagemPendente($conexao, ['agendada_para' => now()]);
        }

        $horario = app(AgendaDeEnvio::class)->reservar($conexao)->setTimezone('America/Cuiaba');

        $this->assertSame('2026-11-04 08:00', $horario->format('Y-m-d H:i'));
    }

    private function campanha(User $autor, WhatsAppConexao $conexao): Campanha
    {
        return Campanha::create([
            'congregacao_id' => $this->sede->id, 'canal' => 'whatsapp', 'whatsapp_conexao_id' => $conexao->id,
            'assunto' => 'Culto', 'corpo' => 'Oi, {primeiro_nome}!', 'publico' => ['incluir_membros' => true],
            'status' => StatusCampanha::Agendada, 'criado_por' => $autor->id, 'enviado_por' => $autor->id,
        ]);
    }

    public function test_campanha_personaliza_e_rodar_de_novo_nao_duplica(): void
    {
        Queue::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $conexao = $this->conexao();
        $this->membro('Ana Lima');
        $this->membro('Sem Celular', ['celular' => null]);
        $saiu = $this->membro('Saiu Lista', ['celular' => '65988887777']);
        $saiu->forceFill(['whatsapp_optout_em' => now()])->save();
        $campanha = $this->campanha($secretaria, $conexao);

        $job = new ProcessarCampanha($campanha->id);
        $job->handle(app(PublicoDaComunicacao::class), app(EnfileirarWhatsApp::class));
        $job->handle(app(PublicoDaComunicacao::class), app(EnfileirarWhatsApp::class));

        $this->assertSame(1, WhatsAppMensagem::count());
        $this->assertSame('Oi, Ana!', WhatsAppMensagem::first()->texto);
        $this->assertSame(1, $campanha->destinatarios()->where('motivo', 'optout')->count());
        $this->assertSame(1, $campanha->destinatarios()->where('motivo', 'sem_contato')->count());
    }

    public function test_campanha_termina_quando_a_ultima_mensagem_sai(): void
    {
        Queue::fake();
        Http::fake(['*/message/sendText/*' => Http::response(['key' => ['id' => 'ID1']])]);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->membro('Ana Lima');
        $campanha = $this->campanha($secretaria, $this->conexao());

        (new ProcessarCampanha($campanha->id))->handle(app(PublicoDaComunicacao::class), app(EnfileirarWhatsApp::class));
        (new EnviarWhatsApp(WhatsAppMensagem::first()->id))->handle(app(OptOutWhatsApp::class));

        $this->assertSame(StatusCampanha::Concluida, $campanha->fresh()->status);
        $this->assertSame(1, $campanha->destinatarios()->where('status', 'enviado')->count());
    }

    public function test_campanha_interrompida_nao_chama_a_evolution(): void
    {
        Queue::fake();
        Http::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->membro('Ana Lima');
        $campanha = $this->campanha($secretaria, $this->conexao());

        (new ProcessarCampanha($campanha->id))->handle(app(PublicoDaComunicacao::class), app(EnfileirarWhatsApp::class));
        $campanha->update(['status' => StatusCampanha::Cancelada]);
        (new EnviarWhatsApp(WhatsAppMensagem::first()->id))->handle(app(OptOutWhatsApp::class));

        Http::assertNothingSent();
    }

    public function test_campanha_de_whatsapp_guarda_texto_puro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $conexao = $this->conexao();

        $this->actingAs($secretaria)->post(route('campanhas.store'), [
            'canal' => 'whatsapp', 'whatsapp_conexao_id' => $conexao->id, 'assunto' => 'Culto',
            'corpo' => '<b>Oi</b> {nome}', 'publico' => ['incluir_membros' => true],
        ])->assertRedirect();

        $this->assertSame('Oi {nome}', Campanha::first()->corpo);
    }

    public function test_lembrete_por_whatsapp_respeita_opt_out_e_nao_duplica(): void
    {
        Queue::fake();
        $this->conexao();
        app(ConfiguracaoDeComunicacao::class)->salvar('lembretes', [
            'visitante' => ['ligado' => true, 'antecedencia' => 0, 'canais' => ['whatsapp']],
        ]);
        $membro = $this->membro();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['membro_id' => $membro->id]);
        Visitante::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Rita', 'responsavel_user_id' => $usuario->id,
            'primeira_visita_em' => now()->subDays(20)->toDateString(),
        ]);

        $motor = app(DispararLembretes::class);
        $motor->executar();
        $motor->executar();

        $this->assertSame(1, WhatsAppMensagem::count());
        $this->assertStringContainsString('Rita', WhatsAppMensagem::first()->texto);
    }

    public function test_parabens_continua_so_por_email(): void
    {
        Queue::fake();
        $this->conexao();
        app(ConfiguracaoDeComunicacao::class)->salvar('parabens', ['ligado' => true, 'assunto' => 'x', 'corpo' => '<p>x</p>']);
        $this->travelTo('2026-06-10 12:00:00');
        $this->membro('Ana Lima', ['data_nascimento' => '1990-06-10', 'email' => 'ana@exemplo.com']);

        $this->artisan('ibpaz:parabenizar-aniversariantes');

        $this->assertSame(0, WhatsAppMensagem::count());
    }

    public function test_guardada_ha_mais_de_sete_dias_desiste(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $conexao = $this->conexao(['estado' => EstadoConexao::DESCONECTADO]);
        $mensagem = $this->mensagemPendente($conexao, ['status' => 'aguardando_conexao', 'agendada_para' => now()->subDays(8)]);

        $this->artisan('ibpaz:verificar-whatsapp')->assertSuccessful();

        $this->assertSame('falhou', $mensagem->fresh()->status);
        $this->assertNull($mensagem->fresh()->texto);
    }

    public function test_anonimizar_limpa_o_telefone(): void
    {
        $membro = $this->membro();
        $mensagem = $this->mensagemPendente($this->conexao(), ['membro_id' => $membro->id, 'status' => 'enviada']);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true]);

        $this->assertNull($mensagem->fresh()->telefone);
    }
}
