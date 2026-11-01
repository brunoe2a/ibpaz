<?php

namespace Tests\Feature\Gabinete;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use App\Models\GabineteAcompanhamento;
use App\Models\GabineteAgendamento;
use App\Models\GabineteAtendimento;
use App\Models\GabineteBloqueio;
use App\Models\GabineteDisponibilidade;
use App\Models\Membro;
use App\Models\Programacao;
use App\Models\Tarefa;
use App\Models\User;
use App\Services\DispararLembretes;
use App\Services\Gabinete\AgendaDoGabinete;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class GabinetePastoralTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const SEGREDO = 'Conteudo sigiloso da conversa';

    private Congregacao $sede;

    private User $pastorA;

    private User $pastorB;

    private AgendaDoGabinete $agenda;

    protected function setUp(): void
    {
        parent::setUp();

        // Domingo, 15/11/2026, 12h UTC = 8h em Cuiaba.
        $this->travelTo('2026-11-15 12:00:00');
        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->pastorA = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->pastorB = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->agenda = app(AgendaDoGabinete::class);
    }

    private function membro(): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Ana Lima', 'email' => 'ana@exemplo.com',
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial,
        ]);
    }

    private function atendimento(array $extra = []): GabineteAtendimento
    {
        return GabineteAtendimento::create([
            'autor_id' => $this->pastorA->id, 'nome_livre' => 'Pessoa', 'data' => '2026-11-10',
            'resumo' => self::SEGREDO, 'encaminhamentos' => self::SEGREDO, ...$extra,
        ]);
    }

    private function marcar(string $inicio = '2026-11-16T15:00:00-04:00', array $extra = []): GabineteAgendamento
    {
        return $this->agenda->marcar($this->pastorA, [
            'congregacao_id' => $this->sede->id, 'nome_livre' => 'Pessoa', 'inicio_em' => $inicio,
            'status' => 'confirmado', 'categoria' => 'familia', ...$extra,
        ], $this->pastorA);
    }

    public function test_pastor_b_nao_le_atendimento_do_pastor_a_nem_por_id(): void
    {
        $atendimento = $this->atendimento();

        $this->actingAs($this->pastorB)->get(route('gabinete.atendimentos.show', $atendimento))->assertForbidden();
        $this->actingAs($this->pastorB)->put(route('gabinete.atendimentos.update', $atendimento), [])->assertForbidden();
        $this->assertSame(0, GabineteAtendimento::query()->visiveisPara($this->pastorB)->count());
        $this->actingAs($this->pastorA)->get(route('gabinete.atendimentos.show', $atendimento))->assertOk();
    }

    public function test_compartilhado_vale_para_a_equipe_e_so_o_autor_imprime(): void
    {
        $atendimento = $this->atendimento(['compartilhado' => true]);

        $this->assertSame(1, GabineteAtendimento::query()->visiveisPara($this->pastorB)->count());
        $this->actingAs($this->pastorB)->get(route('gabinete.atendimentos.show', $atendimento))->assertOk();
        $this->actingAs($this->pastorB)->get(route('gabinete.atendimentos.imprimir', $atendimento))->assertForbidden();
        $this->actingAs($this->pastorA)->get(route('gabinete.atendimentos.imprimir', $atendimento))->assertOk();
    }

    public function test_compartilhar_pede_confirmacao_explicita(): void
    {
        $atendimento = $this->atendimento();
        $dados = ['data_atendimento' => '2026-11-10', 'tipo' => 'gabinete', 'resumo' => 'x', 'compartilhado' => true];

        $this->actingAs($this->pastorA)->put(route('gabinete.atendimentos.update', $atendimento), $dados)->assertSessionHasErrors('confirmar_compartilhamento');
        $this->assertFalse($atendimento->fresh()->compartilhado);

        $this->actingAs($this->pastorA)->put(route('gabinete.atendimentos.update', $atendimento), [...$dados, 'confirmar_compartilhamento' => true])->assertSessionHasNoErrors();
        $this->assertTrue($atendimento->fresh()->compartilhado);
    }

    public function test_administrador_nao_abre_conteudo(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $atendimento = $this->atendimento();
        $acompanhamento = GabineteAcompanhamento::create(['autor_id' => $this->pastorA->id, 'nome_livre' => 'P', 'motivo' => self::SEGREDO, 'inicio' => '2026-11-01']);

        foreach ([route('gabinete.agenda'), route('gabinete.atendimentos.index'), route('gabinete.atendimentos.show', $atendimento),
            route('gabinete.atendimentos.imprimir', $atendimento), route('gabinete.acompanhamentos.index')] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }

        $this->actingAs($admin)->put(route('gabinete.acompanhamentos.update', $acompanhamento), ['status' => 'ativo'])->assertForbidden();
    }

    public function test_secretaria_nao_recebe_assunto(): void
    {
        $this->marcar();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->atendimento();

        $resposta = $this->actingAs($secretaria)->get(route('gabinete.secretaria', ['data' => '2026-11-16']))->assertOk();

        $resposta->assertInertia(fn ($p) => $p->has('agendamentos', 1)->missing('agendamentos.0.categoria')->where('agendamentos.0.pessoa', 'Pessoa'));
        $this->assertStringNotContainsString('familia', (string) $resposta->getContent());
        $this->assertStringNotContainsString(self::SEGREDO, (string) $resposta->getContent());
        $this->actingAs($secretaria)->get(route('gabinete.atendimentos.index'))->assertForbidden();
    }

    public function test_conteudo_fica_ilegivel_no_banco(): void
    {
        $this->atendimento();
        $this->marcar();
        GabineteAcompanhamento::create(['autor_id' => $this->pastorA->id, 'nome_livre' => 'P', 'motivo' => self::SEGREDO, 'inicio' => '2026-11-01']);

        $this->assertStringNotContainsString(self::SEGREDO, (string) DB::table('gabinete_atendimentos')->value('resumo'));
        $this->assertStringNotContainsString(self::SEGREDO, (string) DB::table('gabinete_atendimentos')->value('encaminhamentos'));
        $this->assertStringNotContainsString(self::SEGREDO, (string) DB::table('gabinete_acompanhamentos')->value('motivo'));
        $this->assertNotSame('familia', DB::table('gabinete_agendamentos')->value('categoria'));
    }

    public function test_activity_log_sem_conteudo_e_leitura_registrada(): void
    {
        $atendimento = $this->atendimento();
        $atendimento->update(['resumo' => self::SEGREDO.' editado', 'compartilhado' => true]);
        $this->actingAs($this->pastorA)->get(route('gabinete.atendimentos.show', $atendimento))->assertOk();

        $this->assertTrue(Activity::query()->where('description', 'Leu atendimento')->where('causer_id', $this->pastorA->id)->exists());
        $this->assertStringNotContainsString('sigiloso', (string) json_encode(DB::table('activity_log')->get()));
        $this->assertStringNotContainsString('Pessoa', (string) json_encode(DB::table('activity_log')->get()));
    }

    public function test_listagem_nao_leva_preview(): void
    {
        $this->atendimento();

        $resposta = $this->actingAs($this->pastorA)->get(route('gabinete.atendimentos.index'));

        $this->assertStringNotContainsString(self::SEGREDO, (string) $resposta->getContent());
    }

    public function test_reserva_na_agenda_geral_sem_nome(): void
    {
        $agendamento = $this->marcar();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->assertSame('Reservado', $agendamento->programacao->titulo);
        $this->assertSame('interna', $agendamento->programacao->visibilidade);
        $this->assertSame('15:00', substr((string) $agendamento->programacao->hora_inicio, 0, 5));

        $this->actingAs($secretaria)->get(route('calendario.index', ['ano' => 2026, 'visao' => 'ano']))
            ->assertInertia(fn ($p) => $p->where('programacoes.0.titulo', 'Reservado'));
    }

    public function test_cancelar_e_remarcar_atualizam_a_reserva(): void
    {
        $agendamento = $this->marcar();

        $this->agenda->remarcar($agendamento, '2026-11-17T10:00:00-04:00');
        $this->assertSame('2026-11-17', $agendamento->fresh()->programacao->data_inicio->toDateString());

        $this->agenda->mudarStatus($agendamento->fresh(), 'cancelado');
        $this->assertSame(0, Programacao::count());
        $this->marcar('2026-11-17T10:00:00-04:00');
        $this->assertSame(2, GabineteAgendamento::count());
    }

    public function test_dois_agendamentos_no_mesmo_horario_nao_passam(): void
    {
        $this->marcar();

        $this->expectException(ValidationException::class);
        $this->marcar();
    }

    public function test_sobreposicao_parcial_e_recusada(): void
    {
        $this->marcar();

        $this->expectException(ValidationException::class);
        $this->marcar('2026-11-16T15:30:00-04:00');
    }

    public function test_vagas_descontam_agendamento_e_bloqueio(): void
    {
        GabineteDisponibilidade::create(['pastor_id' => $this->pastorA->id, 'dia_semana' => 1, 'inicio' => '14:00', 'fim' => '17:00', 'duracao_minutos' => 60]);
        $this->marcar();
        GabineteBloqueio::create(['pastor_id' => $this->pastorA->id, 'inicio_em' => '2026-11-16 20:00:00', 'fim_em' => '2026-11-16 21:00:00']);

        $rotulos = array_column($this->agenda->vagas($this->pastorA, '2026-11-16'), 'rotulo');

        $this->assertSame(['14:00'], $rotulos);
    }

    public function test_portal_solicita_sem_texto_livre_e_so_em_vaga(): void
    {
        GabineteDisponibilidade::create(['pastor_id' => $this->pastorA->id, 'dia_semana' => 1, 'inicio' => '14:00', 'fim' => '15:00', 'duracao_minutos' => 60]);
        $membro = $this->membro();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        $base = ['pastor_id' => $this->pastorA->id, 'categoria' => 'oracao', 'fim_em' => '2026-11-16T15:00:00-04:00'];

        $this->actingAs($usuario)->post(route('portal.gabinete.solicitar'), [...$base, 'inicio_em' => '2026-11-16T09:00:00-04:00', 'fim_em' => '2026-11-16T10:00:00-04:00'])->assertSessionHasErrors('inicio_em');
        $this->actingAs($usuario)->post(route('portal.gabinete.solicitar'), [...$base, 'inicio_em' => '2026-11-16T14:00:00-04:00', 'assunto' => 'texto'])->assertSessionHasNoErrors();

        $agendamento = GabineteAgendamento::query()->sole();
        $this->assertSame('solicitado', $agendamento->status);
        $this->assertSame($membro->id, $agendamento->membro_id);

        $this->actingAs($usuario)->get(route('portal.index'))
            ->assertInertia(fn ($p) => $p->has('gabinete.meus', 1)->missing('gabinete.meus.0.categoria'));
    }

    public function test_membro_nao_responde_agendamento_de_outro(): void
    {
        $agendamento = $this->marcar();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $this->membro()->id]);

        $this->actingAs($usuario)->post(route('portal.gabinete.responder', $agendamento), ['status' => 'cancelado'])->assertNotFound();
    }

    public function test_membro_so_desiste_e_nao_se_confirma(): void
    {
        $membro = $this->membro();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        $agendamento = $this->marcar('2026-11-16T15:00:00-04:00', ['membro_id' => $membro->id, 'nome_livre' => null, 'status' => 'solicitado']);

        $this->actingAs($usuario)->post(route('portal.gabinete.responder', $agendamento), ['status' => 'confirmado'])->assertSessionHasErrors('status');
        $this->assertSame('solicitado', $agendamento->fresh()->status);

        $this->actingAs($usuario)->post(route('portal.gabinete.responder', $agendamento), ['status' => 'cancelado'])->assertRedirect();
        $this->assertSame('cancelado', $agendamento->fresh()->status);
    }

    public function test_secretaria_remarca_sem_invadir_outro_horario(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->marcar('2026-11-16T15:00:00-04:00');
        $segundo = $this->marcar('2026-11-16T17:00:00-04:00');

        $this->actingAs($secretaria)->post(route('gabinete.secretaria.remarcar', $segundo), ['inicio_em' => '2026-11-16T15:00:00-04:00'])->assertSessionHasErrors('inicio_em');
        $this->actingAs($secretaria)->post(route('gabinete.secretaria.remarcar', $segundo), ['inicio_em' => '2026-11-17T09:00:00-04:00'])->assertSessionHasNoErrors();

        $this->assertSame('2026-11-17 13:00:00', $segundo->fresh()->inicio_em->format('Y-m-d H:i:s'));
    }

    public function test_lembrete_nao_diz_o_motivo_em_nenhum_canal(): void
    {
        Mail::fake();
        $membro = $this->membro();
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
        $this->marcar('2026-11-16T15:00:00-04:00', ['membro_id' => $membro->id, 'nome_livre' => null, 'categoria' => 'familia']);

        app(DispararLembretes::class)->executar();

        $aviso = $usuario->notifications()->sole();
        $this->assertSame('Você tem um horário no gabinete amanhã às 15h00.', $aviso->data['texto']);
        $this->assertSame(1, $this->pastorA->notifications()->count());
        $this->assertStringNotContainsStringIgnoringCase('fam', (string) json_encode($aviso->data));
    }

    public function test_lembrete_de_acompanhamento_vai_so_para_o_autor(): void
    {
        GabineteAcompanhamento::create(['autor_id' => $this->pastorA->id, 'nome_livre' => 'Fulana', 'motivo' => self::SEGREDO, 'inicio' => '2026-11-01', 'proximo_contato_em' => '2026-11-15']);

        app(DispararLembretes::class)->executar();

        $this->assertSame(1, $this->pastorA->notifications()->count());
        $this->assertSame(0, $this->pastorB->notifications()->count());
        $this->assertStringNotContainsString('Fulana', (string) json_encode($this->pastorA->notifications()->sole()->data));
    }

    public function test_tarefa_nao_copia_o_texto(): void
    {
        $atendimento = $this->atendimento();

        $this->actingAs($this->pastorA)->post(route('gabinete.atendimentos.tarefa', $atendimento), ['titulo' => 'Retornar contato'])->assertRedirect();

        $tarefa = Tarefa::query()->sole();
        $this->assertSame('pastoral', $tarefa->tipo);
        $this->assertNull($tarefa->descricao);
    }

    public function test_exclusao_apaga_tudo_da_pessoa(): void
    {
        $membro = $this->membro();
        $this->marcar('2026-11-16T15:00:00-04:00', ['membro_id' => $membro->id, 'nome_livre' => null]);
        $this->atendimento(['membro_id' => $membro->id, 'nome_livre' => null]);
        GabineteAcompanhamento::create(['autor_id' => $this->pastorA->id, 'membro_id' => $membro->id, 'motivo' => 'x', 'inicio' => '2026-11-01']);

        VinculosDePessoa::anonimizar('membro_id', $membro->id);

        $this->assertSame(0, GabineteAgendamento::count());
        $this->assertSame(0, GabineteAtendimento::count());
        $this->assertSame(0, GabineteAcompanhamento::count());
        $this->assertSame(0, Programacao::count());
    }

    public function test_transferencia_por_contagem_e_so_de_pastor_desligado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $atendimento = $this->atendimento();

        $this->actingAs($admin)->post(route('gabinete.transferencia.store'), ['origem_id' => $this->pastorA->id, 'destino_id' => $this->pastorB->id])->assertNotFound();

        $this->pastorA->update(['ativo' => false]);

        $resposta = $this->actingAs($admin)->get(route('gabinete.transferencia'));
        $resposta->assertInertia(fn ($p) => $p->where('origens.0.registros', 1));
        $this->assertStringNotContainsString(self::SEGREDO, (string) $resposta->getContent());

        $this->actingAs($admin)->post(route('gabinete.transferencia.store'), ['origem_id' => $this->pastorA->id, 'destino_id' => $this->pastorB->id])->assertRedirect();

        $this->assertSame($this->pastorB->id, $atendimento->fresh()->autor_id);
        $this->assertTrue(Activity::query()->where('description', 'Transferiu registros do gabinete')->exists());
        $this->actingAs($this->pastorB)->post(route('gabinete.transferencia.store'), [])->assertForbidden();
    }

    public function test_pastor_desligado_perde_o_acesso(): void
    {
        $atendimento = $this->atendimento();
        $this->pastorA->update(['ativo' => false]);

        $this->actingAs($this->pastorA->fresh())->get(route('gabinete.atendimentos.show', $atendimento))->assertRedirect();
    }

    public function test_ficha_so_mostra_o_link_e_nao_o_conteudo(): void
    {
        $membro = $this->membro();
        $this->atendimento(['membro_id' => $membro->id, 'nome_livre' => null]);

        $resposta = $this->actingAs($this->pastorA)->get(route('membros.show', $membro));

        $resposta->assertInertia(fn ($p) => $p->where('link_gabinete', true));
        $this->assertStringNotContainsString(self::SEGREDO, (string) $resposta->getContent());
    }

    public function test_historico_da_pessoa_so_com_o_que_o_leitor_pode_ver(): void
    {
        $membro = $this->membro();
        $this->atendimento(['membro_id' => $membro->id, 'nome_livre' => null]);

        $this->actingAs($this->pastorB)->get(route('gabinete.pessoa', ['tipo' => 'membro', 'id' => $membro->id]))
            ->assertInertia(fn ($p) => $p->has('atendimentos', 0));
        $this->actingAs($this->pastorA)->get(route('gabinete.pessoa', ['tipo' => 'membro', 'id' => $membro->id]))
            ->assertInertia(fn ($p) => $p->has('atendimentos', 1));
    }

    public function test_isolamento_entre_congregacoes(): void
    {
        $filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $alheia = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $filial->id]);
        $agendamento = $this->marcar();

        $this->actingAs($alheia)->get(route('gabinete.secretaria', ['data' => '2026-11-16']))->assertInertia(fn ($p) => $p->has('agendamentos', 0));
        $this->actingAs($alheia)->post(route('gabinete.secretaria.cancelar', $agendamento))->assertForbidden();
    }
}
