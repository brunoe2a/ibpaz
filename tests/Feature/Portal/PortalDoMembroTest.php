<?php

namespace Tests\Feature\Portal;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusInscricao;
use App\Enums\StatusVinculoFoto;
use App\Models\Album;
use App\Models\AlbumFoto;
use App\Models\AlbumFotoMembro;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\DepartamentoLider;
use App\Models\DepartamentoParticipante;
use App\Models\EscalaRefeicao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Models\Programacao;
use App\Models\User;
use App\Services\AcessoAoPortal;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PortalDoMembroTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Membro $membro;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        $this->travelTo('2026-11-10 10:00:00');

        $this->sede = Congregacao::factory()->sede()->create();
        $this->membro = Membro::factory()->create([
            'congregacao_id' => $this->sede->id,
            'nome' => 'Maria da Paz',
            'email' => 'maria@exemplo.com',
            'data_nascimento' => '1990-05-05',
        ]);
        $this->usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, [
            'congregacao_id' => $this->sede->id,
            'membro_id' => $this->membro->id,
        ]);
    }

    private function foto(Membro $membro, StatusVinculoFoto $status): AlbumFoto
    {
        $disco = Storage::disk(config('filesystems.default'));
        $disco->put('a.jpg', 'x');
        $disco->put('b.jpg', 'y');

        $album = Album::query()->create(['congregacao_id' => $this->sede->id, 'titulo' => 'Culto '.uniqid()]);
        $foto = AlbumFoto::query()->create([
            'album_id' => $album->id, 'caminho' => 'a.jpg', 'caminho_miniatura' => 'b.jpg',
            'largura' => 1, 'altura' => 1, 'bytes' => 1,
        ]);

        AlbumFotoMembro::query()->create([
            'album_foto_id' => $foto->id, 'membro_id' => $membro->id,
            'origem' => OrigemVinculoFoto::Facial, 'status' => $status,
        ]);

        return $foto;
    }

    public function test_membro_vai_do_dashboard_para_o_portal(): void
    {
        $this->actingAs($this->usuario)->get(route('dashboard'))->assertRedirect(route('portal.index'));
    }

    public function test_quem_nao_tem_ficha_nao_entra_no_portal(): void
    {
        $administrador = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($administrador)->get(route('portal.index'))->assertForbidden();
    }

    public function test_membro_nao_alcanca_os_modulos_de_gestao(): void
    {
        $this->actingAs($this->usuario)->get(route('membros.index'))->assertForbidden();
        $this->actingAs($this->usuario)->get(route('albuns.index'))->assertForbidden();
    }

    public function test_portal_reune_a_vida_do_membro_e_nada_alem_dela(): void
    {
        $outro = Membro::factory()->create(['congregacao_id' => $this->sede->id]);

        $liderado = Departamento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Louvor']);
        $participa = Departamento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Jovens']);
        $alheio = Departamento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Alheio']);

        DepartamentoLider::query()->create(['departamento_id' => $liderado->id, 'membro_id' => $this->membro->id]);
        DepartamentoParticipante::query()->create([
            'departamento_id' => $participa->id, 'membro_id' => $this->membro->id, 'data_entrada' => '2026-01-01',
        ]);
        DepartamentoParticipante::query()->create([
            'departamento_id' => $alheio->id, 'membro_id' => $outro->id, 'data_entrada' => '2026-01-01',
        ]);

        $evento = Evento::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Retiro']);
        EventoInscricao::query()->create([
            'evento_id' => $evento->id, 'membro_id' => $this->membro->id,
            'data_inscricao' => '2026-11-01', 'valor_pago' => 0, 'status' => StatusInscricao::Confirmada,
        ]);

        Programacao::factory()->create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Ensaio', 'departamento_id' => $liderado->id,
            'data_inicio' => '2026-11-20', 'data_fim' => '2026-11-20',
        ]);
        Programacao::factory()->create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Reunião alheia', 'departamento_id' => $alheio->id,
            'data_inicio' => '2026-11-20', 'data_fim' => '2026-11-20',
        ]);

        EscalaRefeicao::factory()->create([
            'congregacao_id' => $this->sede->id, 'data' => '2026-11-15', 'departamento_id' => null,
            'membro_responsavel_id' => $this->membro->id,
        ]);
        EscalaRefeicao::factory()->create([
            'congregacao_id' => $this->sede->id, 'data' => '2026-11-22', 'departamento_id' => null,
            'membro_responsavel_id' => $outro->id,
        ]);

        $this->foto($this->membro, StatusVinculoFoto::Confirmado);

        $this->actingAs($this->usuario)->get(route('portal.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->component('Portal/Index', false)
                ->where('membro.nome', 'Maria da Paz')
                ->has('departamentos', 2)
                ->where('departamentos.0.nome', 'Jovens')
                ->where('departamentos.1.papel', 'Líder')
                ->has('compromissos', 1)
                ->where('compromissos.0.titulo', 'Ensaio')
                ->has('eventos', 1)
                ->where('eventos.0.nome', 'Retiro')
                ->has('escalas', 1)
                ->where('escalas.0.funcao', 'Responsável')
                ->has('fotos.data', 1));
    }

    public function test_portal_mostra_so_foto_confirmada(): void
    {
        $this->foto($this->membro, StatusVinculoFoto::Sugerido);
        $this->foto($this->membro, StatusVinculoFoto::Recusado);

        $this->actingAs($this->usuario)->get(route('portal.index'))
            ->assertInertia(fn (Assert $pagina) => $pagina->has('fotos.data', 0));
    }

    public function test_membro_so_abre_foto_em_que_esta_confirmado(): void
    {
        $outro = Membro::factory()->create(['congregacao_id' => $this->sede->id]);

        $minha = $this->foto($this->membro, StatusVinculoFoto::Confirmado);
        $sugerida = $this->foto($this->membro, StatusVinculoFoto::Sugerido);
        $alheia = $this->foto($outro, StatusVinculoFoto::Confirmado);

        $this->actingAs($this->usuario)->get(route('portal.fotos.arquivo', [$minha, 'grande']))->assertOk();
        $this->actingAs($this->usuario)->get(route('portal.fotos.arquivo', [$sugerida, 'grande']))->assertNotFound();
        $this->actingAs($this->usuario)->get(route('portal.fotos.arquivo', [$alheia, 'grande']))->assertNotFound();
    }

    public function test_nao_sou_eu_tira_a_foto_do_portal_e_impede_nova_sugestao(): void
    {
        $foto = $this->foto($this->membro, StatusVinculoFoto::Confirmado);

        $this->actingAs($this->usuario)->post(route('portal.fotos.nao-sou-eu', $foto))->assertRedirect();

        $this->assertSame(StatusVinculoFoto::Recusado, AlbumFotoMembro::query()->sole()->status);
    }

    public function test_adulto_autoriza_e_retira_o_reconhecimento_pelo_portal(): void
    {
        $this->actingAs($this->usuario)->put(route('portal.reconhecimento-facial'), ['autorizado' => true])->assertRedirect();
        $this->assertNotNull($this->membro->fresh()?->consentimento_facial_em);

        $this->actingAs($this->usuario)->put(route('portal.reconhecimento-facial'), ['autorizado' => false])->assertRedirect();
        $this->assertNull($this->membro->fresh()?->consentimento_facial_em);
    }

    public function test_menor_nao_autoriza_sozinho(): void
    {
        $this->membro->update(['data_nascimento' => '2015-01-01']);

        $this->actingAs($this->usuario)->put(route('portal.reconhecimento-facial'), ['autorizado' => true])->assertForbidden();
        $this->assertNull($this->membro->fresh()?->consentimento_facial_em);
    }

    public function test_sem_data_de_nascimento_conta_como_menor(): void
    {
        $this->membro->update(['data_nascimento' => null]);

        $this->actingAs($this->usuario)->put(route('portal.reconhecimento-facial'), ['autorizado' => true])->assertForbidden();
    }

    public function test_liberar_portal_cria_usuario_so_com_papel_membro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $novo = Membro::factory()->create([
            'congregacao_id' => $this->sede->id, 'email' => 'novo@exemplo.com',
        ]);

        $this->actingAs($secretaria)->post(route('membros.portal', $novo))->assertRedirect();

        /** @var User $usuario */
        $usuario = User::query()->where('email', 'novo@exemplo.com')->firstOrFail();

        $this->assertSame($novo->id, $usuario->membro_id);
        $this->assertSame(Permissoes::PAPEL_MEMBRO, $usuario->papel());
        $this->assertNotNull($usuario->email_verified_at);
        $this->assertSame([], $usuario->getAllPermissions()->pluck('name')->all());
    }

    public function test_conta_da_equipe_com_o_mesmo_email_so_ganha_o_vinculo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, [
            'congregacao_id' => $this->sede->id, 'email' => 'pastor@exemplo.com',
        ]);
        $senhaAntes = $secretaria->password;
        $ficha = Membro::factory()->create([
            'congregacao_id' => $this->sede->id, 'email' => 'pastor@exemplo.com',
        ]);

        $senha = app(AcessoAoPortal::class)->liberar($ficha, $secretaria);

        $this->assertNull($senha);
        $this->assertSame($ficha->id, $secretaria->fresh()?->membro_id);
        $this->assertSame($senhaAntes, $secretaria->fresh()?->password);
        $this->assertSame(Permissoes::PAPEL_SECRETARIA, $secretaria->fresh()?->papel());
    }

    public function test_liberar_de_novo_gera_outra_senha_so_para_quem_e_do_portal(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $this->usuario->update(['email' => 'maria@exemplo.com']);
        $senhaAntes = $this->usuario->fresh()?->password;

        $senha = app(AcessoAoPortal::class)->liberar($this->membro, $secretaria);

        $this->assertNotNull($senha);
        $this->assertNotSame($senhaAntes, $this->usuario->fresh()?->password);
    }

    public function test_ficha_sem_email_nao_libera_portal(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $semEmail = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'email' => null]);

        $this->actingAs($secretaria)->post(route('membros.portal', $semEmail))->assertRedirect();

        $this->assertSame(0, User::query()->where('membro_id', $semEmail->id)->count());
    }

    public function test_secretaria_nao_libera_portal_de_outra_congregacao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $alheio = Membro::factory()->create([
            'congregacao_id' => Congregacao::factory()->create()->id, 'email' => 'a@exemplo.com',
        ]);

        $this->actingAs($secretaria)->post(route('membros.portal', $alheio))->assertForbidden();
    }
}
