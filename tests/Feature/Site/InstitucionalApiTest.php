<?php

namespace Tests\Feature\Site;

use App\Models\Congregacao;
use App\Models\SiteBanner;
use App\Models\SiteConfiguracao;
use App\Models\SiteLider;
use App\Models\SiteToken;
use App\Services\ImagemDoSite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitucionalApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/site/v1';

    private string $token;

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        $this->token = SiteToken::gerar('Site de teste')['texto'];
        $this->sede = Congregacao::factory()->sede()->create([
            'endereco' => 'Rua das Flores, 100',
            'bairro' => 'Centro',
            'cidade' => 'Cuiabá',
            'estado' => 'MT',
            'cep' => '78000000',
            'telefone' => '6532221111',
            'email' => 'contato@ibpaz.test',
        ]);
    }

    private function imagem(): string
    {
        return (string) app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('i.jpg', 600, 300));
    }

    /** @param array<string, mixed> $atributos */
    private function banner(array $atributos = []): SiteBanner
    {
        return SiteBanner::query()->create([
            'congregacao_id' => $this->sede->id,
            'titulo' => 'Banner',
            'imagem' => $this->imagem(),
            ...$atributos,
        ]);
    }

    public function test_institucional_monta_contato_da_congregacao_e_textos_do_site(): void
    {
        SiteConfiguracao::query()->create([
            'congregacao_id' => $this->sede->id,
            'apresentacao' => '<p>Somos uma igreja.</p>',
            'missao' => 'Missão',
            'valores' => [['titulo' => 'Fé', 'texto' => 'Confiar.']],
            'notas' => [['titulo' => 'Aviso', 'texto' => 'Leia.']],
            'whatsapp' => '65999998888',
            'instagram_url' => 'https://instagram.com/ibpaz',
            'pix_tipo' => 'cnpj',
            'pix_chave' => '12345678000199',
            'pix_recebedor' => 'IBPaz',
            'cnpj' => '12345678000199',
            'pix_qr_imagem' => $this->imagem(),
            'pg_coordenacao_nome' => 'Maria',
            'pg_coordenacao_whatsapp' => '65988887777',
        ]);

        $this->withToken($this->token)->getJson(self::BASE.'/institucional')
            ->assertOk()
            ->assertJsonPath('data.congregacao.id', $this->sede->id)
            ->assertJsonPath('data.congregacao.tipo', 'sede')
            ->assertJsonPath('data.contato.telefone', '6532221111')
            ->assertJsonPath('data.contato.email', 'contato@ibpaz.test')
            ->assertJsonPath('data.contato.whatsapp', '65999998888')
            ->assertJsonPath('data.contato.endereco_completo', 'Rua das Flores, 100, Centro, Cuiabá - MT, CEP 78000-000')
            ->assertJsonPath('data.redes.instagram', 'https://instagram.com/ibpaz')
            ->assertJsonPath('data.redes.facebook', null)
            ->assertJsonPath('data.quem_somos.apresentacao', '<p>Somos uma igreja.</p>')
            ->assertJsonPath('data.quem_somos.valores.0.titulo', 'Fé')
            ->assertJsonPath('data.notas.0.titulo', 'Aviso')
            ->assertJsonPath('data.doacao.pix_chave', '12345678000199')
            ->assertJsonPath('data.doacao.contribuicao_online_url', route('contribuicao.formulario'))
            ->assertJsonPath('data.pequenos_grupos.coordenacao_nome', 'Maria')
            ->assertJsonPath('data.pequenos_grupos.coordenacao_whatsapp', '65988887777')
            ->assertJsonStructure(['data' => [
                'congregacao' => ['id', 'nome', 'tipo'],
                'contato' => ['endereco', 'bairro', 'cidade', 'estado', 'cep', 'endereco_completo', 'telefone', 'whatsapp', 'email', 'mapa_url', 'latitude', 'longitude'],
                'redes' => ['instagram', 'facebook', 'youtube', 'grupo_whatsapp'],
                'quem_somos' => ['apresentacao', 'missao', 'visao', 'valores'],
                'notas',
                'doacao' => ['pix_tipo', 'pix_chave', 'recebedor', 'cnpj', 'qr_code_url', 'contribuicao_online_url'],
                'pequenos_grupos' => ['coordenacao_nome', 'coordenacao_whatsapp', 'texto'],
            ]]);

        $qr = $this->withToken($this->token)->getJson(self::BASE.'/institucional')->json('data.doacao.qr_code_url');
        $this->assertStringStartsWith('http', (string) $qr);
        $this->assertStringContainsString('/api/site/v1/imagens/', (string) $qr);
    }

    public function test_institucional_sem_configuracao_devolve_campos_nulos_e_nao_500(): void
    {
        $this->withToken($this->token)->getJson(self::BASE.'/institucional')
            ->assertOk()
            ->assertJsonPath('data.contato.telefone', '6532221111')
            ->assertJsonPath('data.contato.whatsapp', null)
            ->assertJsonPath('data.quem_somos.apresentacao', null)
            ->assertJsonPath('data.quem_somos.valores', [])
            ->assertJsonPath('data.notas', [])
            ->assertJsonPath('data.doacao.qr_code_url', null)
            ->assertJsonPath('data.pequenos_grupos.texto', null);
    }

    public function test_contribuicao_online_url_so_na_sede(): void
    {
        $filial = Congregacao::factory()->create(['nome' => 'Filial Norte']);

        $this->withToken($this->token)->getJson(self::BASE.'/institucional')
            ->assertJsonPath('data.doacao.contribuicao_online_url', route('contribuicao.formulario'));

        $this->withToken($this->token)->getJson(self::BASE.'/institucional?congregacao='.$filial->id)
            ->assertOk()
            ->assertJsonPath('data.congregacao.id', $filial->id)
            ->assertJsonPath('data.doacao.contribuicao_online_url', null);
    }

    public function test_institucional_de_congregacao_inexistente_e_404(): void
    {
        $this->withToken($this->token)->getJson(self::BASE.'/institucional?congregacao=9999')->assertNotFound();
    }

    public function test_banner_fora_da_janela_ou_inativo_nao_aparece(): void
    {
        $this->banner(['titulo' => 'Vigente', 'inicio_em' => now()->subDay()->toDateString(), 'fim_em' => now()->addDay()->toDateString()]);
        $this->banner(['titulo' => 'Sem datas']);
        $this->banner(['titulo' => 'Expirado', 'fim_em' => now()->subDay()->toDateString()]);
        $this->banner(['titulo' => 'Futuro', 'inicio_em' => now()->addDay()->toDateString()]);
        $this->banner(['titulo' => 'Inativo', 'ativo' => false]);
        $outra = Congregacao::factory()->create();
        $this->banner(['titulo' => 'De outra congregação', 'congregacao_id' => $outra->id]);

        $titulos = collect($this->withToken($this->token)->getJson(self::BASE.'/banners')->assertOk()->json('data'))
            ->pluck('titulo')->sort()->values()->all();

        $this->assertSame(['Sem datas', 'Vigente'], $titulos);
    }

    public function test_banner_usa_o_dia_de_cuiaba_e_nao_o_de_utc(): void
    {
        // 02:30 UTC de 16/11 ainda e 22:30 de 15/11 em Cuiaba.
        $this->travelTo(CarbonImmutable::parse('2026-11-16 02:30:00', 'UTC'));
        $this->banner(['titulo' => 'Termina hoje em Cuiabá', 'fim_em' => '2026-11-15']);
        $this->banner(['titulo' => 'Começa amanhã em Cuiabá', 'inicio_em' => '2026-11-16']);

        $this->withToken($this->token)->getJson(self::BASE.'/banners')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.titulo', 'Termina hoje em Cuiabá');
    }

    public function test_banners_vem_em_ordem_e_com_imagem_url(): void
    {
        $this->banner(['titulo' => 'Segundo', 'ordem' => 2]);
        $this->banner(['titulo' => 'Primeiro', 'ordem' => 1, 'rotulo' => 'Novo', 'botao_texto' => 'Saiba mais', 'botao_url' => '/pgs']);

        $resposta = $this->withToken($this->token)->getJson(self::BASE.'/banners')
            ->assertOk()
            ->assertJsonPath('data.0.titulo', 'Primeiro')
            ->assertJsonPath('data.1.titulo', 'Segundo')
            ->assertJsonPath('data.0.botao_url', '/pgs')
            ->assertJsonStructure(['data' => [['id', 'rotulo', 'titulo', 'texto', 'botao_texto', 'botao_url', 'imagem_url', 'ordem']]]);

        $this->assertStringContainsString('/api/site/v1/imagens/', (string) $resposta->json('data.0.imagem_url'));
    }

    public function test_banner_com_imagem_apagada_do_disco_nao_quebra_a_lista(): void
    {
        $banner = $this->banner(['titulo' => 'Sem arquivo']);
        $this->banner(['titulo' => 'Normal']);
        Storage::delete(ImagemDoSite::caminho($banner->imagem));

        $this->withToken($this->token)->getJson(self::BASE.'/banners')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($this->token)->getJson(route('api.site.imagem', $banner->imagem, false))->assertNotFound();
    }

    public function test_lideranca_so_ativos_em_ordem_e_sem_membro_id(): void
    {
        $foto = $this->imagem();
        SiteLider::query()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Segundo', 'cargo' => 'Diácono', 'ordem' => 2]);
        SiteLider::query()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Primeiro', 'cargo' => 'Pastor', 'ordem' => 1, 'foto' => $foto, 'instagram' => 'primeiro']);
        SiteLider::query()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Inativo', 'cargo' => 'X', 'ativo' => false]);

        $this->withToken($this->token)->getJson(self::BASE.'/lideranca')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nome', 'Primeiro')
            ->assertJsonPath('data.0.instagram', 'primeiro')
            ->assertJsonPath('data.1.foto_url', null)
            ->assertJsonMissingPath('data.0.membro_id')
            ->assertJsonStructure(['data' => [['id', 'nome', 'cargo', 'descricao', 'foto_url', 'instagram', 'ordem']]]);
    }

    public function test_sem_token_as_tres_rotas_recusam(): void
    {
        $this->getJson(self::BASE.'/institucional')->assertUnauthorized();
        $this->getJson(self::BASE.'/banners')->assertUnauthorized();
        $this->getJson(self::BASE.'/lideranca')->assertUnauthorized();
    }
}
