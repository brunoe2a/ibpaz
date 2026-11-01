<?php

namespace Tests\Feature\Comunicacao;

use App\Enums\FormaEntrada;
use App\Enums\StatusCampanha;
use App\Enums\StatusInscricao;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Jobs\EnviarEmailDaCampanha;
use App\Jobs\ProcessarCampanha;
use App\Mail\CampanhaEmail;
use App\Mail\LembreteEmail;
use App\Mail\ParabensEmail;
use App\Models\Campanha;
use App\Models\CampanhaDestinatario;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\DepartamentoLider;
use App\Models\DepartamentoParticipante;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Models\Recado;
use App\Models\User;
use App\Models\Visitante;
use App\Services\ConfiguracaoDeComunicacao;
use App\Services\DispararLembretes;
use App\Services\PublicoDaComunicacao;
use App\Services\WhatsApp\EnfileirarWhatsApp;
use App\Support\Permissoes;
use App\Support\TextoRico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ComunicacaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
    }

    private function membro(string $nome, array $atributos = []): Membro
    {
        $membro = Membro::create([
            'congregacao_id' => $this->sede->id,
            'nome' => $nome,
            'email' => strtolower(explode(' ', $nome)[0]).'@exemplo.com',
            'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial,
            ...$atributos,
        ]);

        if (isset($atributos['email_optout_em'])) {
            $membro->forceFill(['email_optout_em' => $atributos['email_optout_em']])->save();
        }

        return $membro;
    }

    private function campanha(User $autor, array $atributos = []): Campanha
    {
        return Campanha::create([
            'congregacao_id' => $this->sede->id,
            'assunto' => 'Culto especial',
            'corpo' => '<p>Olá, {primeiro_nome}!</p>',
            'publico' => ['incluir_membros' => true],
            'status' => StatusCampanha::Agendada,
            'criado_por' => $autor->id,
            'enviado_por' => $autor->id,
            ...$atributos,
        ]);
    }

    public function test_campanha_alcanca_quem_tem_email_e_registra_quem_ficou_de_fora(): void
    {
        Mail::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->membro('Ana Lima');
        $this->membro('Sem Email', ['email' => null]);
        $this->membro('Saiu Lista', ['email_optout_em' => now()]);
        $this->membro('Desligado Silva', ['status' => StatusMembro::Desligado]);

        $campanha = $this->campanha($secretaria);
        (new ProcessarCampanha($campanha->id))->handle(app(PublicoDaComunicacao::class), app(EnfileirarWhatsApp::class));

        Mail::assertSent(CampanhaEmail::class, 1);
        Mail::assertSent(CampanhaEmail::class, fn (CampanhaEmail $email) => $email->hasTo('ana@exemplo.com'));

        $this->assertSame(1, $campanha->destinatarios()->where('status', 'enviado')->count());
        $this->assertSame(1, $campanha->destinatarios()->where('motivo', 'sem_contato')->count());
        $this->assertSame(1, $campanha->destinatarios()->where('motivo', 'optout')->count());
        $this->assertSame(3, $campanha->destinatarios()->count());
        $this->assertSame(StatusCampanha::Concluida, $campanha->fresh()->status);
    }

    public function test_rodar_a_campanha_de_novo_nao_reenvia(): void
    {
        Mail::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->membro('Ana Lima');
        $campanha = $this->campanha($secretaria);

        $publico = app(PublicoDaComunicacao::class);
        $envio = app(EnfileirarWhatsApp::class);
        (new ProcessarCampanha($campanha->id))->handle($publico, $envio);
        $campanha->update(['status' => StatusCampanha::Enviando]);
        (new ProcessarCampanha($campanha->id))->handle($publico, $envio);

        Mail::assertSent(CampanhaEmail::class, 1);
        $this->assertSame(1, $campanha->destinatarios()->count());
    }

    public function test_campanha_interrompida_nao_envia_o_que_faltava(): void
    {
        Mail::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $campanha = $this->campanha($secretaria, ['status' => StatusCampanha::Cancelada]);
        $linha = CampanhaDestinatario::create([
            'campanha_id' => $campanha->id, 'nome' => 'Ana', 'endereco' => 'ana@exemplo.com', 'status' => 'pendente',
        ]);

        (new EnviarEmailDaCampanha($linha->id))->handle();

        Mail::assertNothingSent();
        $this->assertSame('ignorado', $linha->fresh()->status);
    }

    public function test_falha_de_envio_fica_registrada(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP fora do ar'));
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $campanha = $this->campanha($secretaria, ['status' => StatusCampanha::Enviando]);
        $linha = CampanhaDestinatario::create([
            'campanha_id' => $campanha->id, 'nome' => 'Ana', 'endereco' => 'ana@exemplo.com', 'status' => 'pendente',
        ]);

        (new EnviarEmailDaCampanha($linha->id))->handle();

        $this->assertSame('falhou', $linha->fresh()->status);
        $this->assertStringContainsString('SMTP', $linha->fresh()->erro);
    }

    public function test_disparar_pede_a_permissao_e_vai_para_a_fila_propria(): void
    {
        Queue::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $recepcao = $this->usuarioComPapel(Permissoes::PAPEL_RECEPCAO);
        $campanha = $this->campanha($secretaria, ['status' => StatusCampanha::Rascunho]);

        $this->actingAs($recepcao)->post(route('campanhas.disparar', $campanha))->assertForbidden();
        $this->actingAs($secretaria)->post(route('campanhas.disparar', $campanha))->assertRedirect();

        Queue::assertPushedOn('comunicacao', ProcessarCampanha::class);
        $this->assertSame($secretaria->id, $campanha->fresh()->enviado_por);
    }

    public function test_agendada_so_inicia_quando_chega_a_hora(): void
    {
        Queue::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->campanha($secretaria, ['agendada_para' => now()->addHour()]);

        $this->artisan('ibpaz:disparar-lembretes')->assertSuccessful();
        Queue::assertNotPushed(ProcessarCampanha::class);

        $this->travel(2)->hours();
        $this->artisan('ibpaz:disparar-lembretes')->assertSuccessful();
        Queue::assertPushed(ProcessarCampanha::class);
    }

    public function test_html_malicioso_e_neutralizado_ao_gravar(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)->post(route('campanhas.store'), [
            'canal' => 'email',
            'assunto' => 'Teste',
            'corpo' => '<p onclick="roubar()">Oi</p><script>alert(1)</script><img src="data:image/png;base64,AAAA"><a href="javascript:alert(1)">x</a>',
            'publico' => ['incluir_membros' => true],
        ])->assertRedirect();

        $corpo = Campanha::first()->corpo;

        $this->assertStringContainsString('Oi', $corpo);
        $this->assertStringNotContainsString('<script', $corpo);
        $this->assertStringNotContainsString('onclick', $corpo);
        $this->assertStringNotContainsString('data:image', $corpo);
        $this->assertStringNotContainsString('javascript:', $corpo);
    }

    public function test_recado_tambem_e_sanitizado_e_editor_vazio_nao_passa(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)->post(route('recados.store'), [
            'titulo' => 'Vazio', 'corpo' => '<p><br></p>', 'inicio_em' => now()->toDateString(),
        ])->assertSessionHasErrors('corpo');

        $this->actingAs($secretaria)->post(route('recados.store'), [
            'titulo' => 'Aviso', 'corpo' => '<p>Oi</p><iframe src="https://mal.test"></iframe>',
            'inicio_em' => now()->toDateString(),
        ]);

        $this->assertStringNotContainsString('iframe', Recado::first()->corpo);
    }

    public function test_variavel_preenchida_com_escape(): void
    {
        $html = TextoRico::preencher('<p>{nome}</p>', '<script>x</script>', null);

        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_publico_nao_passa_da_congregacao_do_usuario(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $this->membro('Ana Sede');
        $this->membro('Bia Filial', ['congregacao_id' => $this->filial->id]);

        $nomes = app(PublicoDaComunicacao::class)
            ->resolver(['congregacao_id' => $this->sede->id], $usuario)
            ->pluck('nome')
            ->all();

        $this->assertSame(['Bia Filial'], $nomes);
    }

    public function test_lider_so_alcanca_o_proprio_departamento(): void
    {
        $lider = $this->membro('Lia Lider');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['membro_id' => $lider->id]);
        $dele = Departamento::create(['nome' => 'Coral', 'congregacao_id' => $this->sede->id, 'ativo' => true]);
        $outro = Departamento::create(['nome' => 'Mídia', 'congregacao_id' => $this->sede->id, 'ativo' => true]);
        DepartamentoLider::create(['departamento_id' => $dele->id, 'membro_id' => $lider->id]);

        $doCoral = $this->membro('Caio Coral');
        $daMidia = $this->membro('Mia Midia');
        DepartamentoParticipante::create(['departamento_id' => $dele->id, 'membro_id' => $doCoral->id, 'data_entrada' => '2026-01-01']);
        DepartamentoParticipante::create(['departamento_id' => $outro->id, 'membro_id' => $daMidia->id, 'data_entrada' => '2026-01-01']);

        $publico = app(PublicoDaComunicacao::class);

        $this->assertSame(['Caio Coral'], $publico->resolver([], $usuario)->pluck('nome')->all());
        $this->assertSame(['Caio Coral'], $publico->resolver(['departamento_ids' => [$dele->id, $outro->id]], $usuario)->pluck('nome')->all());
        $this->assertSame([], $publico->resolver(['departamento_ids' => [$outro->id]], $usuario)->pluck('nome')->all());
    }

    public function test_visitante_entra_so_se_pedido_e_se_aceitou_contato(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        Visitante::create(['congregacao_id' => $this->sede->id, 'nome' => 'Aceitou', 'aceita_contato' => true]);
        Visitante::create(['congregacao_id' => $this->sede->id, 'nome' => 'Recusou', 'aceita_contato' => false]);

        $publico = app(PublicoDaComunicacao::class);

        $this->assertSame([], $publico->resolver([], $secretaria)->pluck('nome')->all());
        $this->assertSame(['Aceitou'], $publico->resolver(['incluir_visitantes' => true], $secretaria)->pluck('nome')->all());
    }

    public function test_link_de_descadastro_exige_assinatura_e_pede_um_clique(): void
    {
        $membro = $this->membro('Ana Lima');
        $link = URL::signedRoute('descadastro.mostrar', ['tipo' => 'membro', 'id' => $membro->id]);

        $this->get(route('descadastro.mostrar', ['tipo' => 'membro', 'id' => $membro->id]))->assertForbidden();

        $this->get($link)->assertOk();
        $this->assertNull($membro->fresh()->email_optout_em);

        $this->post(URL::signedRoute('descadastro.confirmar', ['tipo' => 'membro', 'id' => $membro->id]))->assertRedirect();
        $this->assertNotNull($membro->fresh()->email_optout_em);
    }

    public function test_email_leva_cabecalho_de_descadastro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = $this->membro('Ana Lima');
        $campanha = $this->campanha($secretaria);
        $linha = CampanhaDestinatario::create([
            'campanha_id' => $campanha->id, 'membro_id' => $membro->id, 'nome' => 'Ana Lima', 'status' => 'pendente',
        ]);

        $email = new CampanhaEmail($linha);

        $this->assertArrayHasKey('List-Unsubscribe', $email->headers()->text);
        $email->assertSeeInHtml('Olá, Ana!', false);
        $email->assertSeeInHtml('descadastro/membro', false);
    }

    public function test_portal_grava_preferencias_da_propria_ficha(): void
    {
        $membro = $this->membro('Ana Lima');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);

        $this->actingAs($usuario)->put(route('portal.comunicacoes'), ['email' => false, 'whatsapp' => true])->assertRedirect();

        $this->assertNotNull($membro->fresh()->email_optout_em);
        $this->assertNull($membro->fresh()->whatsapp_optout_em);
    }

    public function test_recado_aparece_no_portal_e_conta_no_sino_ate_ler(): void
    {
        $membro = $this->membro('Ana Lima');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        Recado::create(['titulo' => 'Geral', 'corpo' => '<p>Oi</p>', 'inicio_em' => now()->subDay()]);
        Recado::create(['titulo' => 'Outra', 'corpo' => '<p>Oi</p>', 'inicio_em' => now()->subDay(), 'congregacao_id' => $this->filial->id]);
        Recado::create(['titulo' => 'Expirado', 'corpo' => '<p>Oi</p>', 'inicio_em' => now()->subDays(9), 'fim_em' => now()->subDay()]);

        $this->actingAs($usuario)->get(route('portal.index'))->assertInertia(fn ($pagina) => $pagina
            ->has('recados', 1)
            ->where('recados.0.titulo', 'Geral')
            ->where('avisos_nao_lidos', 1));

        $this->actingAs($usuario)->get(route('avisos.index'))->assertOk();

        $this->actingAs($usuario)->get(route('portal.index'))
            ->assertInertia(fn ($pagina) => $pagina->where('avisos_nao_lidos', 0));
    }

    public function test_recado_de_departamento_so_para_quem_participa(): void
    {
        $dentro = $this->membro('Ana Dentro');
        $fora = $this->membro('Bia Fora');
        $coral = Departamento::create(['nome' => 'Coral', 'congregacao_id' => $this->sede->id, 'ativo' => true]);
        DepartamentoParticipante::create(['departamento_id' => $coral->id, 'membro_id' => $dentro->id, 'data_entrada' => '2026-01-01']);
        Recado::create(['titulo' => 'Ensaio', 'corpo' => '<p>Oi</p>', 'inicio_em' => now()->subDay(), 'publico' => ['departamento_ids' => [$coral->id]]]);

        $usuarioDentro = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $dentro->id]);
        $usuarioFora = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $fora->id]);

        $this->assertSame(1, Recado::query()->noAr()->paraUsuario($usuarioDentro)->count());
        $this->assertSame(0, Recado::query()->noAr()->paraUsuario($usuarioFora)->count());
    }

    public function test_lembrete_nao_duplica_quando_o_motor_roda_de_novo(): void
    {
        $membro = $this->membro('Ana Lima');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        $evento = Evento::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Retiro',
            'data_inicio' => now('America/Cuiaba')->addDays(2)->toDateString(),
            'data_fim' => now('America/Cuiaba')->addDays(3)->toDateString(),
        ]);
        EventoInscricao::create([
            'evento_id' => $evento->id, 'membro_id' => $membro->id,
            'data_inscricao' => now()->toDateString(), 'status' => StatusInscricao::Confirmada,
        ]);

        $motor = app(DispararLembretes::class);

        $this->assertSame(1, $motor->executar());
        $this->assertSame(0, $motor->executar());
        $this->assertSame(1, $usuario->notifications()->count());
    }

    public function test_lembrete_por_email_alcanca_quem_nao_tem_conta(): void
    {
        Mail::fake();
        app(ConfiguracaoDeComunicacao::class)->salvar('lembretes', [
            'evento' => ['ligado' => true, 'antecedencia' => 2, 'canais' => ['email']],
        ]);
        $evento = Evento::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Retiro',
            'data_inicio' => now('America/Cuiaba')->addDays(2)->toDateString(),
            'data_fim' => now('America/Cuiaba')->addDays(3)->toDateString(),
        ]);
        EventoInscricao::create([
            'evento_id' => $evento->id, 'nome_visitante' => 'Paulo', 'email' => 'paulo@exemplo.com',
            'data_inscricao' => now()->toDateString(), 'status' => StatusInscricao::Confirmada,
        ]);

        app(DispararLembretes::class)->executar();

        Mail::assertQueued(LembreteEmail::class, fn (LembreteEmail $email) => $email->hasTo('paulo@exemplo.com'));
    }

    public function test_lembrete_desligado_nao_sai(): void
    {
        app(ConfiguracaoDeComunicacao::class)->salvar('lembretes', [
            'visitante' => ['ligado' => false, 'antecedencia' => 0, 'canais' => ['portal']],
        ]);
        $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        Visitante::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Rita',
            'primeira_visita_em' => now()->subDays(20)->toDateString(),
        ]);

        $this->assertSame(0, app(DispararLembretes::class)->executar());
    }

    private function ligarParabens(): void
    {
        app(ConfiguracaoDeComunicacao::class)->salvar('parabens', [
            'ligado' => true, 'assunto' => 'Parabéns, {primeiro_nome}', 'corpo' => '<p>Feliz dia!</p>',
        ]);
    }

    public function test_parabens_desligado_por_padrao(): void
    {
        Mail::fake();
        $this->travelTo('2026-06-10 12:00:00');
        $this->membro('Ana Lima', ['data_nascimento' => '1990-06-10']);

        $this->artisan('ibpaz:parabenizar-aniversariantes')->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_parabens_uma_vez_por_ano_e_so_para_quem_pode(): void
    {
        Mail::fake();
        $this->ligarParabens();
        $this->travelTo('2026-06-10 12:00:00');
        $this->membro('Ana Lima', ['data_nascimento' => '1990-06-10']);
        $this->membro('Bia Saiu', ['data_nascimento' => '1990-06-10', 'email_optout_em' => now()]);
        $this->membro('Caio Desligado', ['data_nascimento' => '1990-06-10', 'status' => StatusMembro::Desligado]);
        $this->membro('Dani Sem', ['data_nascimento' => '1990-06-10', 'email' => null]);
        $this->membro('Eva Outro', ['data_nascimento' => '1990-06-11']);

        $this->artisan('ibpaz:parabenizar-aniversariantes');
        $this->artisan('ibpaz:parabenizar-aniversariantes');

        Mail::assertQueued(ParabensEmail::class, 1);
        $this->assertSame(1, DB::table('parabens_enviados')->count());
    }

    public function test_parabens_usa_o_dia_de_cuiaba(): void
    {
        Mail::fake();
        $this->ligarParabens();
        // 02h em UTC ainda e o dia anterior em Cuiaba.
        $this->travelTo('2026-06-11 02:00:00');
        $this->membro('Ana Lima', ['data_nascimento' => '1990-06-10']);
        $this->membro('Bia Lima', ['data_nascimento' => '1990-06-11']);

        $this->artisan('ibpaz:parabenizar-aniversariantes');

        Mail::assertQueued(ParabensEmail::class, fn (ParabensEmail $email) => $email->hasTo('ana@exemplo.com'));
        Mail::assertQueued(ParabensEmail::class, 1);
    }

    public function test_nascido_em_29_de_fevereiro_comemora_dia_28(): void
    {
        Mail::fake();
        $this->ligarParabens();
        $this->travelTo('2027-02-28 15:00:00');
        $this->membro('Ana Lima', ['data_nascimento' => '2000-02-29']);

        $this->artisan('ibpaz:parabenizar-aniversariantes');

        Mail::assertQueued(ParabensEmail::class, 1);
    }

    public function test_imagem_do_editor_sobe_e_abre_sem_login(): void
    {
        Storage::fake(config('filesystems.default'));
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $resposta = $this->actingAs($secretaria)->post(route('comunicacao.imagens.store'), [
            'imagem' => UploadedFile::fake()->image('foto.png', 400, 300),
        ])->assertOk();

        auth()->logout();

        $this->get($resposta->json('url'))->assertOk();
    }

    public function test_arquivo_que_nao_e_imagem_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)
            ->postJson(route('comunicacao.imagens.store'), [
                'imagem' => UploadedFile::fake()->create('virus.php', 10, 'text/plain'),
            ])
            ->assertUnprocessable();
    }

    public function test_enviar_para_mim_manda_so_para_quem_clicou(): void
    {
        Mail::fake();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->membro('Ana Lima');
        $campanha = $this->campanha($secretaria, ['status' => StatusCampanha::Rascunho]);

        $this->actingAs($secretaria)->post(route('campanhas.teste', $campanha))->assertRedirect();

        Mail::assertSent(CampanhaEmail::class, 1);
        Mail::assertSent(CampanhaEmail::class, fn (CampanhaEmail $email) => $email->hasTo($secretaria->email));
        $this->assertSame(0, $campanha->destinatarios()->count());
    }

    public function test_quem_nao_pode_nao_entra_nas_telas(): void
    {
        $recepcao = $this->usuarioComPapel(Permissoes::PAPEL_RECEPCAO);

        $this->actingAs($recepcao)->get(route('campanhas.index'))->assertForbidden();
        $this->actingAs($recepcao)->get(route('comunicacao.configuracoes'))->assertForbidden();
    }

    public function test_campanha_de_outra_congregacao_nao_abre(): void
    {
        $sede = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $filial = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $campanha = $this->campanha($sede, ['status' => StatusCampanha::Rascunho]);

        $this->actingAs($filial)->get(route('campanhas.show', $campanha))->assertForbidden();
        $this->actingAs($filial)->post(route('campanhas.disparar', $campanha))->assertForbidden();
    }

    public function test_anonimizar_limpa_o_endereco_do_envio(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = $this->membro('Ana Lima');
        $campanha = $this->campanha($secretaria);
        $linha = CampanhaDestinatario::create([
            'campanha_id' => $campanha->id, 'membro_id' => $membro->id, 'nome' => 'Ana Lima',
            'endereco' => 'ana@exemplo.com', 'status' => 'enviado',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true]);

        $this->assertNull($linha->fresh()->endereco);
        $this->assertSame('Anonimizado', $linha->fresh()->nome);
    }
}
