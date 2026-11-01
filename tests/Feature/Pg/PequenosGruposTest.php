<?php

namespace Tests\Feature\Pg;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Exports\TabelaExport;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\PgRede;
use App\Models\PgRegiao;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Models\User;
use App\Models\Visitante;
use App\Services\DispararLembretes;
use App\Services\Pg\PequenosGrupos;
use App\Services\Pg\RelatoriosDePg;
use App\Services\PublicoDaComunicacao;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PequenosGruposTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private PgRegiao $regiao;

    private PequenoGrupo $grupo;

    private PequenosGrupos $pgs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 15:00:00');
        $this->semearPermissoes();
        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $rede = PgRede::create(['congregacao_id' => $this->sede->id, 'nome' => 'Rede']);
        $this->regiao = $rede->regioes()->create(['nome' => 'Norte']);
        $this->grupo = $this->novoGrupo();
        $this->pgs = app(PequenosGrupos::class);
    }

    private function novoGrupo(string $nome = 'Esperança', ?PgRegiao $regiao = null): PequenoGrupo
    {
        return PequenoGrupo::create([
            'congregacao_id' => $this->sede->id, 'regiao_id' => ($regiao ?? $this->regiao)->id, 'nome' => $nome,
            'inicio_em' => '2026-01-01', 'dia_semana' => 3, 'endereco' => 'Rua das Flores, 10',
        ]);
    }

    private function membro(string $nome = 'Ana', array $extra = []): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => $nome, 'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial, ...$extra,
        ]);
    }

    private function portal(Membro $membro): User
    {
        return $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
    }

    private function lider(?PequenoGrupo $grupo = null, string $papel = 'lider'): User
    {
        $membro = $this->membro('Líder '.$papel);
        $this->pgs->definirLider($grupo ?? $this->grupo, $membro->id, $papel);

        return $this->portal($membro);
    }

    private function dados(array $extra = []): array
    {
        return ['data_reuniao' => '2026-11-11', 'crentes_maiores_12' => 3, 'crentes_menores_12' => 1, 'nao_crentes_maiores_12' => 2, ...$extra];
    }

    public function test_total_e_do_servidor_e_ignora_o_cliente(): void
    {
        $this->actingAs($this->lider())->post(route('portal.pg.lancar', $this->grupo), $this->dados(['total' => 999]))->assertSessionHasNoErrors();

        $this->assertSame(6, PgReuniao::query()->sole()->total);
    }

    public function test_campo_vazio_nao_quebra_a_soma(): void
    {
        $this->pgs->lancar($this->grupo, ['data_reuniao' => '2026-11-11', 'crentes_maiores_12' => null], [], $this->membroUsuario());

        $this->assertSame(0, PgReuniao::query()->sole()->total);
    }

    private function membroUsuario(): User
    {
        return User::factory()->create();
    }

    public function test_reuniao_nao_realizada_exige_motivo_e_zera(): void
    {
        $lider = $this->lider();

        $this->actingAs($lider)->post(route('portal.pg.lancar', $this->grupo), $this->dados(['realizada' => false]))->assertSessionHasErrors('motivo_nao_realizada');
        $this->actingAs($lider)->post(route('portal.pg.lancar', $this->grupo), $this->dados(['realizada' => false, 'motivo_nao_realizada' => 'Chuva forte']))->assertSessionHasNoErrors();

        $reuniao = PgReuniao::query()->sole();
        $this->assertFalse($reuniao->realizada);
        $this->assertSame(0, $reuniao->total);
    }

    public function test_relancar_a_mesma_data_atualiza(): void
    {
        $lider = $this->lider();

        $this->actingAs($lider)->post(route('portal.pg.lancar', $this->grupo), $this->dados());
        $this->actingAs($lider)->post(route('portal.pg.lancar', $this->grupo), $this->dados(['crentes_maiores_12' => 10]));

        $this->assertSame(13, PgReuniao::query()->sole()->total);
    }

    public function test_prazo_de_lancamento_e_excecao_de_quem_administra(): void
    {
        $velha = ['data_reuniao' => '2026-10-01'];

        $this->actingAs($this->lider())->post(route('portal.pg.lancar', $this->grupo), $velha)->assertSessionHasErrors('data_reuniao');
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))->post(route('pg.reunioes.store', $this->grupo), $velha)->assertSessionHasNoErrors();

        $this->assertSame(1, PgReuniao::count());
    }

    public function test_data_futura_e_recusada(): void
    {
        $this->actingAs($this->lider())->post(route('portal.pg.lancar', $this->grupo), ['data_reuniao' => '2026-12-01'])->assertSessionHasErrors('data_reuniao');
    }

    public function test_presenca_de_outro_pg_nao_entra(): void
    {
        $outro = $this->novoGrupo('Outro');
        $alheio = PgParticipante::create(['pequeno_grupo_id' => $outro->id, 'membro_id' => $this->membro('B')->id, 'entrada' => '2026-01-01']);

        $this->actingAs($this->lider())->post(route('portal.pg.lancar', $this->grupo), $this->dados(['presentes' => [$alheio->id]]));

        $this->assertSame(0, PgReuniao::query()->sole()->presencas()->count());
    }

    public function test_participante_em_outro_pg_pede_confirmacao_e_quem_lidera_passa(): void
    {
        $membro = $this->membro('Rui');
        $outro = $this->novoGrupo('Outro');
        $this->pgs->adicionarParticipante($outro, 'membro', $membro->id, false);

        try {
            $this->pgs->adicionarParticipante($this->grupo, 'membro', $membro->id, false);
            $this->fail('Aceitou sem confirmar');
        } catch (ValidationException) {
        }

        $this->pgs->adicionarParticipante($this->grupo, 'membro', $membro->id, true);
        $this->assertSame(2, PgParticipante::count());

        $lider = $this->membro('Lia');
        $this->pgs->adicionarParticipante($outro, 'membro', $lider->id, false);
        $this->pgs->definirLider($outro, $lider->id, 'lider');
        $this->pgs->adicionarParticipante($this->grupo, 'membro', $lider->id, false);
        $this->assertSame(4, PgParticipante::count());
    }

    public function test_um_titular_por_vez_com_historico(): void
    {
        $a = $this->membro('A');
        $b = $this->membro('B');
        $c = $this->membro('C');
        $this->pgs->definirLider($this->grupo, $a->id, 'lider');
        $this->pgs->definirLider($this->grupo, $c->id, 'auxiliar');
        $this->pgs->definirLider($this->grupo, $b->id, 'lider');

        $this->assertSame(1, PgLider::query()->where('papel', 'lider')->whereNull('fim')->count());
        $this->assertSame(3, PgLider::count());
        $this->assertSame(1, PgLider::query()->where('papel', 'auxiliar')->whereNull('fim')->count());
    }

    public function test_multiplicacao_preserva_historico(): void
    {
        $ficam = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Fica')->id, 'entrada' => '2026-01-01']);
        $vai = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Vai')->id, 'entrada' => '2026-01-01']);
        $lider = $this->membro('Nova');
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('pg.multiplicar', $this->grupo), [
            'nome' => 'Esperança 2', 'lider_membro_id' => $lider->id, 'participantes' => [$vai->id],
        ])->assertRedirect();

        $novo = PequenoGrupo::query()->where('nome', 'Esperança 2')->sole();
        $this->assertSame($this->grupo->id, $novo->origem_pg_id);
        $this->assertNotNull($vai->fresh()->saida);
        $this->assertNull($ficam->fresh()->saida);
        $this->assertSame('ativo', $this->grupo->fresh()->status);
        $this->assertNotNull($this->grupo->fresh()->multiplicado_em);
        $this->assertSame(1, $novo->participantes()->count());
        $this->assertSame(3, PgParticipante::count());
    }

    public function test_encerrar_exige_destino_de_todos(): void
    {
        $p = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('X')->id, 'entrada' => '2026-01-01']);
        $outro = $this->novoGrupo('Outro');
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('pg.encerrar', $this->grupo), ['destinos' => []])->assertSessionHasErrors('destinos');
        $this->assertSame('ativo', $this->grupo->fresh()->status);

        $this->actingAs($admin)->post(route('pg.encerrar', $this->grupo), ['destinos' => [$p->id => $outro->id]])->assertSessionHasNoErrors();

        $this->assertSame('encerrado', $this->grupo->fresh()->status);
        $this->assertSame(1, $outro->participantes()->whereNull('saida')->count());
    }

    public function test_lider_nao_acessa_outro_pg_por_id_forjado(): void
    {
        $lider = $this->lider();
        $outro = $this->novoGrupo('Outro');

        $this->actingAs($lider)->get(route('portal.pg.grupo', $this->grupo))->assertOk();
        $this->actingAs($lider)->get(route('portal.pg.grupo', $outro))->assertNotFound();
        $this->actingAs($lider)->post(route('portal.pg.lancar', $outro), $this->dados())->assertNotFound();
    }

    public function test_supervisor_fica_na_propria_regiao_e_so_le(): void
    {
        $membro = $this->membro('Sup');
        $this->regiao->update(['supervisor_membro_id' => $membro->id]);
        $sup = $this->portal($membro);
        $outraRegiao = $this->regiao->rede->regioes()->create(['nome' => 'Sul']);

        $this->actingAs($sup)->get(route('portal.pg.supervisao', $this->regiao))->assertOk();
        $this->actingAs($sup)->get(route('portal.pg.supervisao', $outraRegiao))->assertNotFound();
        $this->actingAs($sup)->post(route('portal.pg.lancar', $this->grupo), $this->dados())->assertNotFound();
    }

    private function reuniaoComOracao(): PgReuniao
    {
        return PgReuniao::create([
            'pequeno_grupo_id' => $this->grupo->id, 'data' => '2026-11-11', 'realizada' => true, 'total' => 5,
            'pedidos_oracao' => 'Pedido sigiloso', 'obs_presenca' => 'Observação sigilosa',
        ]);
    }

    public function test_pedidos_de_oracao_so_para_lider_e_supervisor_e_gestao(): void
    {
        $this->reuniaoComOracao();
        $auxiliar = $this->lider(papel: 'auxiliar');
        $titular = $this->lider();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($titular)->get(route('portal.pg.grupo', $this->grupo))
            ->assertInertia(fn ($p) => $p->where('reunioes.0.pedidos_oracao', 'Pedido sigiloso'));
        $this->actingAs($auxiliar)->get(route('portal.pg.grupo', $this->grupo))
            ->assertInertia(fn ($p) => $p->where('reunioes.0.pedidos_oracao', null));
        $this->actingAs($secretaria)->get(route('pg.show', $this->grupo))
            ->assertInertia(fn ($p) => $p->where('reunioes.0.pedidos_oracao', null));
    }

    public function test_lider_de_outro_departamento_nao_ve_nada(): void
    {
        $this->reuniaoComOracao();
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['membro_id' => $this->membro('Outro')->id]);

        $this->actingAs($lider)->get(route('pg.show', $this->grupo))->assertForbidden();
    }

    public function test_lider_do_departamento_de_pgs_gerencia(): void
    {
        $membro = $this->membro('Micheline');
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['membro_id' => $membro->id]);
        Departamento::create(['congregacao_id' => $this->sede->id, 'nome' => "PG's"])->lideres()->create(['membro_id' => $membro->id]);

        $this->actingAs($lider)->get(route('pg.show', $this->grupo))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('ve_endereco', true));
    }

    public function test_excel_nao_leva_oracao_nem_observacao(): void
    {
        Excel::fake();
        $this->reuniaoComOracao();

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))
            ->get(route('pg.excel', ['de' => '2026-11-01', 'ate' => '2026-11-30']))->assertOk();

        Excel::assertDownloaded('reunioes-pg.xlsx', function (TabelaExport $export): bool {
            $conteudo = json_encode($export->array());

            return ! str_contains($conteudo, 'sigilos') && str_contains($conteudo, 'Esperan');
        });
    }

    public function test_endereco_fora_do_alcance_de_quem_nao_participa(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $participante = $this->membro('Part');
        PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $participante->id, 'entrada' => '2026-01-01']);

        $this->actingAs($secretaria)->get(route('pg.show', $this->grupo))
            ->assertInertia(fn ($p) => $p->where('grupo.endereco', null)->where('ve_endereco', false));
        $this->actingAs($secretaria)->get(route('pg.mapa'))
            ->assertInertia(fn ($p) => $p->has('pontos', 0)->has('sem_ponto', 0));
        $this->actingAs($this->portal($participante))->get(route('portal.index'))
            ->assertInertia(fn ($p) => $p->where('pg.meus.0.endereco', 'Rua das Flores, 10'));
    }

    public function test_consolidado_soma_por_data_e_regiao(): void
    {
        $outro = $this->novoGrupo('Outro');
        $usuario = User::factory()->create();
        $this->pgs->lancar($this->grupo, $this->dados(), [], $usuario);
        $this->pgs->lancar($outro, $this->dados(['crentes_maiores_12' => 10]), [], $usuario);
        $this->pgs->lancar($outro, ['data_reuniao' => '2026-11-04', 'realizada' => false, 'motivo_nao_realizada' => 'Chuva'], [], $usuario);

        $linhas = app(RelatoriosDePg::class)->consolidado($this->sede->id, '2026-11-01', '2026-11-30');

        $this->assertCount(2, $linhas);
        $this->assertSame(1, $linhas[0]['nao_realizadas']);
        $this->assertSame(19, $linhas[1]['total']);
        $this->assertSame(2, $linhas[1]['realizadas']);
    }

    public function test_declarados_sugere_e_nao_vincula(): void
    {
        $membro = $this->membro('Bia');
        $membro->update(['pertence_pg' => true, 'pg_qual' => 'Esperança']);
        $outro = $this->membro('Cai');
        $outro->update(['pertence_pg' => true]);
        PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $outro->id, 'entrada' => '2026-01-01']);

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->get(route('pg.declarados'))
            ->assertInertia(fn ($p) => $p->has('pessoas', 1)->where('pessoas.0.sugestoes.0.nome', 'Esperança'));

        $this->assertSame(1, PgParticipante::count());
    }

    public function test_visitante_vindo_do_pg_nasce_com_a_origem(): void
    {
        $this->actingAs($this->lider())->post(route('portal.pg.visitantes', $this->grupo), ['nome' => 'Rita'])->assertRedirect();

        $this->assertSame('pg', Visitante::query()->sole()->origem->value);
        $this->assertSame(1, $this->grupo->participantes()->count());
    }

    public function test_lembrete_de_relatorio_vai_ao_lider_uma_vez(): void
    {
        $lider = $this->lider();

        // Dia do PG e quarta (11/11). Sexta ja passou dois dias.
        $this->travelTo('2026-11-13 15:00:00');
        $motor = app(DispararLembretes::class);
        $motor->executar();
        $motor->executar();

        $this->assertSame(1, $lider->notifications()->count());
    }

    public function test_retencao_limpa_texto_e_mantem_numero(): void
    {
        $reuniao = $this->reuniaoComOracao();
        $this->travelTo('2032-01-01 12:00:00');

        $this->artisan('ibpaz:limpar-observacoes-de-pg')->assertSuccessful();

        $this->assertNull($reuniao->fresh()->pedidos_oracao);
        $this->assertNull($reuniao->fresh()->obs_presenca);
        $this->assertSame(5, $reuniao->fresh()->total);
    }

    public function test_publico_filtra_por_pg_lideres_e_supervisores(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $part = $this->membro('Part');
        PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $part->id, 'entrada' => '2026-01-01']);
        $lider = $this->membro('Lider');
        $this->pgs->definirLider($this->grupo, $lider->id, 'lider');
        $sup = $this->membro('Sup');
        $this->regiao->update(['supervisor_membro_id' => $sup->id]);
        $publico = app(PublicoDaComunicacao::class);

        $this->assertSame([$part->id], $publico->resolver(['pg_id' => $this->grupo->id], $usuario)->pluck('id')->all());
        $this->assertSame([$part->id], $publico->resolver(['pg_regiao_id' => $this->regiao->id], $usuario)->pluck('id')->all());
        $this->assertSame([$lider->id], $publico->resolver(['pg_lideres' => true], $usuario)->pluck('id')->all());
        $this->assertSame([$sup->id], $publico->resolver(['pg_supervisores' => true], $usuario)->pluck('id')->all());
    }

    public function test_isolamento_entre_congregacoes(): void
    {
        $alheia = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR, ['congregacao_id' => null]);

        $this->actingAs($alheia)->get(route('pg.show', $this->grupo))->assertForbidden();
        $this->actingAs($admin)->post(route('pg.participantes.store', $this->grupo), [
            'tipo' => 'visitante', 'pessoa_id' => Visitante::create(['congregacao_id' => $this->filial->id, 'nome' => 'X'])->id,
        ])->assertSessionHasErrors('pessoa_id');
    }

    public function test_paginas_e_pdfs_abrem(): void
    {
        $reuniao = $this->reuniaoComOracao();
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        foreach ([route('pg.index'), route('pg.organizacao'), route('pg.temas.index'), route('pg.arvore'), route('pg.mapa'), route('pg.declarados'),
            route('pg.consolidado'), route('pg.reunioes.pdf', [$this->grupo, $reuniao])] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_edicao_do_pg_muda_os_dados_e_preserva_o_endereco_nao_enviado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $anfitriao = $this->membro('Anfitriã');

        $this->actingAs($admin)->put(route('pg.update', $this->grupo), [
            'congregacao_id' => $this->sede->id, 'nome' => 'Esperança Viva', 'publico' => 'jovens',
            'dia_semana' => 5, 'horario' => '19:30', 'anfitriao_membro_id' => $anfitriao->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->grupo->refresh();
        $this->assertSame('Esperança Viva', $this->grupo->nome);
        $this->assertSame('jovens', $this->grupo->publico);
        $this->assertSame($anfitriao->id, $this->grupo->anfitriao_membro_id);
        $this->assertSame('Rua das Flores, 10', $this->grupo->endereco);
    }

    public function test_ficha_do_pg_entrega_regioes_e_publicos_para_o_formulario(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->get(route('pg.show', $this->grupo))->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->has('regioes', 1)->has('publicos', 5)->where('grupo.regiao_id', $this->regiao->id));
    }

    public function test_gestao_abre_o_formulario_preenchido_para_corrigir(): void
    {
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Saiu Depois')->id, 'entrada' => '2026-01-01', 'saida' => '2026-11-12']);
        $this->pgs->lancar($this->grupo, $this->dados(['pedidos_oracao' => 'Pedido sigiloso']), [$presente->id], $this->membroUsuario());
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->get(route('pg.reunioes.lancar', [$this->grupo, 'data' => '2026-11-11']))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pg/LancarRelatorio')
                ->where('inicial.crentes_maiores_12', 3)
                ->where('inicial.pedidos_oracao', 'Pedido sigiloso')
                ->where('inicial.presentes', [$presente->id])
                ->has('participantes', 1));
    }

    public function test_quem_nao_ve_o_sigilo_corrige_sem_apagar_o_que_nao_viu(): void
    {
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui')->id, 'entrada' => '2026-01-01']);
        $reuniao = $this->pgs->lancar($this->grupo, $this->dados(['pedidos_oracao' => 'Pedido sigiloso', 'obs_presenca' => 'Observação sigilosa']), [$presente->id], $this->membroUsuario());
        $auxiliar = $this->lider(papel: 'auxiliar');

        $this->actingAs($auxiliar)->post(route('portal.pg.lancar', $this->grupo), $this->dados(['crentes_maiores_12' => 9]))->assertSessionHasNoErrors();

        $reuniao->refresh();
        $this->assertSame(12, $reuniao->total);
        $this->assertSame('Pedido sigiloso', $reuniao->pedidos_oracao);
        $this->assertSame('Observação sigilosa', $reuniao->obs_presenca);
        $this->assertSame(1, $reuniao->presencas()->count());
    }

    public function test_quem_nao_ve_o_sigilo_nao_sobrescreve_o_que_nao_viu(): void
    {
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui')->id, 'entrada' => '2026-01-01']);
        $outro = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Noa')->id, 'entrada' => '2026-01-01']);
        $reuniao = $this->pgs->lancar($this->grupo, $this->dados(['pedidos_oracao' => 'Pedido sigiloso', 'obs_presenca' => 'Observação sigilosa']), [$presente->id], $this->membroUsuario());
        $auxiliar = $this->lider(papel: 'auxiliar');

        $this->actingAs($auxiliar)->post(route('portal.pg.lancar', $this->grupo), $this->dados([
            'crentes_maiores_12' => 9,
            'pedidos_oracao' => 'Texto novo',
            'obs_presenca' => 'Texto novo',
            'presentes' => [$outro->id],
        ]))->assertSessionHasNoErrors();

        $reuniao->refresh();
        $this->assertSame(12, $reuniao->total);
        $this->assertSame('Pedido sigiloso', $reuniao->pedidos_oracao);
        $this->assertSame('Observação sigilosa', $reuniao->obs_presenca);
        $this->assertSame([$presente->id], $reuniao->presencas()->pluck('participante_id')->all());
    }

    public function test_quem_nao_ve_o_sigilo_nao_desfaz_reuniao_ja_lancada(): void
    {
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui')->id, 'entrada' => '2026-01-01']);
        $reuniao = $this->pgs->lancar($this->grupo, $this->dados(['pedidos_oracao' => 'Pedido sigiloso']), [$presente->id], $this->membroUsuario());
        $auxiliar = $this->lider(papel: 'auxiliar');

        $this->actingAs($auxiliar)->post(route('portal.pg.lancar', $this->grupo), [
            'data_reuniao' => '2026-11-11',
            'realizada' => false,
            'motivo_nao_realizada' => 'Chuva',
        ])->assertSessionHasErrors('motivo_nao_realizada');

        $reuniao->refresh();
        $this->assertTrue($reuniao->realizada);
        $this->assertSame('Pedido sigiloso', $reuniao->pedidos_oracao);
        $this->assertSame(1, $reuniao->presencas()->count());
    }

    public function test_quem_nao_ve_o_sigilo_lanca_presenca_na_reuniao_que_nao_tinha_acontecido(): void
    {
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui')->id, 'entrada' => '2026-01-01']);
        $reuniao = $this->pgs->lancar($this->grupo, ['data_reuniao' => '2026-11-11', 'realizada' => false, 'motivo_nao_realizada' => 'Chuva'], [], $this->membroUsuario());
        $auxiliar = $this->lider(papel: 'auxiliar');

        $this->actingAs($auxiliar)->post(route('portal.pg.lancar', $this->grupo), $this->dados([
            'pedidos_oracao' => 'Pedido novo',
            'presentes' => [$presente->id],
        ]))->assertSessionHasNoErrors();

        $reuniao->refresh();
        $this->assertTrue($reuniao->realizada);
        $this->assertSame('Pedido novo', $reuniao->pedidos_oracao);
        $this->assertSame(1, $reuniao->presencas()->count());
    }

    public function test_formulario_de_correcao_nao_revela_presenca_de_quem_ja_saiu(): void
    {
        $saiu = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Saiu Antes')->id, 'entrada' => '2026-01-01', 'saida' => '2026-11-05']);
        $this->pgs->lancar($this->grupo, $this->dados(), [$saiu->id], $this->membroUsuario());
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $usuario->givePermissionTo('pequenos-grupos.cadastrar');
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($usuario)->get(route('pg.reunioes.lancar', [$this->grupo, 'data' => '2026-11-11']))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('ve_oracao', false)->has('participantes', 0));

        $this->actingAs($admin)->get(route('pg.reunioes.lancar', [$this->grupo, 'data' => '2026-11-11']))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('ve_oracao', true)->has('participantes', 1));
    }

    public function test_formulario_de_correcao_nao_entrega_sigilo_a_quem_nao_ve(): void
    {
        $this->pgs->lancar($this->grupo, $this->dados(['pedidos_oracao' => 'Pedido sigiloso', 'obs_presenca' => 'Observação sigilosa']), [], $this->membroUsuario());
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $usuario->givePermissionTo('pequenos-grupos.cadastrar');

        $this->actingAs($usuario)->get(route('pg.reunioes.lancar', [$this->grupo, 'data' => '2026-11-11']))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('ve_oracao', false)->where('inicial.pedidos_oracao', null)->where('inicial.obs_presenca', null));
    }

    public function test_formulario_e_lancamento_ficam_dentro_da_congregacao(): void
    {
        $alheia = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR, ['congregacao_id' => $this->filial->id]);
        $alheia->syncRoles(Permissoes::PAPEL_SECRETARIA);
        $alheia->givePermissionTo('pequenos-grupos.cadastrar');

        $this->actingAs($alheia->fresh())->get(route('pg.reunioes.lancar', $this->grupo))->assertForbidden();
        $this->actingAs($alheia->fresh())->post(route('pg.reunioes.store', $this->grupo), $this->dados())->assertForbidden();
    }

    public function test_tema_de_outra_congregacao_nao_entra_no_relatorio(): void
    {
        $tema = PgTema::create(['congregacao_id' => $this->filial->id, 'data' => '2026-11-01', 'titulo' => 'Alheio']);
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->post(route('pg.reunioes.store', $this->grupo), $this->dados(['tema_id' => $tema->id]))->assertSessionHasErrors('tema_id');
        $this->assertSame(0, PgReuniao::count());
    }

    private function grupoDaFilial(): PequenoGrupo
    {
        return PequenoGrupo::create(['congregacao_id' => $this->filial->id, 'nome' => 'Filial PG', 'inicio_em' => '2026-01-01']);
    }

    public function test_lista_de_relatorios_filtra_e_fica_na_congregacao(): void
    {
        $outro = $this->novoGrupo('Outro');
        $this->reuniaoComOracao();
        PgReuniao::create(['pequeno_grupo_id' => $outro->id, 'data' => '2026-11-04', 'realizada' => false, 'motivo_nao_realizada' => 'Chuva']);
        PgReuniao::create(['pequeno_grupo_id' => $this->grupoDaFilial()->id, 'data' => '2026-11-04']);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($secretaria)->get(route('pg.relatorios.index'))
            ->assertInertia(fn ($p) => $p->component('Pg/Relatorios')->where('reunioes.total', 2));
        $this->actingAs($secretaria)->get(route('pg.relatorios.index', ['realizada' => 'nao']))
            ->assertInertia(fn ($p) => $p->where('reunioes.total', 1)->where('reunioes.data.0.pg', 'Outro'));
        $this->actingAs($secretaria)->get(route('pg.relatorios.index', ['pequeno_grupo_id' => $this->grupo->id, 'de' => '2026-11-10']))
            ->assertInertia(fn ($p) => $p->where('reunioes.total', 1));

        $alheia = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $this->actingAs($alheia)->get(route('pg.relatorios.index', ['pequeno_grupo_id' => $this->grupo->id]))
            ->assertInertia(fn ($p) => $p->where('reunioes.total', 0));
    }

    public function test_busca_de_relatorios_escapa_curinga_e_nao_olha_o_sigilo(): void
    {
        $this->reuniaoComOracao();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($secretaria)->get(route('pg.relatorios.index', ['busca' => '%']))->assertInertia(fn ($p) => $p->where('reunioes.total', 0));
        $this->actingAs($secretaria)->get(route('pg.relatorios.index', ['busca' => 'sigiloso']))->assertInertia(fn ($p) => $p->where('reunioes.total', 0));
        $this->actingAs($secretaria)->get(route('pg.relatorios.index', ['busca' => 'Esper']))->assertInertia(fn ($p) => $p->where('reunioes.total', 1));
    }

    public function test_leitura_do_relatorio_segue_a_regra_da_oracao(): void
    {
        $reuniao = $this->reuniaoComOracao();
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui')->id, 'entrada' => '2026-01-01']);
        $reuniao->presencas()->create(['participante_id' => $presente->id]);

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))->get(route('pg.relatorios.show', $reuniao))
            ->assertInertia(fn ($p) => $p->component('Pg/Relatorio')->where('reuniao.pedidos_oracao', 'Pedido sigiloso')->where('reuniao.presentes', ['Rui']));
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->get(route('pg.relatorios.show', $reuniao))
            ->assertInertia(fn ($p) => $p->where('reuniao.pedidos_oracao', null)->where('reuniao.obs_presenca', null)->where('reuniao.presentes', []));
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]))
            ->get(route('pg.relatorios.show', $reuniao))->assertForbidden();
    }

    public function test_lista_de_participantes_calcula_ultima_reuniao_e_destaca_quem_sumiu(): void
    {
        $sumiu = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Sumido')->id, 'entrada' => '2026-01-01', 'observacoes' => 'Nota sigilosa']);
        $veio = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Veio')->id, 'entrada' => '2026-01-01']);
        PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Novato')->id, 'entrada' => '2026-11-10']);
        PgParticipante::create(['pequeno_grupo_id' => $this->grupoDaFilial()->id, 'membro_id' => $this->membro('Alheio')->id, 'entrada' => '2026-01-01']);
        PgReuniao::create(['pequeno_grupo_id' => $this->grupo->id, 'data' => '2026-10-17'])->presencas()->create(['participante_id' => $veio->id]);
        PgReuniao::create(['pequeno_grupo_id' => $this->grupo->id, 'data' => '2026-10-16'])->presencas()->create(['participante_id' => $sumiu->id]);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($secretaria)->get(route('pg.participantes.index'))
            ->assertInertia(fn ($p) => $p->component('Pg/Participantes')->where('participantes.total', 3)
                ->where('participantes.data.0.nome', 'Novato')->where('participantes.data.0.ausente', false)->where('participantes.data.0.ultima_reuniao', null)
                ->where('participantes.data.1.nome', 'Sumido')->where('participantes.data.1.ausente', true)->where('participantes.data.1.ultima_reuniao', '2026-10-16')
                ->where('participantes.data.1.observacoes', null)
                ->where('participantes.data.2.nome', 'Veio')->where('participantes.data.2.ausente', false));

        $this->actingAs($secretaria)->get(route('pg.participantes.index', ['busca' => 'Sumi']))
            ->assertInertia(fn ($p) => $p->where('participantes.total', 1));
        $this->actingAs($secretaria)->get(route('pg.participantes.index', ['busca' => '_']))
            ->assertInertia(fn ($p) => $p->where('participantes.total', 0));
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]))
            ->get(route('pg.participantes.index'))
            ->assertInertia(fn ($p) => $p->where('participantes.total', 1)->where('participantes.data.0.nome', 'Alheio'));
    }

    public function test_observacao_do_participante_e_de_quem_administra_e_nao_cruza_congregacao(): void
    {
        $participante = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui')->id, 'entrada' => '2026-01-01']);
        $dados = ['observacoes' => 'Precisa de visita'];

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->put(route('pg.participantes.observacao', $participante), $dados)->assertForbidden();

        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $alheio->givePermissionTo('pequenos-grupos.editar');
        $this->actingAs($alheio->fresh())->put(route('pg.participantes.observacao', $participante), $dados)->assertForbidden();
        $this->assertNull($participante->fresh()->observacoes);

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))->put(route('pg.participantes.observacao', $participante), $dados)->assertSessionHasNoErrors();
        $this->assertSame('Precisa de visita', $participante->fresh()->observacoes);
    }

    public function test_lista_de_lideres_filtra_nao_expoe_telefone_e_fica_na_congregacao(): void
    {
        $lider = $this->membro('Lia', ['celular' => '65999990000']);
        $this->pgs->definirLider($this->grupo, $lider->id, 'lider');
        $outra = Membro::create(['congregacao_id' => $this->filial->id, 'nome' => 'Fora', 'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial]);
        $this->pgs->definirLider($this->grupoDaFilial(), $outra->id, 'lider');
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);

        $resposta = $this->actingAs($secretaria)->get(route('pg.lideres.index', ['regiao_id' => $this->regiao->id, 'busca' => 'Li']));
        $resposta->assertInertia(fn ($p) => $p->component('Pg/Lideres')->where('lideres.total', 1)->where('lideres.data.0.nome', 'Lia'));
        $this->assertStringNotContainsString('65999990000', $resposta->getContent());

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]))
            ->get(route('pg.lideres.index'))
            ->assertInertia(fn ($p) => $p->where('lideres.total', 1)->where('lideres.data.0.nome', 'Fora'));
    }

    public function test_pdf_traz_lider_da_data_e_presentes_so_para_quem_ve(): void
    {
        $antigo = $this->membro('Titular Antigo');
        PgLider::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $antigo->id, 'papel' => 'lider', 'inicio' => '2026-01-01', 'fim' => '2026-11-12']);
        PgLider::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Titular Novo')->id, 'papel' => 'lider', 'inicio' => '2026-11-12']);
        $reuniao = $this->reuniaoComOracao();
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui Presente')->id, 'entrada' => '2026-01-01']);
        $reuniao->presencas()->create(['participante_id' => $presente->id]);
        $this->grupo->load('lideres.membro');

        $this->assertSame('Titular Antigo', $this->grupo->liderEm('2026-11-11')?->membro?->nome);
        $this->assertSame('Titular Novo', $this->grupo->liderEm('2026-11-13')?->membro?->nome);

        $html = fn (bool $ve): string => view('pdf.relatorio-pg', [
            'reuniao' => $reuniao, 'grupo' => $this->grupo, 'lider' => 'Titular Antigo', 'veOracao' => $ve,
            'presentes' => $ve ? $reuniao->load(PgReuniao::COM_PRESENTES)->nomesDosPresentes() : [],
        ])->render();

        $this->assertStringContainsString('Rui Presente', $html(true));
        $this->assertStringContainsString('Titular Antigo', $html(false));
        $this->assertStringNotContainsString('Rui Presente', $html(false));

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->get(route('pg.reunioes.pdf', [$this->grupo, $reuniao]))->assertOk();
    }

    private function reuniaoComPresente(): PgReuniao
    {
        $reuniao = $this->reuniaoComOracao();
        $presente = PgParticipante::create(['pequeno_grupo_id' => $this->grupo->id, 'membro_id' => $this->membro('Rui Presente')->id, 'entrada' => '2026-01-01']);
        $reuniao->presencas()->create(['participante_id' => $presente->id]);
        $this->pgs->definirLider($this->grupo, $this->membro('Lia Titular')->id, 'lider');

        return $reuniao;
    }

    public function test_excel_leva_lider_regiao_tema_e_presenca_so_para_quem_ve(): void
    {
        Excel::fake();
        $this->reuniaoComPresente();

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))
            ->get(route('pg.excel', ['de' => '2026-11-01', 'ate' => '2026-11-30']))->assertOk();
        Excel::assertDownloaded('reunioes-pg.xlsx', function (TabelaExport $export): bool {
            $conteudo = json_encode($export->array(), JSON_UNESCAPED_UNICODE);

            return str_contains($conteudo, 'Rui Presente') && str_contains($conteudo, 'Lia Titular') && str_contains($conteudo, 'Norte') && ! str_contains($conteudo, 'sigilos');
        });

        Excel::fake();
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))
            ->get(route('pg.excel', ['de' => '2026-11-01', 'ate' => '2026-11-30']))->assertOk();
        Excel::assertDownloaded('reunioes-pg.xlsx', function (TabelaExport $export): bool {
            $conteudo = json_encode($export->array(), JSON_UNESCAPED_UNICODE);

            return ! str_contains($conteudo, 'Rui Presente') && ! str_contains($conteudo, 'Lista de presença') && str_contains($conteudo, 'Lia Titular');
        });
    }

    public function test_excel_e_periodo_ficam_na_congregacao(): void
    {
        Excel::fake();
        $this->reuniaoComOracao();
        $alheia = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);

        $this->actingAs($alheia)->get(route('pg.excel', ['de' => '2026-11-01', 'ate' => '2026-11-30', 'regiao_id' => $this->regiao->id]))->assertOk();
        Excel::assertDownloaded('reunioes-pg.xlsx', fn (TabelaExport $export): bool => ! str_contains(json_encode($export->array()), 'Esperan'));

        $this->actingAs($alheia)->get(route('pg.excel', ['de' => '2026-11-30', 'ate' => '2026-11-01']))->assertSessionHasErrors('ate');
    }

    public function test_consolidado_filtra_por_regiao_e_rede_e_soma(): void
    {
        $outraRede = PgRede::create(['congregacao_id' => $this->sede->id, 'nome' => 'Outra']);
        $sul = $outraRede->regioes()->create(['nome' => 'Sul']);
        $usuario = User::factory()->create();
        $this->pgs->lancar($this->grupo, $this->dados(), [], $usuario);
        $this->pgs->lancar($this->novoGrupo('Sulista', $sul), $this->dados(['crentes_maiores_12' => 10]), [], $usuario);
        $relatorios = app(RelatoriosDePg::class);

        $this->assertSame(6, $relatorios->consolidado($this->sede->id, '2026-11-01', '2026-11-30', $this->regiao->id)[0]['total']);
        $this->assertSame(13, $relatorios->consolidado($this->sede->id, '2026-11-01', '2026-11-30', null, $outraRede->id)[0]['total']);
        $this->assertCount(0, $relatorios->consolidado($this->filial->id, '2026-11-01', '2026-11-30', $this->regiao->id));

        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $this->actingAs($admin)->get(route('pg.consolidado', ['de' => '2026-11-01', 'ate' => '2026-11-30', 'rede_id' => $outraRede->id]))->assertOk();
        $this->actingAs($admin)->get(route('pg.consolidado', ['de' => '', 'ate' => '']))->assertOk();
    }

    public function test_lista_de_pgs_filtra_busca_e_fica_na_congregacao(): void
    {
        $this->novoGrupo('Outro');
        $this->pgs->definirLider($this->grupo, $this->membro('Lia Titular')->id, 'lider');
        $this->grupoDaFilial();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($secretaria)->get(route('pg.index'))->assertInertia(fn ($p) => $p->where('grupos.total', 2));
        $this->actingAs($secretaria)->get(route('pg.index', ['busca' => 'Lia']))
            ->assertInertia(fn ($p) => $p->where('grupos.total', 1)->where('grupos.data.0.nome', 'Esperança'));
        $this->actingAs($secretaria)->get(route('pg.index', ['busca' => '%']))->assertInertia(fn ($p) => $p->where('grupos.total', 0));
        $this->actingAs($secretaria)->get(route('pg.index', ['status' => 'encerrado']))->assertInertia(fn ($p) => $p->where('grupos.total', 0));
    }

    public function test_coordenadas_vem_em_par_e_nao_chegam_a_quem_nao_ve_o_endereco(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $base = ['congregacao_id' => $this->sede->id, 'nome' => 'Esperança', 'publico' => 'geral'];

        $this->actingAs($admin)->put(route('pg.update', $this->grupo), [...$base, 'lat' => '-15.6'])->assertSessionHasErrors('lng');
        $this->actingAs($admin)->put(route('pg.update', $this->grupo), [...$base, 'lat' => '-15.6', 'lng' => '-56.1'])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(-15.6, (float) $this->grupo->fresh()->lat, 0.001);

        $this->actingAs($admin)->get(route('pg.show', $this->grupo))
            ->assertInertia(fn ($p) => $p->where('ve_endereco', true)->whereNot('grupo.lat', null));
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->get(route('pg.show', $this->grupo))
            ->assertInertia(fn ($p) => $p->where('grupo.lat', null)->where('grupo.lng', null));
    }

    public function test_regiao_de_outra_congregacao_nao_entra_no_pg(): void
    {
        $alheia = PgRede::create(['congregacao_id' => $this->filial->id, 'nome' => 'Fora'])->regioes()->create(['nome' => 'Fora']);

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))->put(route('pg.update', $this->grupo), [
            'congregacao_id' => $this->sede->id, 'nome' => 'X', 'publico' => 'geral', 'regiao_id' => $alheia->id,
        ])->assertSessionHasErrors('regiao_id');
    }

    private function pdf(string $nome = 'material.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nome, 100, 'application/pdf');
    }

    public function test_tema_guarda_pre_e_pos_e_recusa_outro_tipo_e_excesso(): void
    {
        Storage::fake(config('filesystems.default'));
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $base = ['congregacao_id' => $this->sede->id, 'data_tema' => '2026-11-10', 'titulo' => 'Graça'];

        $this->actingAs($admin)->post(route('pg.temas.store'), [...$base, 'material_antes' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('material_antes');
        $this->actingAs($admin)->post(route('pg.temas.store'), [...$base, 'material_depois' => UploadedFile::fake()->create('x.pdf', 30000, 'application/pdf')])->assertSessionHasErrors('material_depois');
        $this->actingAs($admin)->post(route('pg.temas.store'), [...$base, 'material_antes' => $this->pdf(), 'material_depois' => $this->pdf()])->assertSessionHasNoErrors();

        $tema = PgTema::query()->sole();
        Storage::disk()->assertExists($tema->material_antes);
        $this->assertStringStartsWith(trim((string) config('ibpaz.storage.prefixo'), '/').'/pg-temas/', $tema->material_depois);

        $antigo = $tema->material_antes;
        $this->actingAs($admin)->put(route('pg.temas.update', $tema), ['data_tema' => '2026-11-12', 'titulo' => 'Graça viva', 'material_antes' => $this->pdf()])->assertSessionHasNoErrors();

        $tema->refresh();
        $this->assertSame('Graça viva', $tema->titulo);
        $this->assertNotSame($antigo, $tema->material_antes);
        Storage::disk()->assertMissing($antigo);
    }

    public function test_tema_em_uso_nao_sai_e_livre_leva_os_arquivos(): void
    {
        Storage::fake(config('filesystems.default'));
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $this->actingAs($admin)->post(route('pg.temas.store'), ['congregacao_id' => $this->sede->id, 'data_tema' => '2026-11-10', 'titulo' => 'Livre', 'material' => $this->pdf()]);
        $livre = PgTema::query()->sole();
        $usado = PgTema::create(['congregacao_id' => $this->sede->id, 'data' => '2026-11-03', 'titulo' => 'Usado']);
        $reuniao = PgReuniao::create(['pequeno_grupo_id' => $this->grupo->id, 'data' => '2026-11-04', 'tema_id' => $usado->id]);

        $this->actingAs($admin)->delete(route('pg.temas.destroy', $usado))->assertSessionHasErrors('tema');
        $this->assertSame($usado->id, $reuniao->fresh()->tema_id);

        $this->actingAs($admin)->delete(route('pg.temas.destroy', $livre))->assertSessionHasNoErrors();
        $this->assertNull(PgTema::find($livre->id));
        Storage::disk()->assertMissing($livre->material_pdf);
    }

    public function test_tema_de_outra_congregacao_nao_se_edita_nem_se_exclui(): void
    {
        $tema = PgTema::create(['congregacao_id' => $this->sede->id, 'data' => '2026-11-03', 'titulo' => 'Nosso']);
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $alheio->givePermissionTo(['pequenos-grupos.editar', 'pequenos-grupos.deletar']);

        $this->actingAs($alheio->fresh())->put(route('pg.temas.update', $tema), ['data_tema' => '2026-11-03', 'titulo' => 'Trocado'])->assertForbidden();
        $this->actingAs($alheio->fresh())->delete(route('pg.temas.destroy', $tema))->assertForbidden();
        $this->actingAs($alheio->fresh())->get(route('pg.temas.index'))->assertInertia(fn ($p) => $p->has('temas', 0));
        $this->assertSame('Nosso', $tema->fresh()->titulo);
    }

    public function test_regiao_edita_troca_supervisor_e_so_sai_sem_pg(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sup = $this->membro('Sup');

        $this->actingAs($admin)->put(route('pg.regioes.update', $this->regiao), ['nome' => 'Centro', 'supervisor_membro_id' => $sup->id])->assertSessionHasNoErrors();
        $this->assertSame($sup->id, $this->regiao->fresh()->supervisor_membro_id);

        $fora = Membro::create(['congregacao_id' => $this->filial->id, 'nome' => 'Fora', 'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial]);
        $this->actingAs($admin)->put(route('pg.regioes.update', $this->regiao), ['nome' => 'Centro', 'supervisor_membro_id' => $fora->id])->assertSessionHasErrors('supervisor_membro_id');

        $this->actingAs($admin)->delete(route('pg.regioes.destroy', $this->regiao))->assertSessionHasErrors('regiao');
        $this->grupo->delete();
        $this->actingAs($admin)->delete(route('pg.regioes.destroy', $this->regiao))->assertSessionHasErrors('regiao');

        $vazia = $this->regiao->rede->regioes()->create(['nome' => 'Vazia']);
        $this->actingAs($admin)->delete(route('pg.regioes.destroy', $vazia))->assertSessionHasNoErrors();
        $this->assertNull(PgRegiao::find($vazia->id));
    }

    public function test_regiao_de_outra_congregacao_nao_se_edita(): void
    {
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $alheio->givePermissionTo(['pequenos-grupos.editar', 'pequenos-grupos.deletar']);

        $this->actingAs($alheio->fresh())->put(route('pg.regioes.update', $this->regiao), ['nome' => 'Trocada'])->assertForbidden();
        $this->actingAs($alheio->fresh())->delete(route('pg.regioes.destroy', $this->regiao))->assertForbidden();
    }

    public function test_excluir_a_pessoa_anfitria_limpa_as_coordenadas(): void
    {
        $anfitria = $this->membro('Anfitriã');
        $this->grupo->update(['anfitriao_membro_id' => $anfitria->id, 'lat' => '-15.6', 'lng' => '-56.1']);

        VinculosDePessoa::anonimizar('membro_id', $anfitria->id);

        $this->grupo->refresh();
        $this->assertNull($this->grupo->lat);
        $this->assertNull($this->grupo->lng);
    }
}
