<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\Permissoes;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Support\SessionKey;
use Mockery;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class FilaHttpTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_visitante_e_mandado_para_o_login(): void
    {
        $this->get(route('pre-cadastros.index'))->assertRedirect(route('login'));
    }

    public function test_lider_de_departamento_recebe_403(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)->get(route('pre-cadastros.index'))->assertForbidden();
    }

    public function test_secretaria_ve_a_fila(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create(['nome' => 'Laíze Santos']);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('PreCadastros/Index')
                ->has('propostas.data', 1)
                ->where('propostas.data.0.nome', 'Laíze Santos')
                ->has('estatisticas')
                ->has('opcoes.status')
                ->has('opcoes.origens')
            );
    }

    public function test_filtro_por_origem(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->daImportacao('ficha-1.xls#5')->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create();

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index', ['origem' => OrigemPreCadastro::Importacao->value]))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->has('propostas.data', 1));
    }

    public function test_busca_por_cpf_ignora_a_mascara(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        // Uma segunda proposta com CPF diferente: sem ela, `has('propostas.data', 1)`
        // passaria mesmo que o filtro `busca` fosse ignorado por completo — o
        // teste provaria "nao quebra nada", nao "discrimina".
        PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '06361063909']);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index', ['busca' => '004.743.301-92']))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->has('propostas.data', 1)
                ->where('propostas.data.0.cpf', '00474330192')
            );
    }

    public function test_detalhe_de_proposta_de_atualizacao_traz_o_comparativo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        // `data_nascimento` e `email` sao preenchidos com valores aleatorios
        // tanto por PreCadastroFactory quanto por MembroFactory — sem fixa-
        // los aqui, os dois nascem diferentes por acaso e o comparativo
        // ganha diffs que nao tem nada a ver com o que o teste quer provar.
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'celular' => '65999999999',
            'data_nascimento' => '1990-05-10',
            'email' => 'laize@example.com',
        ]);
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'celular' => '65988887777',
            'data_nascimento' => '1990-05-10',
            'email' => 'laize@example.com',
        ]);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.show', $proposta))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('PreCadastros/Show')
                ->where('proposta.eh_atualizacao', true)
                // So o que mudou entra no comparativo — nome igual fica de fora.
                ->has('comparativo', 1)
                ->where('comparativo.0.campo', 'celular')
                ->where('comparativo.0.atual', '65999999999')
                ->where('comparativo.0.proposto', '65988887777')
            );
    }

    /**
     * Correcao 2 (Task 9): `pre_cadastros` guarda CPF, endereco e foto de um
     * formulario publico sem autenticacao. `show()` tem que logar o acesso no
     * mesmo padrao de `MembroController::show()`, com log name `pre-cadastro`
     * — e nao `membro`, que e outro assunto.
     */
    public function test_show_registra_log_de_visualizacao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()->create();

        $this->actingAs($secretaria)->get(route('pre-cadastros.show', $proposta))->assertOk();

        $atividade = Activity::query()
            ->where('log_name', 'pre-cadastro')
            ->where('subject_type', PreCadastro::class)
            ->where('subject_id', $proposta->id)
            ->where('description', 'Ficha completa visualizada')
            ->first();

        $this->assertNotNull($atividade, 'Esperava um registro de atividade para a visualizacao da ficha.');
        $this->assertSame($secretaria->id, $atividade->causer_id);
    }

    public function test_aprovar_cria_o_membro_e_avisa(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertRedirect()
            // `assertSessionHas('toast...')` conferia so o que o Laravel
            // guardou na sessao — nunca o que o Inertia de fato publica em
            // `page.flash` (o que `router.on('flash', ...)` le no cliente).
            // Achado da revisao final: o controller usava `->with('toast',
            // ...)`, que nunca alcanca `page.flash`; a asserção antiga
            // passava mesmo sem o toast aparecer pra ninguem.
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSame(1, Membro::count());
    }

    public function test_aprovar_com_cpf_conflitante_volta_com_erro_e_nao_cria(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membroExistente = Membro::factory()->for($sede)->create([
            'nome' => 'Joana Alves',
            'cpf' => '00474330192',
        ]);
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertRedirect()
            ->assertSessionHasErrors(['cpf'])
            // Finding 5 da revisao final: a spec promete "vincular em vez de
            // duplicar" quando a aprovacao esbarra num CPF ja cadastrado —
            // `Show.vue` usa este flash pra renderizar o link ao lado do
            // erro, em vez de so nomear o conflito.
            ->assertInertiaFlash('conflitoCpf', [
                'membro_id' => $membroExistente->id,
                'membro_nome' => 'Joana Alves',
            ]);

        $this->assertSame(1, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    /**
     * Correcao 1 (Task 9): o service lanca tres excecoes, nao so
     * `ConflitoDeCpf` — o controller captura a base `FalhaAoAprovarProposta`
     * e este e o segundo dos tres caminhos que precisam ir para o HTTP, nao
     * so o de CPF.
     */
    public function test_aprovar_com_ficha_alvo_indisponivel_volta_com_erro_e_nao_atualiza(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $membro->delete();

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
        ]);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertRedirect()
            ->assertSessionHasErrors(['aprovacao']);

        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    /**
     * Correcao 1 (Task 9): terceiro caminho — falha ao copiar a foto para o
     * disco de destino. Mesma tecnica de mock de `AprovacaoTest` (Task 8):
     * forca `put()` a devolver false no disco de destino.
     */
    public function test_aprovar_com_falha_ao_mover_foto_volta_com_erro_e_nao_cria(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        config(['filesystems.default' => 'local']);

        $disco = Mockery::mock(Filesystem::class);
        $disco->shouldReceive('exists')->once()->with('privado/foto.jpg')->andReturnTrue();
        $disco->shouldReceive('get')->once()->with('privado/foto.jpg')->andReturn('conteudo-da-foto');
        $disco->shouldReceive('put')->once()->andReturnFalse();
        $disco->shouldNotReceive('delete');

        Storage::shouldReceive('disk')->with('local')->andReturn($disco);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'cpf' => '00474330192',
            'foto' => 'privado/foto.jpg',
        ]);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertRedirect()
            ->assertSessionHasErrors(['aprovacao']);

        $this->assertSame(0, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    public function test_recusar_exige_motivo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.recusar', $proposta), [])
            ->assertSessionHasErrors(['motivo_recusa']);
    }

    /**
     * R14-6 da revisao de seguranca: `garantirPodeRecusar()` so tinha o
     * lado positivo pinado (aceita `Quarentena`) — nada provava que ela
     * continua recusando `Pendente` colocando `Aprovado`/`Recusado` fora do
     * alcance. Sem este teste, apagar a checagem inteira de `recusar()` nao
     * quebraria nenhum teste, e uma proposta ja aprovada poderia ser
     * re-carimbada `Recusado` com um `motivo_recusa` novo — corrompendo a
     * trilha de auditoria (`revisado_por`/`revisado_em`) enquanto o
     * `Membro` que a aprovacao criou continua existindo, intocado.
     */
    public function test_recusar_proposta_ja_resolvida_devolve_404(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()
            ->comStatus(StatusPreCadastro::Aprovado)
            ->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.recusar', $proposta), ['motivo_recusa' => 'Tentativa indevida.'])
            ->assertNotFound();

        $proposta->refresh();
        $this->assertSame(StatusPreCadastro::Aprovado, $proposta->status);
        $this->assertNull($proposta->motivo_recusa);
    }

    public function test_aprovar_proposta_ja_resolvida_devolve_404(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()
            ->comStatus(StatusPreCadastro::Aprovado)
            ->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertNotFound();
    }

    /**
     * Revisao de seguranca (rodada 4): sem esta contagem, uma proposta em
     * quarentena existe no banco mas nunca aparece pra secretaria — o filtro
     * de status da fila abre em "Pendente" por padrao (`index()`), entao ela
     * so acha a duplicata trocando o filtro manualmente. A contagem e o que
     * avisa que ha algo pra procurar.
     */
    public function test_estatisticas_contam_propostas_em_quarentena(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->comStatus(StatusPreCadastro::Quarentena)->create();
        PreCadastro::factory()->for($sede, 'congregacao')->comStatus(StatusPreCadastro::Quarentena)->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create();

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('estatisticas.em_quarentena', 2)
                ->where('estatisticas.pendentes', 1)
            );
    }

    /**
     * Revisao de seguranca (rodada 4): uma proposta em quarentena precisa
     * sair de limbo. Aprovar continua bloqueado (ver o teste seguinte) —
     * recusar e o jeito de a secretaria resolver a duplicata depois de
     * comparar as duas.
     */
    public function test_proposta_em_quarentena_pode_ser_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $proposta = PreCadastro::factory()
            ->for($sede, 'congregacao')
            ->comStatus(StatusPreCadastro::Quarentena)
            ->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.recusar', $proposta), ['motivo_recusa' => 'CPF já tem proposta pendente.'])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        $proposta->refresh();
        $this->assertSame(StatusPreCadastro::Recusado, $proposta->status);
        $this->assertSame('CPF já tem proposta pendente.', $proposta->motivo_recusa);
    }

    /**
     * Revisao de seguranca (rodada 4): aprovar uma quarentena promoveria uma
     * segunda ficha para o mesmo CPF da proposta pendente que causou a
     * quarentena — `AprovarPreCadastro::garantirCpfLivre()` so confere
     * unicidade contra `membros`, nunca contra outra linha de
     * `pre_cadastros`, entao esse conflito passaria batido pelo service sem
     * este bloqueio no controller.
     */
    public function test_proposta_em_quarentena_nao_pode_ser_aprovada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $proposta = PreCadastro::factory()
            ->for($sede, 'congregacao')
            ->comStatus(StatusPreCadastro::Quarentena)
            ->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertNotFound();

        $this->assertSame(0, Membro::count());
        $this->assertSame(StatusPreCadastro::Quarentena, $proposta->fresh()?->status);
    }

    public function test_lote_aprova_os_selecionados(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $a = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        $b = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '06361063909']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => [$a->id, $b->id]])
            ->assertRedirect();

        $this->assertSame(2, Membro::count());
    }

    public function test_lote_exige_pelo_menos_um_id(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => []])
            ->assertSessionHasErrors(['ids']);
    }

    public function test_usuario_preso_a_uma_congregacao_nao_ve_a_fila_das_outras(): void
    {
        // Mesmo recorte do modulo de Membros: quem esta preso a uma
        // congregacao nunca ve as demais, nem passando id na querystring.
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        // `veTodasCongregacoes()` (User.php:109) devolve true quando
        // `congregacao_id` e null OU o papel e administrador/pastor. Uma
        // secretaria presa a sede cai no ramo restrito.
        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $sede->id],
        );

        PreCadastro::factory()->for($filial, 'congregacao')->create();

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->has('propostas.data', 0));
    }

    /**
     * Complementa o teste acima: o recorte na listagem nao basta sozinho — o
     * id vem na URL e "autoriza-se" a si mesmo se `garantirAcesso()` nao
     * checar de novo em `show()`/`aprovar()`/`recusar()`.
     */
    public function test_usuario_preso_a_uma_congregacao_nao_abre_proposta_de_outra_pelo_id(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $sede->id],
        );

        $propostaDeFora = PreCadastro::factory()->for($filial, 'congregacao')->create();

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.show', $propostaDeFora))
            ->assertForbidden();
    }

    /**
     * Correcao da revisao (Task 9): `garantirAcesso()` responde 403, igual
     * a `MembroController::garantirAcesso()` para a mesma checagem numa
     * ficha mais sensivel — nao faz sentido a dupla responder 404 aqui e
     * 403 la para a mesma pergunta de acesso.
     */
    public function test_lote_nao_aprova_proposta_de_outra_congregacao_mesmo_enviando_o_id(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $sede->id],
        );

        $propostaDeFora = PreCadastro::factory()->for($filial, 'congregacao')->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => [$propostaDeFora->id]])
            ->assertRedirect();

        // `lote()` filtra pelo recorte de congregacao antes de chegar no
        // service — um id de fora nunca vira Membro, mesmo passando pela
        // validacao do FormRequest (que so garante que o id existe na
        // tabela, sem saber de quem e a congregacao).
        $this->assertSame(0, Membro::count());
    }

    /**
     * Correcao da revisao (Task 9): sem isto, ids que o recorte filtra
     * (outra congregacao, ou ja resolvidos entre o clique e o envio) somem
     * do total sem aviso — o mesmo "48 de 50 silenciosos" que o comentario
     * de `lote()` promete evitar para conflitos de aprovacao, mas nao
     * cobria para ids que nem chegam a ser tentados.
     */
    public function test_lote_avisa_quando_algum_id_fica_fora_do_recorte(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $sede->id],
        );

        $daCasa = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        $deFora = PreCadastro::factory()->for($filial, 'congregacao')->create(['cpf' => '06361063909']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => [$daCasa->id, $deFora->id]])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertSame(1, Membro::count());

        $mensagem = (string) session(SessionKey::FLASH_DATA.'.toast.message');
        $this->assertStringContainsString('1 ficha(s) aprovada(s).', $mensagem);
        $this->assertStringContainsString('1 ficha(s) fora do alcance', $mensagem);
    }

    /**
     * Finding 2 da revisao final: `lote()` monta `$resultado->conflitos` com
     * `{id, nome, motivo}` para cada proposta que esbarrou num conflito, mas
     * nada em `resources/js` lia `flash.conflitos` — a secretaria via so a
     * contagem no toast. `PreCadastros/Index.vue` passou a renderizar a
     * lista; este teste prova que o dado chega no flash com a forma certa.
     */
    public function test_lote_reporta_os_conflitos_no_flash(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['nome' => 'Joana Alves', 'cpf' => '00474330192']);

        $semConflito = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '06361063909']);
        $comConflito = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'nome' => 'Joana A. Souza',
            'cpf' => '00474330192',
        ]);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => [$semConflito->id, $comConflito->id]])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('conflitos.0.id', $comConflito->id)
            ->assertInertiaFlash('conflitos.0.nome', 'Joana A. Souza');

        // 1 membro pre-existente (Joana Alves) + 1 aprovado do lote
        // (`$semConflito`) — `$comConflito` esbarrou no CPF e nunca virou
        // `Membro`.
        $this->assertSame(2, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $comConflito->fresh()?->status);
    }

    /**
     * Correcao da revisao (Task 9): sem escapar `%`/`_`, um `_` na busca
     * vira curinga de "qualquer caractere" no LIKE — "Ana_Paula" acharia
     * "AnaXPaula" tambem. Nao e injecao (os bindings continuam
     * parametrizados), mas destroi a precisao da busca.
     */
    public function test_busca_escapa_curingas_do_like(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create(['nome' => 'Ana_Paula']);
        PreCadastro::factory()->for($sede, 'congregacao')->create(['nome' => 'AnaXPaula']);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index', ['busca' => 'Ana_Paula']))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->has('propostas.data', 1)
                ->where('propostas.data.0.nome', 'Ana_Paula')
            );
    }
}
