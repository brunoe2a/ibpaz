<?php

namespace Tests\Feature\Site;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\SiteBanner;
use App\Models\SiteConfiguracao;
use App\Models\SiteLider;
use App\Models\SiteToken;
use App\Models\User;
use App\Services\ImagemDoSite;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class GestaoDoSiteTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        $this->sede = Congregacao::factory()->sede()->create();
    }

    private function secretaria(?Congregacao $congregacao = null): User
    {
        return $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, [
            'congregacao_id' => ($congregacao ?? $this->sede)->id,
        ]);
    }

    /** Perfil que ve todas as congregacoes: o unico que cuida dos tokens. */
    private function administrador(): User
    {
        return $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR, ['congregacao_id' => $this->sede->id]);
    }

    /** @param array<string, mixed> $atributos */
    private function bannerDe(Congregacao $congregacao, array $atributos = []): SiteBanner
    {
        return SiteBanner::query()->create([
            'congregacao_id' => $congregacao->id,
            'titulo' => 'Culto de domingo',
            'imagem' => app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('b.jpg', 800, 400)),
            ...$atributos,
        ]);
    }

    public function test_secretaria_salva_configuracao_e_texto_rico_e_limpo(): void
    {
        $this->actingAs($this->secretaria())
            ->put(route('site.configuracao.update'), [
                'congregacao_id' => $this->sede->id,
                'apresentacao' => '<p>Oi</p><script>x</script>',
                'missao' => 'Pregar o evangelho',
                'valores' => [['titulo' => 'Fé', 'texto' => 'Confiar.']],
                'whatsapp' => '65999998888',
                'cnpj' => '12345678000199',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $configuracao = SiteConfiguracao::query()->where('congregacao_id', $this->sede->id)->firstOrFail();

        $this->assertSame('<p>Oi</p>', $configuracao->apresentacao);
        $this->assertSame('Pregar o evangelho', $configuracao->missao);
        $this->assertSame([['titulo' => 'Fé', 'texto' => 'Confiar.']], $configuracao->valores);
    }

    public function test_guarda_o_qr_do_pix_e_troca_apagando_o_anterior(): void
    {
        $usuario = $this->secretaria();

        $this->actingAs($usuario)->put(route('site.configuracao.update'), [
            'congregacao_id' => $this->sede->id,
            'pix_qr_imagem' => UploadedFile::fake()->image('qr.png', 300, 300),
        ])->assertSessionHasNoErrors();

        $primeiro = SiteConfiguracao::query()->firstOrFail()->pix_qr_imagem;
        $this->assertNotNull($primeiro);
        Storage::assertExists(ImagemDoSite::caminho($primeiro));

        $this->actingAs($usuario)->put(route('site.configuracao.update'), [
            'congregacao_id' => $this->sede->id,
            'pix_qr_imagem' => UploadedFile::fake()->image('qr2.png', 300, 300),
        ])->assertSessionHasNoErrors();

        Storage::assertMissing(ImagemDoSite::caminho($primeiro));
    }

    public function test_sem_permissao_site_recebe_403(): void
    {
        $membro = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($membro)->get(route('site.configuracao.edit'))->assertForbidden();
        $this->actingAs($membro)->get(route('site.banners.index'))->assertForbidden();
        $this->actingAs($membro)->get(route('site.lideranca.index'))->assertForbidden();
        $this->actingAs($membro)->put(route('site.configuracao.update'), [
            'congregacao_id' => $this->sede->id,
        ])->assertForbidden();
        $this->actingAs($membro)->post(route('site.tokens.store'), ['nome' => 'Site'])->assertForbidden();
    }

    public function test_telas_de_gestao_abrem_para_a_secretaria(): void
    {
        $this->bannerDe($this->sede);
        $usuario = $this->secretaria();

        $this->actingAs($usuario)->get(route('site.configuracao.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Site/Configuracao')
                ->where('congregacao_id', $this->sede->id));
        $this->actingAs($usuario)->get(route('site.banners.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Site/Banners')->has('banners', 1));
        $this->actingAs($usuario)->get(route('site.lideranca.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Site/Lideranca'));
    }

    public function test_nao_edita_banner_de_congregacao_que_nao_alcanca(): void
    {
        $filial = Congregacao::factory()->create();
        $banner = $this->bannerDe($this->sede);

        $this->actingAs($this->secretaria($filial))
            ->put(route('site.banners.update', $banner), ['titulo' => 'Invadido'])
            ->assertForbidden();

        $this->actingAs($this->secretaria($filial))
            ->delete(route('site.banners.destroy', $banner))
            ->assertForbidden();

        $this->assertSame('Culto de domingo', $banner->fresh()->titulo);
    }

    public function test_nao_cadastra_banner_em_congregacao_que_nao_alcanca(): void
    {
        $filial = Congregacao::factory()->create();

        $this->actingAs($this->secretaria($filial))
            ->post(route('site.banners.store'), [
                'congregacao_id' => $this->sede->id,
                'titulo' => 'Invadido',
                'imagem' => UploadedFile::fake()->image('b.jpg', 800, 400),
            ])
            ->assertSessionHasErrors('congregacao_id');

        $this->assertSame(0, SiteBanner::query()->count());
    }

    public function test_nao_edita_lider_de_congregacao_que_nao_alcanca(): void
    {
        $filial = Congregacao::factory()->create();
        $lider = SiteLider::query()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Fulano', 'cargo' => 'Pastor']);

        $this->actingAs($this->secretaria($filial))
            ->put(route('site.lideranca.update', $lider), ['nome' => 'X', 'cargo' => 'Y'])
            ->assertForbidden();
    }

    public function test_usuario_de_filial_nao_abre_as_telas_da_sede_pela_query(): void
    {
        $filial = Congregacao::factory()->create();
        $usuario = $this->secretaria($filial);

        $this->actingAs($usuario)->get(route('site.configuracao.edit', ['congregacao' => $this->sede->id]))->assertForbidden();
        $this->actingAs($usuario)->get(route('site.banners.index', ['congregacao' => $this->sede->id]))->assertForbidden();
        $this->actingAs($usuario)->get(route('site.lideranca.index', ['congregacao' => $this->sede->id]))->assertForbidden();
    }

    public function test_nao_exclui_lider_de_congregacao_que_nao_alcanca(): void
    {
        $filial = Congregacao::factory()->create();
        $lider = SiteLider::query()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Fulano', 'cargo' => 'Pastor']);

        $this->actingAs($this->secretaria($filial))
            ->delete(route('site.lideranca.destroy', $lider))
            ->assertForbidden();

        $this->assertModelExists($lider);
    }

    public function test_cadastro_de_lider_com_membro_de_outra_congregacao_e_recusado(): void
    {
        $filial = Congregacao::factory()->create();
        $deOutra = Membro::create([
            'congregacao_id' => $filial->id, 'nome' => 'Beltrano da Filial',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);

        $this->actingAs($this->secretaria())
            ->postJson(route('site.lideranca.store'), [
                'congregacao_id' => $this->sede->id,
                'membro_id' => $deOutra->id,
                'nome' => 'Beltrano',
                'cargo' => 'Diácono',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('membro_id');

        $this->assertSame(0, SiteLider::query()->count());
    }

    public function test_anonimizar_o_membro_apaga_o_log_do_lider_do_site(): void
    {
        $membro = Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Fulano Quintanilha',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);

        // Pela tela, para o log nascer como nasce em producao. O nome do lider e uma
        // variante que a varredura pelo nome da ficha nao acharia.
        $this->actingAs($this->secretaria())->post(route('site.lideranca.store'), [
            'congregacao_id' => $this->sede->id, 'membro_id' => $membro->id, 'nome' => 'Pr. Fulano',
            'cargo' => 'Pastor auxiliar', 'descricao' => 'Casado com a irmã Zenaide, serve no bairro Tijucal.',
            'instagram' => '@prfulano_tijucal',
        ])->assertSessionHasNoErrors();
        $lider = SiteLider::query()->firstOrFail();
        $this->actingAs($this->secretaria())->put(route('site.lideranca.update', $lider), [
            'nome' => 'Pr. Fulano Q.', 'cargo' => 'Pastor auxiliar', 'instagram' => 'prfulano_novo',
        ])->assertSessionHasNoErrors();
        $doLider = fn () => Activity::query()->where('subject_type', $lider->getMorphClass())->where('subject_id', $lider->id);
        $this->assertTrue($doLider()->exists());

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])->assertSuccessful();

        $this->assertFalse($doLider()->exists());
        foreach (['Pr. Fulano', 'Zenaide', 'Tijucal', 'prfulano'] as $trecho) {
            $this->assertFalse(
                Activity::query()->where(fn ($q) => $q->where('attribute_changes', 'like', "%{$trecho}%")->orWhere('properties', 'like', "%{$trecho}%"))->exists(),
                "Ainda ha '{$trecho}' no activity_log.",
            );
        }
    }

    public function test_instagram_do_lider_cabe_na_coluna(): void
    {
        $usuario = $this->secretaria();

        // 31 caracteres: passa do limite do Instagram (30).
        $this->actingAs($usuario)->post(route('site.lideranca.store'), [
            'congregacao_id' => $this->sede->id, 'nome' => 'Fulano', 'cargo' => 'Pastor',
            'instagram' => '@'.str_repeat('a', 31),
        ])->assertSessionHasErrors('instagram');

        // 30 caracteres com o `@` na frente: o `@` nao conta.
        $this->actingAs($usuario)->post(route('site.lideranca.store'), [
            'congregacao_id' => $this->sede->id, 'nome' => 'Fulano', 'cargo' => 'Pastor',
            'instagram' => '@'.str_repeat('b', 30),
        ])->assertSessionHasNoErrors();

        $this->assertSame(str_repeat('b', 30), SiteLider::query()->firstOrFail()->instagram);
    }

    public function test_cadastra_banner_com_imagem_obrigatoria(): void
    {
        $usuario = $this->secretaria();

        $this->actingAs($usuario)->post(route('site.banners.store'), [
            'congregacao_id' => $this->sede->id,
            'titulo' => 'Sem imagem',
        ])->assertSessionHasErrors('imagem');

        $this->actingAs($usuario)->post(route('site.banners.store'), [
            'congregacao_id' => $this->sede->id,
            'titulo' => 'Com imagem',
            'botao_url' => '/pgs',
            'imagem' => UploadedFile::fake()->image('b.jpg', 3000, 1000),
        ])->assertSessionHasNoErrors();

        $banner = SiteBanner::query()->firstOrFail();
        Storage::assertExists(ImagemDoSite::caminho($banner->imagem));
    }

    public function test_trocar_imagem_do_banner_apaga_a_anterior(): void
    {
        $banner = $this->bannerDe($this->sede);
        $antiga = $banner->imagem;

        $this->actingAs($this->secretaria())
            ->put(route('site.banners.update', $banner), [
                'titulo' => 'Novo título',
                'imagem' => UploadedFile::fake()->image('nova.jpg', 800, 400),
            ])
            ->assertSessionHasNoErrors();

        $banner->refresh();
        $this->assertNotSame($antiga, $banner->imagem);
        Storage::assertMissing(ImagemDoSite::caminho($antiga));
        Storage::assertExists(ImagemDoSite::caminho($banner->imagem));
    }

    public function test_editar_banner_sem_imagem_nova_mantem_a_atual(): void
    {
        $banner = $this->bannerDe($this->sede);
        $atual = $banner->imagem;

        $this->actingAs($this->secretaria())
            ->put(route('site.banners.update', $banner), ['titulo' => 'Outro título'])
            ->assertSessionHasNoErrors();

        $this->assertSame($atual, $banner->fresh()->imagem);
        Storage::assertExists(ImagemDoSite::caminho($atual));
    }

    public function test_excluir_banner_apaga_a_imagem(): void
    {
        $banner = $this->bannerDe($this->sede);

        $this->actingAs($this->secretaria())
            ->delete(route('site.banners.destroy', $banner))
            ->assertRedirect();

        $this->assertModelMissing($banner);
        Storage::assertMissing(ImagemDoSite::caminho($banner->imagem));
    }

    public function test_excluir_lider_apaga_a_foto(): void
    {
        $foto = app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('f.jpg', 300, 300));
        $lider = SiteLider::query()->create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Fulano', 'cargo' => 'Pastor', 'foto' => $foto,
        ]);

        $this->actingAs($this->secretaria())
            ->delete(route('site.lideranca.destroy', $lider))
            ->assertRedirect();

        $this->assertModelMissing($lider);
        Storage::assertMissing(ImagemDoSite::caminho((string) $foto));
    }

    public function test_anonimizar_o_membro_tira_o_lider_do_ar_e_apaga_a_foto(): void
    {
        $membro = Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Zuleika Quintanilha',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
        $foto = app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('f.jpg', 300, 300));
        $lider = SiteLider::query()->create([
            'congregacao_id' => $this->sede->id, 'membro_id' => $membro->id, 'nome' => 'Zuleika Quintanilha',
            'cargo' => 'Diaconisa', 'descricao' => 'Zuleika serve há anos.', 'foto' => $foto, 'instagram' => 'zuleika',
        ]);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])->assertSuccessful();

        $lider->refresh();
        $this->assertSame('Anonimizado', $lider->nome);
        $this->assertNull($lider->foto);
        $this->assertNull($lider->descricao);
        $this->assertFalse($lider->ativo);
        Storage::assertMissing(ImagemDoSite::caminho((string) $foto));
    }

    public function test_cadastra_lider_com_foto_opcional(): void
    {
        $this->actingAs($this->secretaria())
            ->post(route('site.lideranca.store'), [
                'congregacao_id' => $this->sede->id,
                'nome' => 'Fulano de Tal',
                'cargo' => 'Pastor presidente',
                'instagram' => '@fulano',
                'foto' => UploadedFile::fake()->image('f.jpg', 400, 400),
            ])
            ->assertSessionHasNoErrors();

        $lider = SiteLider::query()->firstOrFail();
        $this->assertSame('fulano', $lider->instagram);
        Storage::assertExists(ImagemDoSite::caminho((string) $lider->foto));
    }

    public function test_valida_url_do_botao_e_whatsapp_so_digitos(): void
    {
        $usuario = $this->secretaria();
        $banner = $this->bannerDe($this->sede);

        $this->actingAs($usuario)
            ->put(route('site.banners.update', $banner), ['titulo' => 'X', 'botao_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('botao_url');

        $this->actingAs($usuario)
            ->put(route('site.banners.update', $banner), ['titulo' => 'X', 'botao_url' => '//evil.com'])
            ->assertSessionHasErrors('botao_url');

        $this->actingAs($usuario)
            ->put(route('site.banners.update', $banner), ['titulo' => 'X', 'botao_url' => '/pgs'])
            ->assertSessionHasNoErrors();

        $this->actingAs($usuario)
            ->put(route('site.configuracao.update'), [
                'congregacao_id' => $this->sede->id,
                'whatsapp' => '(65) 99999-8888',
                'cnpj' => '12.345.678/0001-99',
                'instagram_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors(['whatsapp', 'cnpj', 'instagram_url']);
    }

    public function test_limita_valores_e_notas(): void
    {
        $valores = array_fill(0, 13, ['titulo' => 'A', 'texto' => 'B']);

        $this->actingAs($this->secretaria())
            ->put(route('site.configuracao.update'), [
                'congregacao_id' => $this->sede->id,
                'valores' => $valores,
                'notas' => [['titulo' => '', 'texto' => 'sem título']],
            ])
            ->assertSessionHasErrors(['valores', 'notas.0.titulo']);
    }

    public function test_gera_token_pela_tela_e_mostra_o_texto_so_uma_vez(): void
    {
        $usuario = $this->administrador();

        $resposta = $this->actingAs($usuario)
            ->post(route('site.tokens.store'), ['nome' => 'Site institucional'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $resposta->assertInertiaFlash('token_gerado.nome', 'Site institucional');

        $token = SiteToken::query()->firstOrFail();
        $this->assertSame('Site institucional', $token->nome);
        $this->assertSame($usuario->id, $token->criado_por);

        $texto = (string) session('inertia.flash_data.token_gerado.texto');
        $this->assertSame(48, strlen($texto));
        $this->assertSame(hash('sha256', $texto), $token->token_hash);

        // A primeira leitura da tela entrega o texto; a segunda já não.
        $this->get(route('site.configuracao.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->hasFlash('token_gerado.texto', $texto));
        $this->get(route('site.configuracao.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->missingFlash('token_gerado'));
    }

    public function test_texto_do_token_nao_vai_para_o_log_de_atividades(): void
    {
        $resposta = $this->actingAs($this->administrador())
            ->post(route('site.tokens.store'), ['nome' => 'Site institucional']);

        $texto = (string) session('inertia.flash_data.token_gerado.texto');
        $this->assertNotSame('', $texto);

        foreach (Activity::query()->get() as $registro) {
            $this->assertStringNotContainsString($texto, json_encode($registro->toArray()) ?: '');
        }
    }

    public function test_secretaria_de_filial_nao_gera_nem_revoga_token_e_nao_ve_a_lista(): void
    {
        $filial = Congregacao::factory()->create();
        ['token' => $token] = SiteToken::gerar('Site da sede');
        $secretaria = $this->secretaria($filial);

        $this->actingAs($secretaria)->post(route('site.tokens.store'), ['nome' => 'Novo'])->assertForbidden();
        $this->actingAs($secretaria)->post(route('site.tokens.revogar', $token))->assertForbidden();

        $this->assertSame(1, SiteToken::query()->count());
        $this->assertNull($token->fresh()->revogado_em);

        $this->actingAs($secretaria)->get(route('site.configuracao.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('tokens', null)->where('podeGerenciarTokens', false));
    }

    public function test_perfil_que_ve_todas_as_congregacoes_ve_a_lista_e_gerencia_tokens(): void
    {
        SiteToken::gerar('Site da sede');

        $this->actingAs($this->administrador())->get(route('site.configuracao.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('podeGerenciarTokens', true)->has('tokens', 1));
    }

    public function test_tela_nunca_envia_o_hash_do_token(): void
    {
        SiteToken::gerar('Site institucional');

        $this->actingAs($this->administrador())->get(route('site.configuracao.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('tokens', 1, fn ($token) => $token
                    ->hasAll(['id', 'nome', 'created_at', 'ultimo_uso_em', 'revogado_em'])
                    ->missing('token_hash')));
    }

    public function test_revogar_token_corta_o_acesso_na_api(): void
    {
        ['token' => $token, 'texto' => $texto] = SiteToken::gerar('Site institucional');

        $this->withToken($texto)->getJson('/api/site/v1/congregacoes')->assertOk();

        $this->actingAs($this->administrador())
            ->post(route('site.tokens.revogar', $token))
            ->assertRedirect();

        $this->assertNotNull($token->fresh()->revogado_em);

        $this->withToken($texto)->getJson('/api/site/v1/congregacoes')->assertUnauthorized();
    }
}
