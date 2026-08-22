<?php

namespace Tests\Feature\Membros;

use App\Enums\CargoEclesiastico;
use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Exports\MembrosExport;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class MembroCrudTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function fichaMinima(Congregacao $congregacao): array
    {
        return [
            'congregacao_id' => $congregacao->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
            'nome' => 'Ana Ferreira',
            'sexo' => 'F',
        ];
    }

    public function test_secretaria_cadastra_com_a_ficha_minima(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)
            ->post(route('membros.store'), $this->fichaMinima($sede))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertNotNull($membro);
        $this->assertSame(StatusMembro::Ativo, $membro->status);
    }

    public function test_cadastra_com_cpf_cargo_e_cidade(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cpf' => '004.743.301-92',
            'cargo' => CargoEclesiastico::Diacono->value,
            'cidade' => 'Cuiabá',
            'estado' => 'mt',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertNotNull($membro);
        // A mascara sai no `prepareForValidation`: o banco guarda so digitos.
        $this->assertSame('00474330192', $membro->cpf);
        $this->assertSame(CargoEclesiastico::Diacono, $membro->cargo);
        $this->assertSame('MT', $membro->estado);
    }

    public function test_cpf_invalido_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cpf' => '004.743.301-93',
        ])->assertSessionHasErrors(['cpf']);
    }

    public function test_cpf_duplicado_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cpf' => '00474330192',
        ])->assertSessionHasErrors(['cpf']);
    }

    public function test_ficha_sem_nome_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
        ])->assertSessionHasErrors(['nome']);
    }

    public function test_ficha_sem_sexo_e_aceita(): void
    {
        // A importacao das 740 fichas antigas nao tem o campo, e obrigar o
        // revisor a escolher um por um inviabilizaria a aprovacao em lote.
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
            'nome' => 'Lauana Wobeto',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull(Membro::firstWhere('nome', 'Lauana Wobeto')?->sexo);
    }

    public function test_ficha_de_batismo_pre_preenchida_com_membro_sem_sexo(): void
    {
        // Regressao: `BatismoController::fichaAPartirDoMembro` fazia
        // `$membro->sexo->value` — chamada de metodo em null.
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create(['sexo' => null]);

        $this->actingAs($secretaria)
            ->get(route('batismo.create', ['membro_id' => $membro->id]))
            ->assertOk();
    }

    public function test_transferencia_exige_igreja_anterior(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'forma_entrada' => FormaEntrada::Transferencia->value,
        ])->assertSessionHasErrors([
            'igreja_anterior_nome',
            'igreja_anterior_cidade',
            'igreja_anterior_estado',
        ]);
    }

    public function test_mascaras_nao_chegam_ao_banco(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cep' => '78.000-000',
            'celular' => '(65) 99999-8888',
            'batismo_estado' => 'mt',
        ])->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertSame('78000000', $membro->cep);
        $this->assertSame('65999998888', $membro->celular);
        $this->assertSame('MT', $membro->batismo_estado);
    }

    public function test_bloco_familia_e_descartado_para_quem_nao_e_casado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'estado_civil' => 'solteiro',
            'conjuge_nome' => 'Fantasma',
            'conjuge_profissao' => 'Nenhuma',
            // Os filhos ficam: mãe solteira também tem filhos.
            'filhos' => [['nome' => 'Filha Real', 'data_nascimento' => '2015-04-02']],
        ])->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertNull($membro->conjuge_nome);
        $this->assertNull($membro->conjuge_profissao);
        $this->assertSame(1, $membro->filhos()->count());
    }

    public function test_filhos_sao_substituidos_na_edicao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);
        $membro->filhos()->createMany([
            ['nome' => 'Antigo 1'],
            ['nome' => 'Antigo 2'],
        ]);

        $this->actingAs($secretaria)->put(route('membros.update', $membro), [
            'congregacao_id' => $sede->id,
            'forma_entrada' => $membro->forma_entrada->value,
            'nome' => $membro->nome,
            'sexo' => $membro->sexo?->value,
            'filhos' => [['nome' => 'Único', 'data_nascimento' => null]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['Único'], $membro->filhos()->pluck('nome')->all());
    }

    public function test_entrada_do_membro_entra_no_historico_de_status(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)
            ->post(route('membros.store'), $this->fichaMinima($sede))
            ->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertDatabaseHas('membro_historico_status', [
            'membro_id' => $membro->id,
            'status_anterior' => null,
            'status_novo' => StatusMembro::Ativo->value,
        ]);
    }

    public function test_mudanca_de_status_exige_motivo_e_grava_historico(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->create(['congregacao_id' => $sede->id]);

        // Sem motivo, recusa.
        $this->actingAs($secretaria)->post(route('membros.status', $membro), [
            'status' => StatusMembro::Transferido->value,
            'data_mudanca' => now()->toDateString(),
        ])->assertSessionHasErrors('motivo');

        $this->actingAs($secretaria)->post(route('membros.status', $membro), [
            'status' => StatusMembro::Transferido->value,
            'data_mudanca' => now()->toDateString(),
            'motivo' => 'Mudou de cidade.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(StatusMembro::Transferido, $membro->fresh()->status);
        $this->assertDatabaseHas('membro_historico_status', [
            'membro_id' => $membro->id,
            'status_anterior' => StatusMembro::Ativo->value,
            'status_novo' => StatusMembro::Transferido->value,
            'motivo' => 'Mudou de cidade.',
        ]);
    }

    public function test_status_futuro_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create();

        $this->actingAs($secretaria)->post(route('membros.status', $membro), [
            'status' => StatusMembro::Inativo->value,
            'data_mudanca' => now()->addWeek()->toDateString(),
            'motivo' => 'Qualquer coisa.',
        ])->assertSessionHasErrors('data_mudanca');
    }

    public function test_usuario_de_outra_congregacao_nao_abre_a_ficha(): void
    {
        $filialA = Congregacao::factory()->create();
        $filialB = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );
        $membroDeOutra = Membro::factory()->create(['congregacao_id' => $filialB->id]);

        $this->actingAs($secretaria)
            ->get(route('membros.show', $membroDeOutra))
            ->assertForbidden();
    }

    public function test_listagem_so_mostra_a_propria_congregacao(): void
    {
        $filialA = Congregacao::factory()->create();
        $filialB = Congregacao::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );

        Membro::factory()->create(['congregacao_id' => $filialA->id, 'nome' => 'Da Casa']);
        Membro::factory()->create(['congregacao_id' => $filialB->id, 'nome' => 'De Fora']);

        $this->actingAs($secretaria)
            ->get(route('membros.index'))
            ->assertOk()
            ->assertInertia(
                fn ($pagina) => $pagina
                    ->component('Membros/Index')
                    ->has('membros.data', 1)
                    ->where('membros.data.0.nome', 'Da Casa')
            );
    }

    public function test_lider_de_departamento_visualiza_mas_nao_cadastra(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($lider)->get(route('membros.index'))->assertOk();

        $this->actingAs($lider)
            ->post(route('membros.store'), $this->fichaMinima($sede))
            ->assertForbidden();
    }

    public function test_abrir_a_ficha_completa_fica_registrado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create();

        $this->actingAs($secretaria)
            ->get(route('membros.show', $membro))
            ->assertOk();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'membro',
            'subject_id' => $membro->id,
            'description' => 'Ficha completa visualizada',
        ]);
    }

    public function test_ficha_em_pdf_sai_com_o_aviso_lgpd(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create();

        $resposta = $this->actingAs($secretaria)
            ->get(route('membros.ficha', $membro))
            ->assertOk();

        $this->assertSame('application/pdf', $resposta->headers->get('content-type'));

        // O aviso mora no blade da ficha — se sumir de lá, o teste denuncia.
        $html = view('pdf.ficha-membro', ['membro' => $membro->load(['congregacao', 'filhos'])])->render();
        $this->assertStringContainsString(
            'uso exclusivo da IBPaz',
            $html,
        );
    }

    public function test_ficha_em_pdf_de_membro_sem_sexo_nao_quebra(): void
    {
        // Regressao: o blade fazia `$membro->sexo->rotulo()` — chamada de
        // metodo em null quebraria a geracao do PDF para os importados.
        $membro = Membro::factory()->create(['sexo' => null]);

        $html = view('pdf.ficha-membro', ['membro' => $membro->load(['congregacao', 'filhos'])])->render();

        $this->assertStringContainsString('uso exclusivo da IBPaz', $html);
    }

    public function test_ficha_completa_e_edicao_de_membro_sem_sexo_abrem_sem_erro(): void
    {
        // Regressao: `MembroController::fichaCompleta()` fazia
        // `$membro->sexo->value` — usado tanto por `show` quanto por `edit`.
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = Membro::factory()->create(['sexo' => null]);

        $this->actingAs($secretaria)
            ->get(route('membros.show', $membro))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('membro.sexo', null)
                ->where('membro.sexo_rotulo', null)
            );

        $this->actingAs($secretaria)
            ->get(route('membros.edit', $membro))
            ->assertOk();
    }

    public function test_exportacao_de_membro_sem_sexo_nao_quebra(): void
    {
        // Regressao: `MembrosExport::map()` fazia `$row->sexo->rotulo()`.
        $membro = Membro::factory()->create(['sexo' => null]);

        $linha = (new MembrosExport(Membro::query()))->map($membro);

        $this->assertSame('', $linha[2]);
    }

    public function test_exportacao_excel_respeita_os_filtros(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        Membro::factory()->create(['nome' => 'Fica']);
        Membro::factory()->comStatus(StatusMembro::Desligado)->create(['nome' => 'Sai']);

        $this->actingAs($secretaria)
            ->get(route('membros.exportar', ['status' => StatusMembro::Ativo->value]))
            ->assertOk()
            ->assertDownload('membros-ibpaz.xlsx');
    }

    public function test_foto_e_guardada_com_nome_aleatorio(): void
    {
        Storage::fake('local');

        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'foto' => UploadedFile::fake()->image('minha-foto-pessoal.jpg'),
        ])->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertNotNull($membro->foto);
        $this->assertStringStartsWith('ibpaz/membros/', $membro->foto);
        $this->assertStringNotContainsString('minha-foto-pessoal', $membro->foto);
    }

    public function test_exclusao_e_soft_delete(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $membro = Membro::factory()->create();

        $this->actingAs($admin)
            ->delete(route('membros.destroy', $membro))
            ->assertRedirect(route('membros.index'));

        $this->assertSoftDeleted($membro);
    }

    public function test_congregacao_com_membros_e_inativada_e_nao_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $filial = Congregacao::factory()->create();
        Membro::factory()->create(['congregacao_id' => $filial->id]);

        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $filial))
            ->assertRedirect();

        $this->assertNotSoftDeleted($filial);
        $this->assertFalse($filial->fresh()->ativa);
    }
}
