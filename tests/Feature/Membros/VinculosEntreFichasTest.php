<?php

namespace Tests\Feature\Membros;

use App\Enums\FormaEntrada;
use App\Enums\StatusCandidato;
use App\Enums\StatusMembro;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\TurmaBatismo;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * A mesma pessoa nos três módulos, sem digitar duas vezes.
 *
 * Membro, candidato ao batismo e transferência são fichas diferentes da mesma
 * gente. O que estes testes fixam é a fronteira: o que é vínculo (aponta) e o
 * que é cópia (duplicaria).
 */
class VinculosEntreFichasTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    // ------------------------------------------------ Cônjuge

    public function test_vincular_conjuge_reflete_nas_duas_fichas(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $ana = Membro::factory()->create(['congregacao_id' => $sede->id, 'nome' => 'Ana Prado']);
        $joao = Membro::factory()->create(['congregacao_id' => $sede->id, 'nome' => 'João Prado']);

        $this->actingAs($secretaria)
            ->put(route('membros.update', $ana), $this->fichaDe($ana, [
                'estado_civil' => 'casado',
                'conjuge_membro_id' => $joao->id,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($joao->id, $ana->fresh()?->conjuge_membro_id);
        // Casamento é simétrico: a ficha do João também aponta para a Ana.
        $this->assertSame($ana->id, $joao->fresh()?->conjuge_membro_id);
    }

    public function test_conjuge_digitado_vira_ficha_vinculada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $ana = Membro::factory()->create(['congregacao_id' => $sede->id, 'nome' => 'Ana Prado', 'sexo' => 'F']);

        $this->actingAs($secretaria)
            ->put(route('membros.update', $ana), $this->fichaDe($ana, [
                'estado_civil' => 'casado',
                'conjuge_nome' => 'João Prado',
                'conjuge_profissao' => 'Pedreiro',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $joao = Membro::query()->where('nome', 'João Prado')->firstOrFail();

        $this->assertSame($joao->id, $ana->fresh()?->conjuge_membro_id);
        $this->assertSame($ana->id, $joao->conjuge_membro_id);
        $this->assertSame($sede->id, $joao->congregacao_id);
        $this->assertSame('M', $joao->sexo?->value);
        $this->assertSame('Pedreiro', $joao->ocupacao_principal);
        $this->assertSame(1, $joao->historicoStatus()->count());
    }

    public function test_conjuge_marcado_como_nao_membro_fica_so_no_texto(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $ana = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_nome' => 'João de Fora',
            'conjuge_nao_membro' => true,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('João de Fora', $ana->fresh()?->conjuge_nome);
        $this->assertNull($ana->fresh()?->conjuge_membro_id);
        $this->assertSame(0, Membro::query()->where('nome', 'João de Fora')->count());
    }

    public function test_conjuge_digitado_que_ja_e_membro_vincula_sem_duplicar(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $ana = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $joao = Membro::factory()->create(['congregacao_id' => $sede->id, 'nome' => 'João Prado']);

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_nome' => 'João Prado',
        ]))->assertSessionHasNoErrors();

        $this->assertSame($joao->id, $ana->fresh()?->conjuge_membro_id);
        $this->assertSame(1, Membro::query()->where('nome', 'João Prado')->count());
    }

    public function test_salvar_ficha_antiga_nao_cria_conjuge_do_texto_que_ja_existia(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $ana = Membro::factory()->create([
            'congregacao_id' => $sede->id, 'estado_civil' => 'casado', 'conjuge_nome' => 'João Antigo',
        ]);

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_nome' => 'João Antigo',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($ana->fresh()?->conjuge_membro_id);
        $this->assertSame(0, Membro::query()->where('nome', 'João Antigo')->count());
    }

    public function test_filho_maior_com_cadastro_vira_ficha_vinculada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $ana = Membro::factory()->create(['congregacao_id' => $sede->id, 'nome' => 'Ana Prado', 'sexo' => 'F']);

        $filho = [
            'nome' => 'Lucas Prado',
            'data_nascimento' => '2005-03-10',
            'cadastro' => ['sexo' => 'M', 'celular' => '(65) 99999-1234', 'email' => 'lucas@example.com'],
        ];

        $this->actingAs($secretaria)
            ->put(route('membros.update', $ana), $this->fichaDe($ana, ['filhos' => [$filho]]))
            ->assertSessionHasNoErrors();

        $ficha = Membro::query()->where('nome', 'Lucas Prado')->firstOrFail();

        $this->assertSame($ficha->id, $ana->filhos()->first()?->filho_membro_id);
        $this->assertSame('65999991234', $ficha->celular);
        $this->assertSame('Ana Prado', $ficha->nome_mae);

        // Salvar de novo, com o vínculo que a tela devolve, não duplica.
        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, ['filhos' => [
            ['nome' => 'Lucas Prado', 'data_nascimento' => '2005-03-10', 'filho_membro_id' => $ficha->id],
        ]]))->assertSessionHasNoErrors();

        $this->assertSame(1, Membro::query()->where('nome', 'Lucas Prado')->count());
        $this->assertSame($ficha->id, $ana->filhos()->first()?->filho_membro_id);
    }

    public function test_quem_so_edita_nao_cria_ficha_de_familiar(): void
    {
        $editor = $this->usuarioComPapel(Permissoes::PAPEL_PORTARIA);
        $editor->givePermissionTo('membros.editar');
        $this->assertTrue($editor->cannot('membros.cadastrar'));

        $sede = Congregacao::factory()->sede()->create();
        $ana = Membro::factory()->create(['congregacao_id' => $sede->id, 'nome' => 'Ana Prado', 'sexo' => 'F']);

        $this->actingAs($editor)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_nome' => 'João Prado',
            'filhos' => [[
                'nome' => 'Lucas Prado',
                'data_nascimento' => '2005-03-10',
                'cadastro' => ['sexo' => 'M', 'celular' => '(65) 99999-1234', 'email' => 'lucas@example.com'],
            ]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Membro::query()->count());
        $this->assertSame('João Prado', $ana->fresh()?->conjuge_nome);
        $this->assertNull($ana->fresh()?->conjuge_membro_id);
        $this->assertSame('Lucas Prado', $ana->filhos()->first()?->nome);
        $this->assertNull($ana->filhos()->first()?->filho_membro_id);
    }

    public function test_filho_de_outra_congregacao_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => null]);
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        $ana = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $outro = Membro::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, ['filhos' => [
            ['nome' => 'Lucas', 'filho_membro_id' => $outro->id],
        ]]))->assertSessionHasErrors('filhos.0.filho_membro_id');
    }

    public function test_trocar_o_conjuge_desfaz_o_vinculo_anterior(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $ana = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $joao = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $pedro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_membro_id' => $joao->id,
        ]))->assertSessionHasNoErrors();

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_membro_id' => $pedro->id,
        ]))->assertSessionHasNoErrors();

        $this->assertSame($pedro->id, $ana->fresh()?->conjuge_membro_id);
        $this->assertSame($ana->id, $pedro->fresh()?->conjuge_membro_id);
        // O João não pode continuar casado com quem já não é casada com ele.
        $this->assertNull($joao->fresh()?->conjuge_membro_id);
    }

    public function test_conjuge_de_outra_congregacao_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $deOutra = Membro::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($secretaria)
            ->put(route('membros.update', $membro), $this->fichaDe($membro, [
                'estado_civil' => 'casado',
                'conjuge_membro_id' => $deOutra->id,
            ]))
            ->assertSessionHasErrors('conjuge_membro_id');
    }

    public function test_ninguem_e_conjuge_de_si_mesmo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)
            ->put(route('membros.update', $membro), $this->fichaDe($membro, [
                'estado_civil' => 'casado',
                'conjuge_membro_id' => $membro->id,
            ]))
            ->assertSessionHasErrors('conjuge_membro_id');
    }

    public function test_estado_civil_diferente_de_casado_limpa_o_vinculo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $ana = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $joao = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'casado',
            'conjuge_membro_id' => $joao->id,
        ]))->assertSessionHasNoErrors();

        $this->actingAs($secretaria)->put(route('membros.update', $ana), $this->fichaDe($ana, [
            'estado_civil' => 'divorciado',
            'conjuge_membro_id' => $joao->id,
        ]))->assertSessionHasNoErrors();

        $this->assertNull($ana->fresh()?->conjuge_membro_id);
        $this->assertNull($joao->fresh()?->conjuge_membro_id);
    }

    // ------------------------------------------------ Batismo

    public function test_ficha_de_batismo_vem_preenchida_do_cadastro_do_membro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $membro = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Rute Barbosa',
            'celular' => '65999990000',
            'ocupacao_principal' => 'Professora',
        ]);

        $this->actingAs($secretaria)
            ->get(route('batismo.create', ['membro_id' => $membro->id]))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('Batismo/Form')
                ->where('candidato.nome', 'Rute Barbosa')
                ->where('candidato.celular', '65999990000')
                ->where('candidato.ocupacao_principal', 'Professora')
                ->where('candidato.membro_id', $membro->id)
                ->where('membro_vinculado.nome', 'Rute Barbosa')
            );
    }

    public function test_membro_de_outra_congregacao_nao_e_pre_carregado(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filial->id],
        );

        $daSede = Membro::factory()->create(['congregacao_id' => $sede->id]);

        $this->actingAs($secretaria)
            ->get(route('batismo.create', ['membro_id' => $daSede->id]))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('candidato', null)
                ->where('membro_vinculado', null)
            );
    }

    public function test_batismo_de_membro_vinculado_atualiza_a_ficha_existente(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        $membro = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);

        $turma = TurmaBatismo::factory()->create(['congregacao_id' => $sede->id]);

        $candidato = CandidatoBatismo::factory()->create([
            'congregacao_id' => $sede->id,
            'turma_batismo_id' => $turma->id,
            'membro_id' => $membro->id,
            'deseja_ser_membro' => true,
        ]);

        $this->actingAs($pastor)->post(route('batismo.registrar', $candidato), [
            'batismo_local' => 'Templo sede',
            'batismo_data' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Não pode ter nascido uma segunda ficha da mesma pessoa.
        $this->assertSame(1, Membro::query()->where('congregacao_id', $sede->id)->count());

        $membro->refresh();
        $this->assertNotNull($membro->batismo_data);
        $this->assertSame('Igreja Batista da Paz', $membro->batismo_igreja);
        $this->assertSame(FormaEntrada::Batismo, $membro->forma_entrada);
        $this->assertSame(StatusCandidato::Batizado, $candidato->fresh()?->status);
    }

    public function test_batismo_nao_reescreve_a_forma_de_entrada_de_quem_veio_transferido(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        $membro = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::Transferencia,
        ]);

        $candidato = CandidatoBatismo::factory()->create([
            'congregacao_id' => $sede->id,
            'membro_id' => $membro->id,
        ]);

        $this->actingAs($pastor)->post(route('batismo.registrar', $candidato), [
            'batismo_local' => 'Templo sede',
            'batismo_data' => now()->toDateString(),
        ])->assertRedirect();

        // Ele entrou por transferência — isso é histórico e não muda.
        $this->assertSame(FormaEntrada::Transferencia, $membro->fresh()?->forma_entrada);
        $this->assertNotNull($membro->fresh()?->batismo_data);
    }

    public function test_o_mesmo_membro_nao_tem_duas_candidaturas_vivas(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        CandidatoBatismo::factory()->create([
            'congregacao_id' => $sede->id,
            'membro_id' => $membro->id,
        ]);

        $this->actingAs($secretaria)
            ->post(route('batismo.store'), [
                'congregacao_id' => $sede->id,
                'nome' => 'Tentativa duplicada',
                'sexo' => 'feminino',
                'membro_id' => $membro->id,
            ])
            ->assertSessionHasErrors('membro_id');
    }

    // ------------------------------------------------ Ficha do membro

    public function test_a_ficha_do_membro_reune_batismo_e_transferencias(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::factory()->sede()->create();

        $membro = Membro::factory()->create([
            'congregacao_id' => $sede->id,
            'status' => StatusMembro::Ativo,
        ]);

        $turma = TurmaBatismo::factory()->create([
            'congregacao_id' => $sede->id,
            'nome' => 'Turma de agosto',
        ]);

        CandidatoBatismo::factory()->create([
            'congregacao_id' => $sede->id,
            'turma_batismo_id' => $turma->id,
            'membro_id' => $membro->id,
        ]);

        $membro->transferenciasDeSaida()->create([
            'igreja_destino' => 'Igreja Batista Central',
            'cidade_destino' => 'Cuiabá',
            'estado_destino' => 'MT',
            'data' => now()->subMonth(),
        ]);

        $this->actingAs($pastor)
            ->get(route('membros.show', $membro))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->has('batismos', 1)
                ->where('batismos.0.turma_nome', 'Turma de agosto')
                ->has('transferencias', 1)
                ->where('transferencias.0.igreja_destino', 'Igreja Batista Central')
            );
    }

    /**
     * A ficha inteira do membro, com os campos que o formulário envia.
     *
     * O `PUT` de membro carrega a ficha completa; montar só o campo em teste
     * derrubaria as validações de obrigatoriedade.
     *
     * @param  array<string, mixed>  $mudancas
     * @return array<string, mixed>
     */
    private function fichaDe(Membro $membro, array $mudancas = []): array
    {
        return [
            'congregacao_id' => $membro->congregacao_id,
            'nome' => $membro->nome,
            'sexo' => $membro->sexo?->value,
            'forma_entrada' => $membro->forma_entrada->value,
            ...$mudancas,
        ];
    }
}
