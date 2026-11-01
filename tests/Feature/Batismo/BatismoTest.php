<?php

namespace Tests\Feature\Batismo;

use App\Enums\FormaEntrada;
use App\Enums\StatusCandidato;
use App\Enums\StatusMembro;
use App\Exceptions\ConflitoDeCpf;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\TurmaBatismo;
use App\Services\RegistrarBatismo;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class BatismoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_secretaria_inscreve_candidato_com_ficha_minima(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('batismo.store'), [
            'congregacao_id' => $sede->id,
            'nome' => 'João Candidato',
            'sexo' => 'M',
            'deseja_ser_membro' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $candidato = CandidatoBatismo::firstWhere('nome', 'João Candidato');

        $this->assertNotNull($candidato);
        $this->assertSame(StatusCandidato::Inscrito, $candidato->status);
        $this->assertTrue($candidato->deseja_ser_membro);
    }

    public function test_ficha_de_batismo_sem_nome_ou_sexo_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)
            ->post(route('batismo.store'), ['congregacao_id' => $sede->id])
            ->assertSessionHasErrors(['nome', 'sexo']);
    }

    public function test_batizar_candidato_que_quer_ser_membro_cria_a_ficha_de_membro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $candidato = CandidatoBatismo::factory()->casado()->create([
            'nome' => 'Maria Batizanda',
            'ocupacao_principal' => 'Professora',
            'talentos' => 'Ensino infantil.',
            'motivo_escolha_ibpaz' => 'Acolhimento.',
        ]);
        $candidato->filhos()->create(['nome' => 'Filho da Maria', 'data_nascimento' => '2018-05-10']);

        $this->actingAs($secretaria)->post(route('batismo.registrar', $candidato), [
            'batismo_local' => 'Templo principal',
            'batismo_data' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $candidato->refresh();
        $membro = Membro::firstWhere('nome', 'Maria Batizanda');

        $this->assertSame(StatusCandidato::Batizado, $candidato->status);
        $this->assertNotNull($membro);
        $this->assertSame($membro->id, $candidato->membro_id);

        // Nada foi redigitado: os campos comuns viajaram da ficha de batismo.
        $this->assertSame('Professora', $membro->ocupacao_principal);
        $this->assertSame('Ensino infantil.', $membro->talentos);
        $this->assertSame('Acolhimento.', $membro->motivo_escolha_ibpaz);
        $this->assertSame($candidato->conjuge_nome, $membro->conjuge_nome);
        $this->assertSame(1, $membro->filhos()->count());

        // Entrada por batismo, com o bloco de batismo preenchido com a IBPaz.
        $this->assertSame(FormaEntrada::Batismo, $membro->forma_entrada);
        $this->assertSame(StatusMembro::Ativo, $membro->status);
        $this->assertSame('Igreja Batista da Paz', $membro->batismo_igreja);
        $this->assertNotNull($membro->batismo_data);
        $this->assertStringContainsString('Templo principal', (string) $membro->observacoes);

        // A linha de entrada do histórico também nasce aqui.
        $this->assertDatabaseHas('membro_historico_status', [
            'membro_id' => $membro->id,
            'status_novo' => StatusMembro::Ativo->value,
        ]);
    }

    public function test_candidato_que_nao_quer_ser_membro_e_batizado_sem_virar_membro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $candidato = CandidatoBatismo::factory()->semDesejoDeSerMembro()->create([
            'nome' => 'Pedro Só Batismo',
        ]);

        $this->actingAs($secretaria)->post(route('batismo.registrar', $candidato), [
            'batismo_local' => 'Rio Cuiabá',
            'batismo_data' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $candidato->refresh();

        $this->assertSame(StatusCandidato::Batizado, $candidato->status);
        $this->assertNull($candidato->membro_id);
        $this->assertNull(Membro::firstWhere('nome', 'Pedro Só Batismo'));
    }

    public function test_registrar_batismo_duas_vezes_nao_duplica_o_membro(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $candidato = CandidatoBatismo::factory()->create(['nome' => 'Duplicata Não']);

        $payload = [
            'batismo_local' => 'Templo',
            'batismo_data' => now()->toDateString(),
        ];

        $this->actingAs($secretaria)->post(route('batismo.registrar', $candidato), $payload);
        $this->actingAs($secretaria)->post(route('batismo.registrar', $candidato), $payload);

        $this->assertSame(1, Membro::where('nome', 'Duplicata Não')->count());
    }

    public function test_registrar_batismo_com_cpf_ja_pertencente_a_outro_membro_lanca_conflito(): void
    {
        // A coluna `cpf` de `membros` ganhou unique na Task 2. `criarMembro()`
        // copia o cpf do candidato sem checar antes — sem esta guarda, o
        // `save()` estouraria QueryException (500) em vez de um erro tratavel.
        $existente = Membro::factory()->create(['cpf' => '00474330192']);
        $candidato = CandidatoBatismo::factory()->create(['cpf' => '00474330192']);

        try {
            app(RegistrarBatismo::class)->registrar(
                $candidato,
                'Templo',
                Carbon::now(),
            );
            $this->fail('Esperava ConflitoDeCpf.');
        } catch (ConflitoDeCpf $e) {
            $this->assertSame('00474330192', $e->cpf);
            $this->assertSame($existente->id, $e->membroExistenteId);
            $this->assertSame($existente->nome, $e->membroExistenteNome);
        }

        // Nada foi escrito: nem um segundo membro, nem o vinculo no candidato.
        $this->assertSame(1, Membro::where('cpf', '00474330192')->count());
        $this->assertNull($candidato->fresh()->membro_id);
    }

    public function test_registrar_batismo_com_cpf_duplicado_volta_com_erro_tratavel(): void
    {
        // Ruling R3-4: sem o catch em `BatismoController::registrar()`, o
        // `ConflitoDeCpf` sobe sem handler e vira 500 — mesma experiencia
        // ruim da QueryException que ele veio substituir. O usuario final
        // desta tela precisa de um redirect com mensagem, nao uma tela quebrada.
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        Membro::factory()->create(['cpf' => '00474330192', 'nome' => 'Ficha Existente']);
        $candidato = CandidatoBatismo::factory()->create([
            'cpf' => '00474330192',
            'nome' => 'Candidato Duplicado',
        ]);

        $this->actingAs($secretaria)->post(route('batismo.registrar', $candidato), [
            'batismo_local' => 'Templo',
            'batismo_data' => now()->toDateString(),
        ])->assertRedirect()->assertSessionHasErrors('cpf');

        // Nada foi criado nem vinculado — o mesmo estado do teste de servico acima.
        $this->assertSame(1, Membro::where('cpf', '00474330192')->count());
        $this->assertNull($candidato->fresh()->membro_id);
    }

    public function test_data_de_batismo_futura_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $candidato = CandidatoBatismo::factory()->create();

        $this->actingAs($secretaria)->post(route('batismo.registrar', $candidato), [
            'batismo_local' => 'Templo',
            'batismo_data' => now()->addWeek()->toDateString(),
        ])->assertSessionHasErrors('batismo_data');
    }

    public function test_chamada_marca_presenca_e_move_candidatos_para_em_aulas(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $turma = TurmaBatismo::factory()->create();
        $presente = CandidatoBatismo::factory()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
        ]);
        $ausente = CandidatoBatismo::factory()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
        ]);
        $aula = $turma->aulas()->create(['data' => now()->toDateString(), 'tema' => 'O batismo']);

        $this->actingAs($secretaria)->post(
            route('turmas-batismo.chamada', ['turma' => $turma, 'aula' => $aula]),
            ['presencas' => [$presente->id => true, $ausente->id => false]],
        )->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('presencas_aula_batismo', [
            'aula_batismo_id' => $aula->id,
            'candidato_batismo_id' => $presente->id,
            'presente' => true,
        ]);
        $this->assertDatabaseHas('presencas_aula_batismo', [
            'aula_batismo_id' => $aula->id,
            'candidato_batismo_id' => $ausente->id,
            'presente' => false,
        ]);

        $this->assertSame(StatusCandidato::EmAulas, $presente->fresh()->status);
        $this->assertSame(100.0, $presente->fresh()->percentualPresenca());
        $this->assertSame(0.0, $ausente->fresh()->percentualPresenca());
    }

    public function test_chamada_repetida_nao_duplica_linhas(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $turma = TurmaBatismo::factory()->create();
        $candidato = CandidatoBatismo::factory()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
        ]);
        $aula = $turma->aulas()->create(['data' => now()->toDateString(), 'tema' => 'Aula']);
        $rota = route('turmas-batismo.chamada', ['turma' => $turma, 'aula' => $aula]);

        $this->actingAs($secretaria)->post($rota, ['presencas' => [$candidato->id => true]]);
        $this->actingAs($secretaria)->post($rota, ['presencas' => [$candidato->id => false]]);

        $this->assertSame(1, $candidato->presencas()->count());
        $this->assertFalse($candidato->presencas()->first()->presente);
    }

    public function test_percentual_de_presenca_e_null_sem_aulas(): void
    {
        $turma = TurmaBatismo::factory()->create();
        $candidato = CandidatoBatismo::factory()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
        ]);

        // Sem aula cadastrada, "ainda não houve aula" != "faltou a todas".
        $this->assertNull($candidato->percentualPresenca());
    }

    public function test_batismo_em_lote_cria_membros_so_para_quem_quer(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $turma = TurmaBatismo::factory()->create();

        $querSerMembro = CandidatoBatismo::factory()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
            'nome' => 'Quer Ser Membro',
        ]);
        $naoQuer = CandidatoBatismo::factory()->semDesejoDeSerMembro()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
            'nome' => 'Nao Quer',
        ]);

        $this->actingAs($secretaria)->post(route('turmas-batismo.batizar', $turma), [
            'batismo_local' => 'Templo',
            'batismo_data' => now()->toDateString(),
            'candidatos' => [$querSerMembro->id, $naoQuer->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(StatusCandidato::Batizado, $querSerMembro->fresh()->status);
        $this->assertSame(StatusCandidato::Batizado, $naoQuer->fresh()->status);
        $this->assertNotNull(Membro::firstWhere('nome', 'Quer Ser Membro'));
        $this->assertNull(Membro::firstWhere('nome', 'Nao Quer'));
    }

    public function test_turma_com_candidatos_nao_pode_ser_excluida(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $turma = TurmaBatismo::factory()->create();
        CandidatoBatismo::factory()->create([
            'congregacao_id' => $turma->congregacao_id,
            'turma_batismo_id' => $turma->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('turmas-batismo.destroy', $turma))
            ->assertRedirect();

        $this->assertNotSoftDeleted($turma);
    }

    public function test_usuario_de_outra_congregacao_nao_ve_a_turma(): void
    {
        $filialA = Congregacao::factory()->create();
        $turmaDeOutra = TurmaBatismo::factory()->create();

        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $filialA->id],
        );

        $this->actingAs($secretaria)
            ->get(route('turmas-batismo.show', $turmaDeOutra))
            ->assertForbidden();
    }

    public function test_lider_de_departamento_nao_acessa_batismo(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)->get(route('batismo.index'))->assertForbidden();
    }

    public function test_ficha_de_batismo_em_pdf_traz_o_aviso_lgpd(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $candidato = CandidatoBatismo::factory()->create();

        $resposta = $this->actingAs($secretaria)
            ->get(route('batismo.ficha', $candidato))
            ->assertOk();

        $this->assertSame('application/pdf', $resposta->headers->get('content-type'));

        $html = view('pdf.ficha-batismo', [
            'candidato' => $candidato->load(['congregacao', 'filhos', 'turma']),
        ])->render();

        $this->assertStringContainsString('uso exclusivo da IBPaz', $html);
        $this->assertStringContainsString('Deseja se tornar membro', $html);
    }

    public function test_secretaria_edita_a_turma_de_batismo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $turma = TurmaBatismo::factory()->create();

        $this->actingAs($secretaria)->put(route('turmas-batismo.update', $turma), [
            'congregacao_id' => $turma->congregacao_id, 'nome' => 'Turma renomeada', 'status' => 'encerrada', 'professor' => 'Pr. Paulo',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $turma->refresh();
        $this->assertSame('Turma renomeada', $turma->nome);
        $this->assertSame('Pr. Paulo', $turma->professor);
        $this->assertSame('encerrada', $turma->status->value);
    }

    public function test_turma_com_candidatos_nao_e_excluida_e_vazia_e(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $comCandidato = TurmaBatismo::factory()->create();
        CandidatoBatismo::factory()->create(['turma_batismo_id' => $comCandidato->id]);
        $vazia = TurmaBatismo::factory()->create();

        $this->actingAs($admin)->delete(route('turmas-batismo.destroy', $comCandidato))->assertRedirect();
        $this->assertModelExists($comCandidato);

        $this->actingAs($admin)->delete(route('turmas-batismo.destroy', $vazia))->assertRedirect(route('batismo.index'));
        $this->assertSoftDeleted($vazia);
    }
}
