<?php

namespace Tests\Feature\Agenda;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusTarefa;
use App\Enums\TipoCongregacao;
use App\Enums\TipoProgramacao;
use App\Models\Congregacao;
use App\Models\Departamento;
use App\Models\Membro;
use App\Models\Programacao;
use App\Models\ProgramacaoSerie;
use App\Models\Setor;
use App\Models\Tarefa;
use App\Models\User;
use App\Models\Visitante;
use App\Services\DispararLembretes;
use App\Services\GerarOcorrencias;
use App\Services\VidaDoMembro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AgendaETarefasTest extends TestCase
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

    private function serie(array $atributos = []): ProgramacaoSerie
    {
        return ProgramacaoSerie::create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Culto da noite',
            'tipo' => TipoProgramacao::Culto, 'frequencia' => 'semanal', 'dia_semana' => 0,
            'hora_inicio' => '19:00', 'inicio' => now()->toDateString(), 'ativa' => true, ...$atributos,
        ]);
    }

    private function membro(string $nome = 'Ana Lima'): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => $nome,
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
    }

    private function tarefa(User $autor, array $atributos = []): Tarefa
    {
        return Tarefa::create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Renovar seguro',
            'criado_por' => $autor->id, 'status' => StatusTarefa::AFazer, ...$atributos,
        ]);
    }

    public function test_serie_semanal_gera_doze_meses_de_domingos(): void
    {
        $this->travelTo('2026-11-02 12:00:00');
        $serie = $this->serie();

        $criadas = app(GerarOcorrencias::class)->gerar($serie);

        $this->assertGreaterThanOrEqual(52, $criadas);
        $this->assertLessThanOrEqual(53, $criadas);
        $this->assertSame(0, $serie->ocorrencias->filter(fn ($o) => $o->data_inicio->dayOfWeek !== 0)->count());
    }

    public function test_serie_criada_pela_tela_ja_gera_as_datas(): void
    {
        $this->travelTo('2026-11-01 12:00:00');

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))->post(route('agenda.series.store'), [
            'congregacao_id' => $this->sede->id, 'titulo' => 'Culto', 'tipo' => 'culto',
            'frequencia' => 'semanal', 'dia_semana' => '0', 'hora_inicio' => '09:00',
            'inicio' => '2026-11-01',
        ])->assertRedirect();

        $this->assertSame(53, ProgramacaoSerie::first()->ocorrencias()->count());
    }

    public function test_mes_sem_quinto_domingo_fica_sem_ocorrencia(): void
    {
        $this->travelTo('2026-01-01 12:00:00');
        $serie = $this->serie(['frequencia' => 'mensal', 'semana_do_mes' => 5, 'inicio' => '2026-01-01']);

        app(GerarOcorrencias::class)->gerar($serie);

        $datas = $serie->ocorrencias()->pluck('data_inicio')->map(fn ($d) => $d->format('Y-m-d'))->all();

        $this->assertContains('2026-03-29', $datas);
        $this->assertContains('2026-05-31', $datas);
        $this->assertNotContains('2026-02-22', $datas);
        $this->assertLessThan(6, count($datas));
    }

    public function test_fevereiro_de_ano_bissexto_entra_certo(): void
    {
        $this->travelTo('2028-01-01 12:00:00');
        $serie = $this->serie(['dia_semana' => 2, 'inicio' => '2028-01-01']);

        app(GerarOcorrencias::class)->gerar($serie);

        $this->assertTrue($serie->ocorrencias()->whereDate('data_inicio', '2028-02-29')->exists());
    }

    public function test_quinzenal_pula_uma_semana(): void
    {
        $this->travelTo('2026-11-01 12:00:00');
        $serie = $this->serie(['frequencia' => 'quinzenal', 'inicio' => '2026-11-01']);

        app(GerarOcorrencias::class)->gerar($serie);

        $datas = $serie->ocorrencias()->orderBy('data_inicio')->limit(2)->pluck('data_inicio');

        $this->assertSame(14, (int) $datas[0]->diffInDays($datas[1]));
    }

    public function test_extensao_nao_sobrescreve_edicao_nem_ressuscita_o_removido(): void
    {
        $this->travelTo('2026-11-02 12:00:00');
        $serie = $this->serie();
        $gerador = app(GerarOcorrencias::class);
        $gerador->gerar($serie);

        $editada = $serie->ocorrencias()->orderBy('data_inicio')->first();
        $editada->update(['titulo' => 'Culto de Natal', 'editada_manualmente' => true]);
        $removida = $serie->ocorrencias()->orderBy('data_inicio')->skip(1)->first();
        $removida->delete();
        $total = $serie->ocorrencias()->count();

        $this->travelTo('2027-02-02 12:00:00');
        $this->artisan('ibpaz:estender-agenda')->assertSuccessful();

        $this->assertSame('Culto de Natal', $editada->fresh()->titulo);
        $this->assertTrue($serie->ocorrencias()->withTrashed()->whereKey($removida->id)->first()->trashed());
        $this->assertGreaterThan($total, $serie->ocorrencias()->count());
    }

    public function test_editar_as_proximas_preserva_passado_e_edicao_manual(): void
    {
        $this->travelTo('2026-11-02 12:00:00');
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $serie = $this->serie();
        app(GerarOcorrencias::class)->gerar($serie);
        $datas = $serie->ocorrencias()->orderBy('data_inicio')->get();
        $datas[2]->update(['titulo' => 'Santa Ceia', 'editada_manualmente' => true]);

        $this->actingAs($secretaria)->put(route('calendario.update', $datas[1]), [
            'alcance' => 'proximas', 'congregacao_id' => $this->sede->id, 'titulo' => 'Culto às 18h',
            'tipo' => 'culto', 'data_programacao' => $datas[1]->data_inicio->toDateString(), 'hora_inicio' => '18:00',
        ])->assertRedirect();

        $this->assertSame('Culto da noite', $datas[0]->fresh()->titulo);
        $this->assertSame('Santa Ceia', $datas[2]->fresh()->titulo);
        $this->assertSame('Culto às 18h', $datas[3]->fresh()->titulo);
        $this->assertSame('Culto às 18h', $serie->fresh()->titulo);
        $this->assertSame($datas[3]->data_inicio->toDateString(), $datas[3]->fresh()->data_inicio->toDateString());
    }

    public function test_conflito_de_setor_avisa_e_salva(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $setor = Setor::create(['congregacao_id' => $this->sede->id, 'nome' => 'Templo', 'ativo' => true]);
        Programacao::create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Ensaio', 'tipo' => TipoProgramacao::Ensaio,
            'data_inicio' => '2026-12-01', 'hora_inicio' => '19:00', 'hora_fim' => '21:00', 'setor_id' => $setor->id,
        ]);

        $this->actingAs($secretaria)->post(route('calendario.store'), [
            'congregacao_id' => $this->sede->id, 'titulo' => 'Reunião', 'tipo' => 'reuniao',
            'data_programacao' => '2026-12-01', 'hora_inicio' => '20:00', 'hora_fim' => '22:00', 'setor_id' => $setor->id,
        ])->assertRedirect();

        $this->assertSame(2, Programacao::count());
        $this->assertNotNull(Programacao::firstWhere('titulo', 'Reunião')->conflitoDeSetor());
    }

    public function test_horario_que_nao_cruza_nao_conflita(): void
    {
        $setor = Setor::create(['congregacao_id' => $this->sede->id, 'nome' => 'Templo', 'ativo' => true]);
        $base = ['congregacao_id' => $this->sede->id, 'tipo' => TipoProgramacao::Ensaio, 'data_inicio' => '2026-12-01', 'setor_id' => $setor->id];
        Programacao::create([...$base, 'titulo' => 'Ensaio', 'hora_inicio' => '08:00', 'hora_fim' => '09:00']);
        $outra = Programacao::create([...$base, 'titulo' => 'Reunião', 'hora_inicio' => '19:00', 'hora_fim' => '20:00']);

        $this->assertNull($outra->conflitoDeSetor());
    }

    public function test_setor_de_outra_congregacao_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $alheio = Setor::create(['congregacao_id' => $this->filial->id, 'nome' => 'Templo', 'ativo' => true]);

        $this->actingAs($secretaria)->post(route('calendario.store'), [
            'congregacao_id' => $this->sede->id, 'titulo' => 'X', 'tipo' => 'reuniao',
            'data_programacao' => '2026-12-01', 'setor_id' => $alheio->id,
        ])->assertSessionHasErrors('setor_id');
    }

    public function test_compromisso_interno_nao_mostra_titulo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        Programacao::create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Atendimento de Fulano', 'tipo' => TipoProgramacao::Outro,
            'data_inicio' => now()->toDateString(), 'visibilidade' => 'interna',
        ]);

        $this->actingAs($secretaria)->get(route('calendario.index'))
            ->assertInertia(fn ($pagina) => $pagina->where('programacoes.0.titulo', 'Reservado'));
    }

    public function test_portal_mostra_escala_e_so_a_agenda_publica(): void
    {
        $membro = $this->membro();
        $hoje = now('America/Cuiaba')->toDateString();
        $culto = Programacao::create(['congregacao_id' => $this->sede->id, 'titulo' => 'Culto', 'tipo' => TipoProgramacao::Culto, 'data_inicio' => $hoje]);
        Programacao::create(['congregacao_id' => $this->sede->id, 'titulo' => 'Conselho', 'tipo' => TipoProgramacao::Reuniao, 'data_inicio' => $hoje, 'visibilidade' => 'lideranca']);
        $culto->responsaveis()->create(['funcao' => 'pregador', 'membro_id' => $membro->id]);

        $vida = app(VidaDoMembro::class);

        $this->assertSame(['Culto'], array_column($vida->agenda($membro), 'titulo'));
        $this->assertSame(['Culto'], array_column($vida->compromissos($membro), 'titulo'));
    }

    public function test_tarefa_pastoral_fica_fora_de_listagem_geral(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $tarefa = $this->tarefa($pastor, ['tipo' => 'pastoral', 'titulo' => 'Visitar família']);

        $this->actingAs($secretaria)->get(route('tarefas.index'))
            ->assertInertia(fn ($pagina) => $pagina->has('tarefas', 0));
        $this->actingAs($secretaria)->get(route('tarefas.show', $tarefa))->assertForbidden();
        $this->actingAs($pastor)->get(route('tarefas.show', $tarefa))->assertOk();
    }

    public function test_quem_nao_tem_o_modulo_ve_so_o_que_e_seu(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO);
        $dele = $this->tarefa($secretaria, ['responsavel_id' => $membro->id]);
        $outra = $this->tarefa($secretaria);

        $this->actingAs($membro)->get(route('tarefas.index'))->assertInertia(fn ($pagina) => $pagina->has('tarefas', 1));
        $this->actingAs($membro)->get(route('tarefas.show', $dele))->assertOk();
        $this->actingAs($membro)->get(route('tarefas.show', $outra))->assertForbidden();
        $this->actingAs($membro)->post(route('tarefas.status', $dele), ['status' => 'em_andamento'])->assertRedirect();
        $this->actingAs($membro)->post(route('tarefas.store'), ['titulo' => 'X'])->assertForbidden();
    }

    public function test_isolamento_entre_congregacoes(): void
    {
        $sede = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $filial = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $tarefa = $this->tarefa($sede);
        $serie = $this->serie();

        $this->actingAs($filial)->get(route('tarefas.show', $tarefa))->assertForbidden();
        $this->actingAs($filial)->post(route('tarefas.status', $tarefa), ['status' => 'concluida'])->assertForbidden();
        $this->actingAs($filial)->delete(route('agenda.series.encerrar', $serie))->assertForbidden();
        $this->actingAs($filial)->post(route('tarefas.store'), [
            'congregacao_id' => $this->sede->id, 'titulo' => 'X', 'tipo' => 'administrativa', 'prioridade' => 'media',
        ])->assertSessionHasErrors('congregacao_id');
    }

    public function test_status_vira_linha_do_tempo_e_concluir_gera_a_proxima(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)->post(route('tarefas.store'), [
            'congregacao_id' => $this->sede->id, 'titulo' => 'Prestar contas', 'tipo' => 'financeira',
            'prioridade' => 'alta', 'prazo' => '2026-12-31', 'recorrencia' => 'mensal',
        ])->assertRedirect();

        $tarefa = Tarefa::first();
        $tarefa->itens()->create(['descricao' => 'Juntar notas', 'feito' => true]);

        $this->actingAs($secretaria)->post(route('tarefas.status', $tarefa), ['status' => 'concluida']);

        $this->assertSame(2, $tarefa->movimentos()->count());
        $proxima = Tarefa::query()->whereKeyNot($tarefa->id)->first();
        $this->assertSame('2027-01-31', $proxima->prazo->toDateString());
        $this->assertFalse($proxima->itens()->first()->feito);

        // Reabrir e concluir nao cria uma terceira, porque a proxima segue aberta.
        $this->actingAs($secretaria)->post(route('tarefas.status', $tarefa), ['status' => 'em_andamento']);
        $this->actingAs($secretaria)->post(route('tarefas.status', $tarefa), ['status' => 'concluida']);
        $this->assertSame(2, Tarefa::count());
    }

    public function test_item_de_outra_tarefa_e_anexo_fora_do_padrao_sao_recusados(): void
    {
        Storage::fake(config('filesystems.default'));
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $tarefa = $this->tarefa($secretaria);
        $outra = $this->tarefa($secretaria);
        $item = $outra->itens()->create(['descricao' => 'X']);

        $this->actingAs($secretaria)->post(route('tarefas.itens.alternar', [$tarefa, $item]))->assertNotFound();
        $this->actingAs($secretaria)->post(route('tarefas.anexos.store', $tarefa), [
            'arquivo' => UploadedFile::fake()->create('virus.php', 5, 'text/plain'),
        ])->assertSessionHasErrors('arquivo');
    }

    public function test_anexo_so_baixa_quem_ve_a_tarefa(): void
    {
        Storage::fake(config('filesystems.default'));
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $estranho = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO);
        $tarefa = $this->tarefa($secretaria);

        $this->actingAs($secretaria)->post(route('tarefas.anexos.store', $tarefa), [
            'arquivo' => UploadedFile::fake()->create('nota.pdf', 5, 'application/pdf'),
        ]);
        $anexo = $tarefa->anexos()->first();

        $this->actingAs($secretaria)->get(route('tarefas.anexos.baixar', [$tarefa, $anexo]))->assertOk();
        $this->actingAs($estranho)->get(route('tarefas.anexos.baixar', [$tarefa, $anexo]))->assertForbidden();
    }

    public function test_origem_liga_ao_visitante_e_id_alheio_nao_vira_link(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $alheio = Visitante::create(['congregacao_id' => $this->sede->id, 'nome' => 'Rita']);
        $proprio = Visitante::create(['congregacao_id' => $this->filial->id, 'nome' => 'Paulo']);
        $base = ['congregacao_id' => $this->filial->id, 'titulo' => 'Ligar', 'tipo' => 'administrativa', 'prioridade' => 'media', 'origem_tipo' => 'visitante'];

        $this->actingAs($secretaria)->post(route('tarefas.store'), [...$base, 'origem_id' => $proprio->id]);
        $this->actingAs($secretaria)->post(route('tarefas.store'), [...$base, 'origem_id' => $alheio->id]);

        $this->assertSame($proprio->id, Tarefa::orderBy('id')->first()->origem_id);
        $this->assertNull(Tarefa::orderByDesc('id')->first()->origem_id);
    }

    public function test_responsavel_e_departamento_de_outra_congregacao_sao_recusados(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);
        $departamento = Departamento::create(['congregacao_id' => $this->filial->id, 'nome' => 'Louvor']);

        $this->actingAs($secretaria)->post(route('tarefas.store'), [
            'congregacao_id' => $this->sede->id, 'titulo' => 'X', 'tipo' => 'administrativa', 'prioridade' => 'media',
            'responsavel_id' => $alheio->id, 'departamento_id' => $departamento->id,
        ])->assertSessionHasErrors(['responsavel_id', 'departamento_id']);
    }

    public function test_atrasada_avisa_ate_tres_vezes_e_pastoral_nao_mostra_titulo(): void
    {
        $this->travelTo('2026-11-10 12:00:00');
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->tarefa($usuario, ['responsavel_id' => $usuario->id, 'prazo' => '2026-11-09', 'tipo' => 'pastoral', 'titulo' => 'Visitar Fulano']);
        $motor = app(DispararLembretes::class);

        foreach ([0, 1, 2, 3, 4] as $dia) {
            $this->travelTo('2026-11-10 12:00:00');
            $this->travel($dia)->days();
            $motor->executar();
            $motor->executar();
        }

        $avisos = $usuario->notifications()->get();

        $this->assertCount(3, $avisos);
        $this->assertStringNotContainsString('Fulano', (string) $avisos->first()?->data['texto']);
    }

    public function test_quem_esta_escalado_recebe_lembrete(): void
    {
        $membro = $this->membro();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        $culto = Programacao::create([
            'congregacao_id' => $this->sede->id, 'titulo' => 'Culto', 'tipo' => TipoProgramacao::Culto,
            'data_inicio' => now('America/Cuiaba')->addDays(3)->toDateString(),
        ]);
        $culto->responsaveis()->create(['funcao' => 'louvor', 'membro_id' => $membro->id]);

        app(DispararLembretes::class)->executar();

        $this->assertSame(1, $usuario->notifications()->count());
    }
}
