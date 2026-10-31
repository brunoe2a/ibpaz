<?php

namespace Tests\Feature\Galeria;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusVinculoFoto;
use App\Models\Album;
use App\Models\AlbumFoto;
use App\Models\AlbumFotoMembro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\MembroRosto;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class ReconhecimentoFacialTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private User $secretaria;

    private Album $album;

    private AlbumFoto $foto;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));

        $this->sede = Congregacao::factory()->sede()->create();
        $this->secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $this->album = Album::query()->create(['congregacao_id' => $this->sede->id, 'titulo' => 'Culto']);
        $this->foto = AlbumFoto::query()->create([
            'album_id' => $this->album->id,
            'caminho' => 'a.jpg',
            'caminho_miniatura' => 'b.jpg',
            'largura' => 100,
            'altura' => 100,
            'bytes' => 1,
        ]);
    }

    /** Descritor com todos os números iguais: a distância entre dois é fácil de prever. */
    private function descritor(float $valor): array
    {
        return array_fill(0, 128, $valor);
    }

    /** Dois descritores `iguais` a `$valor` ficam a √128 × diferença: 0,0354 = 0,4. */
    private function membroComRosto(float $valor, array $atributos = []): Membro
    {
        $membro = Membro::factory()->create([
            'congregacao_id' => $this->sede->id,
            'consentimento_facial_em' => now(),
            ...$atributos,
        ]);

        MembroRosto::query()->create(['membro_id' => $membro->id, 'descritor' => $this->descritor($valor)]);

        return $membro;
    }

    private function analisar(array $descritor): TestResponse
    {
        return $this->actingAs($this->secretaria)->postJson(
            route('albuns.fotos.rostos', [$this->album, $this->foto]),
            ['rostos' => [[
                'descritor' => $descritor,
                'caixa' => ['x' => 0.1, 'y' => 0.2, 'largura' => 0.1, 'altura' => 0.1],
            ]]],
        );
    }

    public function test_rosto_parecido_vira_sugestao_e_nao_confirmacao(): void
    {
        $membro = $this->membroComRosto(0.1);

        $this->analisar($this->descritor(0.12))->assertOk()->assertJson(['sugestoes' => 1]);

        /** @var AlbumFotoMembro $vinculo */
        $vinculo = AlbumFotoMembro::query()->sole();

        $this->assertSame($membro->id, $vinculo->membro_id);
        $this->assertSame(StatusVinculoFoto::Sugerido, $vinculo->status);
        $this->assertSame(OrigemVinculoFoto::Facial, $vinculo->origem);
        $this->assertNotNull($this->foto->fresh()?->analisada_em);
    }

    public function test_rosto_distante_nao_vira_sugestao(): void
    {
        $this->membroComRosto(0.1);

        $this->analisar($this->descritor(0.2))->assertOk()->assertJson(['sugestoes' => 0]);

        $this->assertDatabaseCount('album_foto_membros', 0);
    }

    public function test_quase_empate_entre_dois_membros_nao_vira_sugestao(): void
    {
        $this->membroComRosto(0.10);
        $this->membroComRosto(0.101);

        $this->analisar($this->descritor(0.1))->assertOk()->assertJson(['sugestoes' => 0]);
    }

    public function test_quem_nao_autorizou_fica_de_fora_mesmo_com_descritor_no_banco(): void
    {
        $this->membroComRosto(0.1, ['consentimento_facial_em' => null]);

        $this->analisar($this->descritor(0.1))->assertOk()->assertJson(['sugestoes' => 0]);
    }

    public function test_membro_de_outra_congregacao_nao_e_sugerido(): void
    {
        $this->membroComRosto(0.1, ['congregacao_id' => Congregacao::factory()->create()->id]);

        $this->analisar($this->descritor(0.1))->assertOk()->assertJson(['sugestoes' => 0]);
    }

    public function test_pessoa_recusada_nao_volta_como_sugestao(): void
    {
        $membro = $this->membroComRosto(0.1);

        AlbumFotoMembro::query()->create([
            'album_foto_id' => $this->foto->id,
            'membro_id' => $membro->id,
            'origem' => OrigemVinculoFoto::Facial,
            'status' => StatusVinculoFoto::Recusado,
        ]);

        $this->analisar($this->descritor(0.1))->assertOk()->assertJson(['sugestoes' => 0]);
    }

    public function test_rosto_de_quem_nao_foi_reconhecido_nao_e_guardado(): void
    {
        $this->analisar($this->descritor(0.3))->assertOk();

        $this->assertDatabaseCount('membro_rostos', 0);
        $this->assertDatabaseCount('album_foto_membros', 0);
    }

    public function test_descritor_fica_cifrado_no_banco(): void
    {
        $membro = $this->membroComRosto(0.1);

        $cru = (string) DB::table('membro_rostos')->where('membro_id', $membro->id)->value('descritor');

        $this->assertStringNotContainsString('0.1', $cru);
        $this->assertSame($this->descritor(0.1), $membro->rosto?->descritor);
    }

    public function test_descritor_de_tamanho_errado_e_recusado(): void
    {
        $this->analisar([0.1, 0.2])->assertUnprocessable();
    }

    public function test_guardar_rosto_exige_consentimento(): void
    {
        $membro = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'foto' => 'f.jpg']);

        $this->actingAs($this->secretaria)
            ->postJson(route('reconhecimento-facial.rosto', $membro), ['descritor' => $this->descritor(0.1)])
            ->assertForbidden();

        $this->assertDatabaseCount('membro_rostos', 0);
    }

    public function test_revogar_apaga_descritor_e_marcacoes_faciais_mas_mantem_a_manual(): void
    {
        $membro = $this->membroComRosto(0.1);
        $outraFoto = $this->foto->replicate();
        $outraFoto->save();

        AlbumFotoMembro::query()->create([
            'album_foto_id' => $this->foto->id, 'membro_id' => $membro->id,
            'origem' => OrigemVinculoFoto::Facial, 'status' => StatusVinculoFoto::Confirmado,
        ]);
        AlbumFotoMembro::query()->create([
            'album_foto_id' => $outraFoto->id, 'membro_id' => $membro->id,
            'origem' => OrigemVinculoFoto::Manual, 'status' => StatusVinculoFoto::Confirmado,
        ]);

        $this->actingAs($this->secretaria)
            ->post(route('membros.reconhecimento-facial', $membro), ['autorizado' => false])
            ->assertRedirect();

        $this->assertNull($membro->fresh()?->consentimento_facial_em);
        $this->assertDatabaseCount('membro_rostos', 0);
        $this->assertSame(OrigemVinculoFoto::Manual, AlbumFotoMembro::query()->sole()->origem);
    }

    public function test_trocar_a_foto_da_ficha_descarta_o_descritor(): void
    {
        $membro = $this->membroComRosto(0.1);

        $this->actingAs($this->secretaria)->put(route('membros.update', $membro), [
            ...$membro->only(['congregacao_id', 'nome', 'forma_entrada', 'cargo']),
            'forma_entrada' => $membro->forma_entrada->value,
            'pertence_pg' => false,
            'foto' => UploadedFile::fake()->image('nova.jpg', 100, 100),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('membro_rostos', 0);
    }

    public function test_anonimizar_apaga_rosto_marcacoes_e_acesso(): void
    {
        $membro = $this->membroComRosto(0.1);
        $usuario = User::factory()->create(['membro_id' => $membro->id, 'ativo' => true]);

        AlbumFotoMembro::query()->create([
            'album_foto_id' => $this->foto->id, 'membro_id' => $membro->id,
            'origem' => OrigemVinculoFoto::Manual, 'status' => StatusVinculoFoto::Confirmado,
        ]);

        Artisan::call('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true]);

        $this->assertDatabaseCount('membro_rostos', 0);
        $this->assertDatabaseCount('album_foto_membros', 0);
        $this->assertFalse((bool) $usuario->fresh()?->ativo);
        $this->assertNull($usuario->fresh()?->membro_id);
        $this->assertNull(Membro::withTrashed()->find($membro->id)?->consentimento_facial_em);
    }

    public function test_marcar_manualmente_recusa_membro_de_outra_congregacao(): void
    {
        $alheio = Membro::factory()->create(['congregacao_id' => Congregacao::factory()->create()->id]);

        $this->actingAs($this->secretaria)
            ->post(route('albuns.fotos.vinculos.store', [$this->album, $this->foto]), ['membro_id' => $alheio->id])
            ->assertSessionHasErrors('membro_id');
    }

    public function test_confirmar_todas_confirma_so_as_deste_album(): void
    {
        $membro = $this->membroComRosto(0.1);
        $outroAlbum = Album::query()->create(['congregacao_id' => $this->sede->id, 'titulo' => 'Outro']);
        $outraFoto = AlbumFoto::query()->create([
            'album_id' => $outroAlbum->id, 'caminho' => 'c.jpg', 'caminho_miniatura' => 'd.jpg',
            'largura' => 1, 'altura' => 1, 'bytes' => 1,
        ]);

        foreach ([$this->foto, $outraFoto] as $foto) {
            AlbumFotoMembro::query()->create([
                'album_foto_id' => $foto->id, 'membro_id' => $membro->id,
                'origem' => OrigemVinculoFoto::Facial, 'status' => StatusVinculoFoto::Sugerido,
            ]);
        }

        $this->actingAs($this->secretaria)
            ->post(route('albuns.sugestoes.confirmar', $this->album))
            ->assertRedirect();

        $this->assertSame(1, AlbumFotoMembro::query()->where('status', 'confirmado')->count());
        $this->assertSame(1, AlbumFotoMembro::query()->where('status', 'sugerido')->count());
    }
}
