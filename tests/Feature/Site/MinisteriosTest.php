<?php

namespace Tests\Feature\Site;

use App\Enums\StatusMembro;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\DepartamentoLider;
use App\Models\Membro;
use App\Models\SiteToken;
use App\Services\ImagemDoSite;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class MinisteriosTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const BASE = '/api/site/v1';

    private string $token;

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        $this->token = SiteToken::gerar('Site de teste')['texto'];
        $this->sede = Congregacao::factory()->sede()->create();
    }

    /** @param array<string, mixed> $atributos */
    private function departamento(array $atributos = []): Departamento
    {
        $departamento = Departamento::factory()->create([
            'congregacao_id' => $this->sede->id,
            'ativo' => true,
        ]);

        // Colunas do site nao sao fillable: a gravacao e sempre pela tela da vitrine.
        $departamento->forceFill(['exibir_no_site' => true, ...$atributos])->save();

        return $departamento->fresh();
    }

    public function test_so_departamento_ativo_marcado_para_o_site_aparece(): void
    {
        $this->departamento(['nome' => 'Louvor', 'site_ordem' => 2]);
        $this->departamento(['nome' => 'EBD', 'site_ordem' => 1, 'site_rotulo' => 'Ensino', 'site_publico' => 'Todas as idades', 'site_lema' => 'Crescer', 'site_horario' => 'Domingo 9h']);
        $this->departamento(['nome' => 'Escondido', 'exibir_no_site' => false]);
        $this->departamento(['nome' => 'Inativo', 'ativo' => false]);

        $resposta = $this->withToken($this->token)->getJson(self::BASE.'/ministerios')->assertOk();

        $resposta->assertJsonCount(2, 'data');
        $resposta->assertJsonPath('data.0.nome', 'EBD');
        $resposta->assertJsonPath('data.0.rotulo', 'Ensino');
        $resposta->assertJsonPath('data.0.publico', 'Todas as idades');
        $resposta->assertJsonPath('data.0.lema', 'Crescer');
        $resposta->assertJsonPath('data.0.horario', 'Domingo 9h');
        $resposta->assertJsonPath('data.0.ordem', 1);
        $resposta->assertJsonPath('data.1.nome', 'Louvor');
        $resposta->assertJsonStructure(['data' => [['id', 'nome', 'rotulo', 'publico', 'lema', 'descricao', 'horario', 'imagem_url', 'ordem', 'lideres']]]);
    }

    public function test_lider_sai_com_primeiro_e_ultimo_nome_e_cargo(): void
    {
        $departamento = $this->departamento();
        $membro = Membro::factory()->create([
            'congregacao_id' => $this->sede->id,
            'nome' => 'Marcelo Azevedo da Silva',
            'celular' => '65999990000',
        ]);
        DepartamentoLider::create([
            'departamento_id' => $departamento->id,
            'membro_id' => $membro->id,
            'cargo' => 'Líder',
        ]);

        $resposta = $this->withToken($this->token)->getJson(self::BASE.'/ministerios')->assertOk();

        $resposta->assertJsonPath('data.0.lideres', [['nome' => 'Marcelo Silva', 'cargo' => 'Líder']]);
        $this->assertStringNotContainsString('65999990000', (string) $resposta->getContent());
    }

    public function test_lider_com_membro_desligado_nao_aparece_e_excluido_nao_derruba(): void
    {
        $departamento = $this->departamento();
        $desligado = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Des Ligado', 'status' => StatusMembro::Desligado]);
        $excluido = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Ex Cluido', 'status' => StatusMembro::Ativo]);
        $ativo = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'At Ivo', 'status' => StatusMembro::Ativo]);
        foreach ([$desligado, $excluido, $ativo] as $m) {
            DepartamentoLider::create(['departamento_id' => $departamento->id, 'membro_id' => $m->id]);
        }
        DepartamentoLider::create(['departamento_id' => $departamento->id, 'lider_nome_livre' => 'Dubone']);
        $excluido->delete();

        $r = $this->withToken($this->token)->getJson(self::BASE.'/ministerios')->assertOk();

        $this->assertEqualsCanonicalizing(['At Ivo', 'Dubone'], collect($r->json('data.0.lideres'))->pluck('nome')->all());
    }

    public function test_lider_com_nome_livre_sai_como_digitado(): void
    {
        $departamento = $this->departamento();
        DepartamentoLider::create([
            'departamento_id' => $departamento->id,
            'lider_nome_livre' => 'Dubone',
        ]);

        $this->withToken($this->token)->getJson(self::BASE.'/ministerios')
            ->assertOk()
            ->assertJsonPath('data.0.lideres', [['nome' => 'Dubone', 'cargo' => null]]);
    }

    public function test_nome_livre_com_mais_de_uma_pessoa_sai_inteiro(): void
    {
        $departamento = $this->departamento();
        DepartamentoLider::create([
            'departamento_id' => $departamento->id,
            'lider_nome_livre' => 'Pastor Carlos e Ana Souza',
        ]);

        $this->withToken($this->token)->getJson(self::BASE.'/ministerios')
            ->assertOk()
            ->assertJsonPath('data.0.lideres.0.nome', 'Pastor Carlos e Ana Souza');
    }

    public function test_imagem_da_vitrine_vira_url_da_api(): void
    {
        $uuid = (string) app(ImagemDoSite::class)->guardar(UploadedFile::fake()->image('m.jpg', 600, 300));
        $this->departamento(['site_imagem' => $uuid]);

        $url = $this->withToken($this->token)->getJson(self::BASE.'/ministerios')->json('data.0.imagem_url');

        $this->assertStringContainsString($uuid, (string) $url);
    }

    public function test_nao_aparece_departamento_de_outra_congregacao(): void
    {
        $filial = Congregacao::factory()->create();
        $this->departamento(['nome' => 'Da sede']);
        $this->departamento(['nome' => 'Da filial', 'congregacao_id' => $filial->id]);

        $this->withToken($this->token)->getJson(self::BASE.'/ministerios')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nome', 'Da sede');

        $this->withToken($this->token)->getJson(self::BASE.'/ministerios?congregacao='.$filial->id)
            ->assertOk()
            ->assertJsonPath('data.0.nome', 'Da filial');
    }

    public function test_descricao_interna_nunca_sai_na_api(): void
    {
        $this->departamento([
            'descricao' => 'texto interno',
            'site_descricao' => 'texto público',
        ]);

        $resposta = $this->withToken($this->token)->getJson(self::BASE.'/ministerios')->assertOk();

        $resposta->assertJsonPath('data.0.descricao', 'texto público');
        $resposta->assertDontSee('texto interno');
    }

    public function test_ministerios_exige_token(): void
    {
        $this->getJson(self::BASE.'/ministerios')->assertUnauthorized();
    }

    public function test_secretaria_com_site_editar_atualiza_a_vitrine(): void
    {
        $departamento = $this->departamento(['exibir_no_site' => false]);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($secretaria)
            ->put(route('departamentos.site', $departamento), [
                'exibir_no_site' => true,
                'site_rotulo' => 'Louvor',
                'site_ordem' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $departamento->refresh();
        $this->assertTrue($departamento->exibir_no_site);
        $this->assertSame('Louvor', $departamento->site_rotulo);
        $this->assertSame(3, $departamento->site_ordem);
    }

    public function test_lider_do_departamento_sem_permissao_do_site_recebe_403(): void
    {
        $membro = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'email' => 'lider@ibpaz.test']);
        $departamento = $this->departamento(['exibir_no_site' => false]);
        DepartamentoLider::create(['departamento_id' => $departamento->id, 'membro_id' => $membro->id]);
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, [
            'congregacao_id' => $this->sede->id, 'email' => 'lider@ibpaz.test',
        ]);

        $this->actingAs($lider)
            ->put(route('departamentos.site', $departamento), ['exibir_no_site' => true])
            ->assertForbidden();

        $this->assertFalse($departamento->fresh()->exibir_no_site);
    }

    public function test_usuario_de_filial_nao_edita_vitrine_de_departamento_da_sede(): void
    {
        $filial = Congregacao::factory()->create();
        $departamento = $this->departamento(['exibir_no_site' => false]);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $filial->id]);

        $this->actingAs($secretaria)
            ->put(route('departamentos.site', $departamento), ['exibir_no_site' => true])
            ->assertForbidden();

        $this->assertFalse($departamento->fresh()->exibir_no_site);
    }

    public function test_cargo_e_gravado_no_lider_do_proprio_departamento(): void
    {
        $departamento = $this->departamento();
        $lider = DepartamentoLider::create(['departamento_id' => $departamento->id, 'lider_nome_livre' => 'Dubone']);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->put(route('departamentos.site', $departamento), [
                'exibir_no_site' => true,
                'lideres' => [['id' => $lider->id, 'cargo' => 'Ministro de louvor']],
            ])
            ->assertRedirect();

        $this->assertSame('Ministro de louvor', $lider->fresh()->cargo);
    }

    public function test_cargo_de_lider_de_outro_departamento_e_recusado(): void
    {
        $departamento = $this->departamento();
        $outro = $this->departamento(['nome' => 'Outro']);
        $alheio = DepartamentoLider::create(['departamento_id' => $outro->id, 'lider_nome_livre' => 'Fulano', 'cargo' => 'Original']);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->put(route('departamentos.site', $departamento), [
                'exibir_no_site' => true,
                'lideres' => [['id' => $alheio->id, 'cargo' => 'Invadido']],
            ])
            ->assertSessionHasErrors('lideres.0.id');

        $this->assertSame('Original', $alheio->fresh()->cargo);
    }

    public function test_imagem_e_trocada_e_removida(): void
    {
        $departamento = $this->departamento();
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->put(route('departamentos.site', $departamento), [
                'exibir_no_site' => true,
                'site_imagem' => UploadedFile::fake()->image('a.jpg', 800, 400),
            ])
            ->assertRedirect();

        $primeira = (string) $departamento->fresh()->site_imagem;
        $this->assertNotSame('', $primeira);
        Storage::disk(config('filesystems.default'))->assertExists(ImagemDoSite::caminho($primeira));

        $this->actingAs($pastor)
            ->put(route('departamentos.site', $departamento), [
                'exibir_no_site' => true,
                'remover_imagem' => true,
            ])
            ->assertRedirect();

        $this->assertNull($departamento->fresh()->site_imagem);
        Storage::disk(config('filesystems.default'))->assertMissing(ImagemDoSite::caminho($primeira));
    }

    public function test_editar_departamento_preserva_o_cargo_dos_lideres(): void
    {
        $departamento = $this->departamento();
        $membro = Membro::factory()->create(['congregacao_id' => $this->sede->id]);
        DepartamentoLider::create(['departamento_id' => $departamento->id, 'membro_id' => $membro->id, 'cargo' => 'Diretor']);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)->put(route('departamentos.update', $departamento), [
            'congregacao_id' => $this->sede->id,
            'nome' => 'Novo nome',
            'ativo' => true,
            'lideres' => [['membro_id' => $membro->id]],
        ])->assertRedirect();

        $this->assertSame('Diretor', $departamento->lideres()->first()->cargo);
    }

    public function test_alterar_vitrine_e_cargo_gera_trilha_de_auditoria(): void
    {
        $departamento = $this->departamento(['exibir_no_site' => false]);
        $lider = DepartamentoLider::create(['departamento_id' => $departamento->id, 'lider_nome_livre' => 'Dubone']);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        Activity::query()->delete();

        $this->actingAs($pastor)->put(route('departamentos.site', $departamento), [
            'exibir_no_site' => true,
            'site_lema' => 'Servir',
            'site_descricao' => 'Texto para o site',
            'lideres' => [['id' => $lider->id, 'cargo' => 'Ministro']],
        ])->assertRedirect();

        $registros = Activity::query()->where('log_name', 'departamento')->get();

        $vitrine = $registros->first(fn (Activity $a): bool => isset($a->attribute_changes['attributes']['site_lema']));
        $this->assertNotNull($vitrine);
        $this->assertTrue($vitrine->attribute_changes['attributes']['exibir_no_site']);
        $this->assertSame('Texto para o site', $vitrine->attribute_changes['attributes']['site_descricao']);
        $this->assertSame('Servir', $vitrine->attribute_changes['attributes']['site_lema']);

        $cargo = $registros->first(fn (Activity $a): bool => ($a->properties['attributes']['cargo'] ?? null) === 'Ministro');
        $this->assertNotNull($cargo);
        $this->assertSame($departamento->id, $cargo->subject_id);
        $this->assertSame($pastor->id, $cargo->causer_id);
    }
}
