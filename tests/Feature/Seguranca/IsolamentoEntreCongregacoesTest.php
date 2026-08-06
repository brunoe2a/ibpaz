<?php

namespace Tests\Feature\Seguranca;

use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Membro;
use App\Models\TurmaBatismo;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * O sistema promete que uma congregação não enxerga nem mexe na outra.
 *
 * As listagens já filtram e as rotas de detalhe já checam o vínculo, mas a
 * **escrita** também precisa checar: `exists:congregacoes,id` prova que a
 * congregação existe, não que quem envia o formulário pode escrever nela.
 * Estes testes atacam o sistema pelo corpo da requisição, ignorando a tela.
 */
class IsolamentoEntreCongregacoesTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_usuario_nao_cria_membro_em_outra_congregacao(): void
    {
        $minha = Congregacao::factory()->create();
        $outra = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $minha->id],
        );

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'congregacao_id' => $outra->id,
            'forma_entrada' => 'cadastro_inicial',
            'nome' => 'Invasor',
            'sexo' => 'M',
        ])->assertSessionHasErrors('congregacao_id');

        $this->assertNull(Membro::firstWhere('nome', 'Invasor'));
    }

    public function test_usuario_nao_cria_departamento_em_outra_congregacao(): void
    {
        $minha = Congregacao::factory()->create();
        $outra = Congregacao::factory()->create();

        $pastorDaFilial = $this->usuarioComPapel(
            Permissoes::PAPEL_PASTOR,
            ['congregacao_id' => $minha->id],
        );
        // Pastor vê todas por padrão; para este teste ele precisa estar preso.
        $pastorDaFilial->syncRoles([Permissoes::PAPEL_LIDER_DEPARTAMENTO]);
        $pastorDaFilial->givePermissionTo('departamentos.cadastrar');

        $this->actingAs($pastorDaFilial->fresh())->post(route('departamentos.store'), [
            'congregacao_id' => $outra->id,
            'nome' => 'Departamento Intruso',
        ])->assertSessionHasErrors('congregacao_id');

        $this->assertNull(Departamento::firstWhere('nome', 'Departamento Intruso'));
    }

    public function test_membro_de_outra_congregacao_nao_entra_no_departamento(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $departamentoDaSede = Departamento::factory()->create(['congregacao_id' => $sede->id]);
        $membroDaFilial = Membro::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($pastor)->post(
            route('departamentos.participantes.store', $departamentoDaSede),
            [
                'membro_id' => $membroDaFilial->id,
                'data_entrada' => now()->toDateString(),
            ],
        )->assertSessionHasErrors('membro_id');

        $this->assertSame(0, $departamentoDaSede->participantes()->count());
    }

    public function test_lider_de_outra_congregacao_nao_e_aceito_no_departamento(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $membroDaFilial = Membro::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($admin)->post(route('departamentos.store'), [
            'congregacao_id' => $sede->id,
            'nome' => 'Departamento da Sede',
            'lideres' => [['membro_id' => $membroDaFilial->id]],
        ])->assertSessionHasErrors('lideres.0.membro_id');
    }

    public function test_candidato_nao_entra_em_turma_de_outra_congregacao(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $turmaDaFilial = TurmaBatismo::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($secretaria)->post(route('batismo.store'), [
            'congregacao_id' => $sede->id,
            'turma_batismo_id' => $turmaDaFilial->id,
            'nome' => 'Candidato Confuso',
            'sexo' => 'F',
        ])->assertSessionHasErrors('turma_batismo_id');
    }

    public function test_administrador_continua_podendo_escrever_em_qualquer_congregacao(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::factory()->create();

        $this->actingAs($admin)->post(route('membros.store'), [
            'congregacao_id' => $filial->id,
            'forma_entrada' => 'cadastro_inicial',
            'nome' => 'Membro Da Filial',
            'sexo' => 'F',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNotNull(Membro::firstWhere('nome', 'Membro Da Filial'));
    }

    public function test_usuario_preso_a_congregacao_escreve_na_propria_normalmente(): void
    {
        $minha = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $minha->id],
        );

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'congregacao_id' => $minha->id,
            'forma_entrada' => 'cadastro_inicial',
            'nome' => 'Membro Da Casa',
            'sexo' => 'M',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNotNull(Membro::firstWhere('nome', 'Membro Da Casa'));
    }
}
