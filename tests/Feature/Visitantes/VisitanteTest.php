<?php

namespace Tests\Feature\Visitantes;

use App\Enums\CategoriaVisitante;
use App\Enums\FormaEntrada;
use App\Enums\OrigemVisitante;
use App\Enums\SituacaoVisitante;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Models\CandidatoBatismo;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Models\Visitante;
use App\Services\BuscaDePessoas;
use App\Services\ConverterVisitanteEmMembro;
use App\Services\RegistrarBatismo;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class VisitanteTest extends TestCase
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

    private function visitante(array $atributos = []): Visitante
    {
        return Visitante::create([
            'congregacao_id' => $this->sede->id,
            'nome' => 'Rita Lima',
            'celular' => '65999990000',
            'categoria' => CategoriaVisitante::Visitante,
            'situacao' => SituacaoVisitante::Novo,
            'origem' => OrigemVisitante::Recepcao,
            'primeira_visita_em' => now('America/Cuiaba')->toDateString(),
            'ultima_visita_em' => now('America/Cuiaba')->toDateString(),
            ...$atributos,
        ]);
    }

    private function dadosPublicos(array $extra = []): array
    {
        return [
            'congregacao_id' => $this->sede->id,
            'nome' => 'Ana Souza',
            'celular' => '(65) 98888-7777',
            'aceita_contato' => true,
            'consentimento' => true,
            ...$extra,
        ];
    }

    public function test_recepcao_cadastra_com_nome_e_celular(): void
    {
        $recepcao = $this->usuarioComPapel(Permissoes::PAPEL_RECEPCAO, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($recepcao)->post(route('visitantes.store'), [
            'congregacao_id' => $this->sede->id,
            'nome' => 'João Pedro',
            'celular' => '(65) 99999-1234',
        ])->assertRedirect();

        $visitante = Visitante::firstWhere('nome', 'João Pedro');

        $this->assertSame('65999991234', $visitante->celular);
        $this->assertCount(1, $visitante->visitas);
    }

    public function test_recepcao_nao_edita_nem_ve_outro_modulo(): void
    {
        $recepcao = $this->usuarioComPapel(Permissoes::PAPEL_RECEPCAO, ['congregacao_id' => $this->sede->id]);
        $visitante = $this->visitante();

        $this->actingAs($recepcao)->delete(route('visitantes.destroy', $visitante))->assertForbidden();
        $this->actingAs($recepcao)->post(route('visitantes.congregado', $visitante))->assertForbidden();
        $this->actingAs($recepcao)->get(route('membros.index'))->assertForbidden();
    }

    public function test_usuario_de_outra_congregacao_nao_ve_nem_altera(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $visitante = $this->visitante();

        $this->actingAs($usuario)->get(route('visitantes.show', $visitante))->assertForbidden();
        $this->actingAs($usuario)->put(route('visitantes.update', $visitante), [
            'congregacao_id' => $this->filial->id, 'nome' => 'Invasão',
        ])->assertForbidden();
        $this->actingAs($usuario)->post(route('visitantes.visitas.store', $visitante), [
            'data_visita' => now()->toDateString(),
        ])->assertForbidden();

        $this->actingAs($usuario)->get(route('visitantes.index'))
            ->assertInertia(fn ($pagina) => $pagina->where('visitantes.total', 0));
    }

    public function test_nao_cadastra_em_congregacao_alheia(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);

        $this->actingAs($usuario)->post(route('visitantes.store'), [
            'congregacao_id' => $this->sede->id,
            'nome' => 'Alguém',
        ])->assertSessionHasErrors('congregacao_id');
    }

    public function test_registrar_visita_duas_vezes_no_mesmo_dia_conta_uma(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $visitante = $this->visitante();
        $data = now('America/Cuiaba')->toDateString();

        foreach ([1, 2] as $vez) {
            $this->actingAs($secretaria)->post(route('visitantes.visitas.store', $visitante), ['data_visita' => $data]);
        }

        $this->assertSame(1, $visitante->visitas()->count());
    }

    public function test_voltar_tira_de_sem_retorno(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $visitante = $this->visitante(['situacao' => SituacaoVisitante::SemRetorno]);

        $this->actingAs($secretaria)->post(route('visitantes.visitas.store', $visitante), [
            'data_visita' => now('America/Cuiaba')->toDateString(),
        ]);

        $this->assertSame(SituacaoVisitante::EmAcompanhamento, $visitante->fresh()->situacao);
    }

    public function test_contato_tira_de_novo_e_da_lista_de_quem_precisa(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $antiga = now('America/Cuiaba')->subDays(10)->toDateString();
        $visitante = $this->visitante(['primeira_visita_em' => $antiga]);

        $this->assertSame(1, Visitante::query()->precisandoDeContato()->count());

        $this->actingAs($secretaria)->post(route('visitantes.acompanhamentos.store', $visitante), [
            'data_contato' => now('America/Cuiaba')->toDateString(),
            'tipo' => 'ligacao',
            'resultado' => 'Conversamos.',
        ]);

        $this->assertSame(SituacaoVisitante::EmAcompanhamento, $visitante->fresh()->situacao);
        $this->assertSame(0, Visitante::query()->precisandoDeContato()->count());
    }

    public function test_quem_nao_aceita_contato_nao_entra_na_lista(): void
    {
        $this->visitante([
            'aceita_contato' => false,
            'primeira_visita_em' => now('America/Cuiaba')->subDays(30)->toDateString(),
        ]);

        $this->assertSame(0, Visitante::query()->precisandoDeContato()->count());
    }

    public function test_virar_congregado_e_ato_de_alguem(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $visitante = $this->visitante();

        foreach (range(1, 5) as $dias) {
            $visitante->visitas()->create(['data' => now()->subDays($dias)->toDateString()]);
        }

        $this->actingAs($secretaria)->get(route('visitantes.show', $visitante))
            ->assertInertia(fn ($pagina) => $pagina->where('visitante.sugerir_congregado', true));

        $this->assertSame(CategoriaVisitante::Visitante, $visitante->fresh()->categoria);

        $this->actingAs($secretaria)->post(route('visitantes.congregado', $visitante));

        $this->assertSame(CategoriaVisitante::Congregado, $visitante->fresh()->categoria);
        $this->assertNotNull($visitante->fresh()->congregado_em);
    }

    public function test_link_publico_cria_visitante_com_consentimento(): void
    {
        $this->post(route('visitante.enviar'), $this->dadosPublicos())
            ->assertRedirect(route('visitante.obrigado'));

        $visitante = Visitante::firstWhere('celular', '65988887777');

        $this->assertSame(OrigemVisitante::LinkPublico, $visitante->origem);
        $this->assertNotNull($visitante->consentimento_em);
        $this->assertCount(1, $visitante->visitas);
    }

    public function test_link_publico_exige_consentimento(): void
    {
        $this->post(route('visitante.enviar'), $this->dadosPublicos(['consentimento' => false]))
            ->assertSessionHasErrors('consentimento');

        $this->assertSame(0, Visitante::count());
    }

    public function test_celular_conhecido_soma_visita_e_nao_altera_o_cadastro(): void
    {
        $visitante = $this->visitante([
            'nome' => 'Dona do número',
            'celular' => '65988887777',
            'email' => 'dona@exemplo.com',
            'ultima_visita_em' => now('America/Cuiaba')->subDays(3)->toDateString(),
        ]);

        $resposta = $this->post(route('visitante.enviar'), $this->dadosPublicos(['email' => 'outro@exemplo.com']));

        $resposta->assertRedirect(route('visitante.obrigado'));
        $this->assertSame(1, Visitante::count());

        $visitante->refresh();

        $this->assertSame('Dona do número', $visitante->nome);
        $this->assertSame('dona@exemplo.com', $visitante->email);
        $this->assertSame(1, $visitante->visitas()->count());
        $this->assertStringContainsString('Ana Souza', $visitante->acompanhamentos()->first()->resultado);
    }

    public function test_robo_recebe_o_mesmo_obrigado_e_nada_e_gravado(): void
    {
        $this->post(route('visitante.enviar'), $this->dadosPublicos(['site' => 'http://spam.test']))
            ->assertRedirect(route('visitante.obrigado'));

        $this->assertSame(0, Visitante::count());
    }

    public function test_link_publico_leva_noindex(): void
    {
        $this->get(route('visitante.formulario'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag');
    }

    public function test_tornar_membro_converte_e_repassa_os_vinculos(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $visitante = $this->visitante();
        $evento = Evento::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Retiro',
            'data_inicio' => '2026-12-01', 'data_fim' => '2026-12-02',
        ]);
        $inscricao = EventoInscricao::create([
            'evento_id' => $evento->id, 'visitante_id' => $visitante->id,
            'nome_visitante' => 'Rita Lima', 'data_inscricao' => '2026-11-01',
        ]);

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'visitante_id' => $visitante->id,
            'congregacao_id' => $this->sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
            'nome' => 'Rita Lima',
            'sexo' => 'F',
        ])->assertRedirect();

        $membro = Membro::firstWhere('nome', 'Rita Lima');

        $this->assertSame(SituacaoVisitante::Membro, $visitante->fresh()->situacao);
        $this->assertSame($membro->id, $visitante->fresh()->membro_id);
        $this->assertSame($membro->id, $inscricao->fresh()->membro_id);
        $this->assertNull($inscricao->fresh()->visitante_id);
    }

    public function test_cpf_duplicado_impede_a_conversao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $visitante = $this->visitante();
        Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Dono do CPF',
            'cpf' => '52998224725', 'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'visitante_id' => $visitante->id,
            'congregacao_id' => $this->sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
            'nome' => 'Rita Lima',
            'sexo' => 'F',
            'cpf' => '529.982.247-25',
        ])->assertSessionHasErrors('cpf');

        $this->assertSame(SituacaoVisitante::Novo, $visitante->fresh()->situacao);
        $this->assertNull($visitante->fresh()->membro_id);
    }

    public function test_nao_converte_visitante_de_outra_congregacao(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $visitante = $this->visitante();

        $this->actingAs($usuario)->post(route('membros.store'), [
            'visitante_id' => $visitante->id,
            'congregacao_id' => $this->filial->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
            'nome' => 'Rita Lima',
            'sexo' => 'F',
        ])->assertNotFound();

        $this->assertSame(0, Membro::count());
    }

    public function test_batismo_de_visitante_nao_duplica_a_pessoa(): void
    {
        $visitante = $this->visitante();
        $candidato = CandidatoBatismo::create([
            'congregacao_id' => $this->sede->id,
            'visitante_id' => $visitante->id,
            'nome' => 'Rita Lima',
            'sexo' => 'F',
            'pertence_pg' => false,
            'deseja_ser_membro' => true,
        ]);

        $membro = app(RegistrarBatismo::class)->registrar($candidato, 'IBPaz', Carbon::parse('2026-10-01'));

        $this->assertSame(1, Membro::count());
        $this->assertSame($membro->id, $visitante->fresh()->membro_id);
        $this->assertSame(SituacaoVisitante::Membro, $visitante->fresh()->situacao);
        $this->assertSame($membro->id, $candidato->fresh()->membro_id);
        $this->assertNull($candidato->fresh()->visitante_id);
    }

    public function test_quem_nao_quer_ser_membro_continua_visitante(): void
    {
        $visitante = $this->visitante();
        $candidato = CandidatoBatismo::create([
            'congregacao_id' => $this->sede->id,
            'visitante_id' => $visitante->id,
            'nome' => 'Rita Lima',
            'sexo' => 'F',
            'deseja_ser_membro' => false,
        ]);

        app(RegistrarBatismo::class)->registrar($candidato, 'IBPaz', Carbon::parse('2026-10-01'));

        $this->assertSame(0, Membro::count());
        $this->assertSame(SituacaoVisitante::Novo, $visitante->fresh()->situacao);
    }

    public function test_inscricao_de_evento_vira_visitante_sem_aceitar_contato(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $evento = Evento::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Retiro',
            'data_inicio' => '2026-12-01', 'data_fim' => '2026-12-02',
        ]);
        $inscricao = EventoInscricao::create([
            'evento_id' => $evento->id, 'nome_visitante' => 'Paulo Reis',
            'telefone_visitante' => '65977776666', 'data_inscricao' => '2026-11-01',
        ]);

        $this->actingAs($secretaria)->post(route('eventos.inscricoes.visitante', [$evento, $inscricao]));
        $this->actingAs($secretaria)->post(route('eventos.inscricoes.visitante', [$evento, $inscricao]));

        $visitante = Visitante::firstWhere('nome', 'Paulo Reis');

        $this->assertSame(1, Visitante::count());
        $this->assertSame(OrigemVisitante::Evento, $visitante->origem);
        $this->assertFalse($visitante->aceita_contato);
        $this->assertSame($visitante->id, $inscricao->fresh()->visitante_id);
    }

    public function test_anonimizar_apaga_o_que_identifica_e_guarda_a_contagem(): void
    {
        $visitante = $this->visitante(['email' => 'rita@exemplo.com', 'observacoes' => 'Nota']);
        $visitante->visitas()->create(['data' => '2026-10-01', 'ocasiao' => 'Culto']);
        $visitante->acompanhamentos()->create(['data' => '2026-10-02', 'tipo' => 'ligacao', 'resultado' => 'Falei com a Rita']);
        $evento = Evento::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Retiro',
            'data_inicio' => '2026-12-01', 'data_fim' => '2026-12-02',
        ]);
        $inscricao = EventoInscricao::create([
            'evento_id' => $evento->id, 'visitante_id' => $visitante->id,
            'nome_visitante' => 'Rita Lima', 'telefone_visitante' => '65999990000',
            'data_inscricao' => '2026-11-01',
        ]);

        $this->artisan('ibpaz:anonimizar-visitante', ['visitante' => $visitante->id, '--force' => true])
            ->assertSuccessful();

        $apagado = Visitante::withTrashed()->find($visitante->id);

        $this->assertSame("Visitante anonimizado #{$visitante->id}", $apagado->nome);
        $this->assertNull($apagado->celular);
        $this->assertNull($apagado->email);
        $this->assertNull($apagado->observacoes);
        $this->assertNotNull($apagado->anonimizado_em);
        $this->assertSoftDeleted($apagado);
        $this->assertSame(1, $apagado->visitas()->count());
        $this->assertNull($apagado->acompanhamentos()->first()->resultado);
        $this->assertNull($inscricao->fresh()->nome_visitante);
        $this->assertNull($inscricao->fresh()->telefone_visitante);
    }

    public function test_retencao_so_alcanca_quem_passou_do_prazo_sem_retorno(): void
    {
        $vencido = $this->visitante([
            'situacao' => SituacaoVisitante::SemRetorno,
            'ultima_visita_em' => now('America/Cuiaba')->subMonths(25)->toDateString(),
        ]);
        $recente = $this->visitante([
            'nome' => 'Sem retorno recente',
            'situacao' => SituacaoVisitante::SemRetorno,
            'ultima_visita_em' => now('America/Cuiaba')->subMonths(3)->toDateString(),
        ]);
        $ativo = $this->visitante([
            'nome' => 'Congregado antigo',
            'situacao' => SituacaoVisitante::EmAcompanhamento,
            'ultima_visita_em' => now('America/Cuiaba')->subMonths(25)->toDateString(),
        ]);

        $this->artisan('ibpaz:anonimizar-visitantes')->assertSuccessful();

        $this->assertNotNull(Visitante::withTrashed()->find($vencido->id)->anonimizado_em);
        $this->assertNull($recente->fresh()->anonimizado_em);
        $this->assertNull($ativo->fresh()->anonimizado_em);
    }

    public function test_anonimizar_membro_alcanca_a_candidatura_e_os_filhos_dela(): void
    {
        $membro = Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Carlos Dias',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
        $candidato = CandidatoBatismo::create([
            'congregacao_id' => $this->sede->id, 'membro_id' => $membro->id,
            'nome' => 'Carlos Dias', 'sexo' => 'M', 'celular' => '65966665555',
        ]);
        $candidato->filhos()->create(['nome' => 'Filho do Carlos']);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])
            ->assertSuccessful();

        $this->assertSame('Candidato anonimizado', $candidato->fresh()->nome);
        $this->assertNull($candidato->fresh()->celular);
        $this->assertSame(0, $candidato->filhos()->count());
    }

    public function test_busca_respeita_permissao_e_congregacao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $recepcao = $this->usuarioComPapel(Permissoes::PAPEL_RECEPCAO, ['congregacao_id' => $this->sede->id]);
        Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Marina Membro',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
        Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Marina Desligada',
            'status' => StatusMembro::Desligado, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
        $this->visitante(['nome' => 'Marina Visitante']);
        $this->visitante(['nome' => 'Marina Filial', 'congregacao_id' => $this->filial->id]);

        $busca = app(BuscaDePessoas::class);

        $this->assertEqualsCanonicalizing(
            ['Marina Membro', 'Marina Visitante'],
            array_column($busca->buscar($secretaria, 'marina'), 'nome'),
        );
        $this->assertSame(['Marina Visitante'], array_column($busca->buscar($recepcao, 'marina'), 'nome'));
        $this->assertSame([], $busca->buscar($secretaria, 'm'));
    }

    public function test_rota_de_busca_barra_quem_nao_pode(): void
    {
        $portaria = $this->usuarioComPapel(Permissoes::PAPEL_PORTARIA);

        $this->actingAs($portaria)->getJson(route('pessoas.buscar', ['termo' => 'ana']))->assertForbidden();
    }

    public function test_toda_tabela_com_as_duas_chaves_esta_no_registro(): void
    {
        $tabelas = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $tabela): bool => $tabela !== 'visitantes' && Schema::hasColumn($tabela, 'visitante_id')
                && Schema::hasColumn($tabela, 'membro_id'))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing($tabelas, array_keys(VinculosDePessoa::tabelas()));
    }

    public function test_conversao_e_idempotente_nos_vinculos(): void
    {
        $visitante = $this->visitante();
        $membro = Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Rita Lima',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);

        $conversao = app(ConverterVisitanteEmMembro::class);
        $conversao->concluir($visitante, $membro);
        $conversao->concluir($visitante->fresh(), $membro);

        $this->assertSame($membro->id, $visitante->fresh()->membro_id);
    }

    public function test_cartaz_sai_em_pdf(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)->get(route('visitantes.cartaz'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
