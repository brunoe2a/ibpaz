<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\CargoEclesiastico;
use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Exceptions\FichaAlvoIndisponivel;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\MembroHistoricoStatus;
use App\Models\PreCadastro;
use App\Services\AprovarPreCadastro;
use App\Services\ArquivoDoSistema;
use App\Services\GerenciarStatusDoMembro;
use App\Support\Permissoes;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AprovacaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function servico(): AprovarPreCadastro
    {
        return app(AprovarPreCadastro::class);
    }

    public function test_secretaria_tem_o_modulo_completo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        foreach (Permissoes::ACOES as $acao) {
            $this->assertTrue(
                $secretaria->can("pre-cadastros.{$acao}"),
                "Secretaria deveria poder pre-cadastros.{$acao}",
            );
        }
    }

    public function test_lider_de_departamento_nao_ve_o_modulo(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->assertFalse($lider->can('pre-cadastros.visualizar'));
    }

    public function test_aprovar_proposta_nova_cria_o_membro(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'cargo' => CargoEclesiastico::Cooperador,
            'cidade' => 'Cuiabá',
        ]);

        $membro = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame('Laíze Santos', $membro->nome);
        $this->assertSame('00474330192', $membro->cpf);
        $this->assertSame(CargoEclesiastico::Cooperador, $membro->cargo);
        $this->assertSame('Cuiabá', $membro->cidade);
        $this->assertSame(StatusMembro::Ativo, $membro->status);
        $this->assertSame(FormaEntrada::CadastroInicial, $membro->forma_entrada);
        $this->assertSame($sede->id, $membro->congregacao_id);
    }

    public function test_aprovar_marca_a_proposta_e_libera_o_cpf_pendente(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $membro = $this->servico()->aprovar($proposta, $admin);
        $proposta->refresh();

        $this->assertSame(StatusPreCadastro::Aprovado, $proposta->status);
        $this->assertSame($admin->id, $proposta->revisado_por);
        $this->assertNotNull($proposta->revisado_em);
        $this->assertNull($proposta->cpf_pendente);
        // A proposta passa a apontar para a ficha que ela virou.
        $this->assertSame($membro->id, $proposta->membro_id);
    }

    public function test_aprovar_registra_a_entrada_no_historico(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $membro = $this->servico()->aprovar($proposta, $admin);

        $historico = MembroHistoricoStatus::where('membro_id', $membro->id)->get();

        $this->assertCount(1, $historico);
        // Quem aprovou e quem assina a entrada no historico — nao pode ficar
        // NULL so porque `criar()` esqueceu de repassar o revisor adiante.
        $this->assertSame($admin->id, $historico->first()?->registrado_por);
    }

    public function test_falha_depois_de_gravar_o_membro_nao_deixa_ficha_orfa(): void
    {
        // `garantirCpfLivre()` dispara antes de qualquer escrita no caminho de
        // criacao, entao um conflito de CPF nunca chega a testar o rollback do
        // `DB::transaction()` — so a ordem do codigo. Este teste forca uma
        // falha DEPOIS do `$membro->save()` (dentro de `registrarEntrada`,
        // chamado logo em seguida) para provar que e a transacao — e nao so a
        // guarda — quem impede um Membro orfao, sem historico, de sobreviver.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->mock(GerenciarStatusDoMembro::class, function ($mock): void {
            $mock->shouldReceive('registrarEntrada')
                ->andThrow(new RuntimeException('falha simulada apos gravar o membro'));
        });

        try {
            $this->servico()->aprovar($proposta, $admin);
            $this->fail('esperava RuntimeException simulada');
        } catch (RuntimeException $e) {
            $this->assertSame('falha simulada apos gravar o membro', $e->getMessage());
        }

        $this->assertSame(0, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    public function test_aprovar_copia_os_filhos(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);
        $proposta->filhos()->create(['nome' => 'Joana', 'data_nascimento' => '2015-03-02']);

        $membro = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame(1, $membro->filhos()->count());
        $this->assertSame('Joana', $membro->filhos()->first()?->nome);
    }

    public function test_aprovar_proposta_de_atualizacao_altera_a_ficha_existente(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'celular' => '65999999999',
        ]);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos Oliveira',
            'celular' => '65988887777',
        ]);

        $aprovado = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame($membro->id, $aprovado->id);
        $this->assertSame('Laíze Santos Oliveira', $aprovado->nome);
        $this->assertSame('65988887777', $aprovado->celular);
        // Nao nasce ficha nova.
        $this->assertSame(1, Membro::count());
    }

    public function test_atualizar_preserva_campo_que_a_proposta_deixou_em_branco(): void
    {
        // Quem atualiza o endereco pelo link publico e deixa a profissao em
        // branco nao esta pedindo para apagar a profissao.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'ocupacao_principal' => 'Professora',
        ]);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
            'ocupacao_principal' => null,
        ]);

        $aprovado = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame('Professora', $aprovado->ocupacao_principal);
    }

    public function test_mover_sem_origem_disponivel_nao_apaga_o_ponteiro_da_foto(): void
    {
        // mover() devolve null (sem lancar) quando a origem nao existe — isso
        // nao e "a copia deu certo" e nao pode apagar o ponteiro que a
        // proposta ja tinha, como se a foto tivesse migrado com sucesso.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create([
            'cpf' => '00474330192',
            'foto' => 'privado/nao-existe-mais.jpg',
        ]);

        $this->servico()->aprovar($proposta, $admin);

        $this->assertSame('privado/nao-existe-mais.jpg', $proposta->fresh()?->foto);
    }

    public function test_falha_apos_trocar_a_foto_nao_apaga_a_foto_antiga_do_membro(): void
    {
        // Mesmo raciocinio do delete adiado em ArquivoDoSistema::mover()
        // (achado 10), agora do lado do destino: apagar a foto antiga do
        // membro sincronamente, dentro da transacao, deixaria o arquivo
        // sumido se algo depois lancasse e a transacao revertesse
        // `membros.foto` de volta para o caminho antigo.
        //
        // Forcar `nome` a nulo corrompe so o objeto em memoria (nao o banco),
        // entao o `atualizar()` de cima ja rodou normalmente — `campos()`
        // ignora nulo (achado 6) — e a falha so acontece no ULTIMO passo,
        // `$proposta->save()`, depois que a foto ja foi trocada. E exatamente
        // o "algo depois daqui lanca" que o comentario do codigo descreve.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'foto' => 'membros/foto-antiga.jpg',
        ]);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
            'foto' => 'privado/foto-nova.jpg',
        ]);
        $proposta->forceFill(['nome' => null]);

        $this->mock(ArquivoDoSistema::class, function ($mock): void {
            $mock->shouldReceive('mover')->once()->andReturn('membros/foto-nova.jpg');
            // Se apagar() fosse sincrono (o bug do achado C), ele rodaria
            // antes da falha simulada abaixo e este ->never() cairia.
            $mock->shouldReceive('apagar')->never();
        });

        try {
            $this->servico()->aprovar($proposta, $admin);
            $this->fail('esperava falha ao salvar a proposta com nome nulo');
        } catch (QueryException) {
            // esperado: `pre_cadastros.nome` e NOT NULL.
        }

        $this->assertSame('membros/foto-antiga.jpg', $membro->fresh()?->foto);
    }

    public function test_aprovar_com_ajustes_do_revisor(): void
    {
        // O revisor completa o que a planilha nao trazia — sexo, por exemplo.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192', 'sexo' => null]);

        $membro = $this->servico()->aprovar($proposta, $admin, ['sexo' => 'F']);

        $this->assertSame('F', $membro->sexo?->value);
    }

    public function test_ajustes_do_revisor_sobrescrevem_valor_nao_nulo_da_proposta(): void
    {
        // Sem um valor nao-nulo na proposta para competir, um merge na ordem
        // errada (ajustes primeiro) passaria despercebido — o revisor precisa
        // vencer mesmo quando a proposta ja trouxe algo preenchido.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192', 'sexo' => 'F']);

        $membro = $this->servico()->aprovar($proposta, $admin, ['sexo' => 'M']);

        $this->assertSame('M', $membro->sexo?->value);
    }

    public function test_ajustes_do_revisor_nao_alteram_status_da_ficha(): void
    {
        // `status` e `#[Fillable]` em Membro, mas nao esta em
        // `camposDaProposta()` — um ajuste carregando `status` nao pode
        // dessincronizar `membros.status` do historico que o
        // GerenciarStatusDoMembro existe para proteger.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'status' => StatusMembro::Ativo,
        ]);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
        ]);

        $aprovado = $this->servico()->aprovar($proposta, $admin, ['status' => StatusMembro::Inativo]);

        $this->assertSame(StatusMembro::Ativo, $aprovado->status);
    }

    public function test_aprovar_com_cpf_ja_usado_por_outro_membro_e_recusado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192', 'nome' => 'Outra Pessoa']);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->expectException(ConflitoDeCpf::class);

        $this->servico()->aprovar($proposta, $admin);
    }

    public function test_conflito_de_cpf_nao_deixa_ficha_pela_metade(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        try {
            $this->servico()->aprovar($proposta, $admin);
        } catch (ConflitoDeCpf) {
            // esperado
        }

        $this->assertSame(1, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    public function test_aprovar_atualizacao_com_ficha_apagada_lanca_excecao(): void
    {
        // A ficha-alvo pode ter sido apagada (soft delete) entre o envio da
        // proposta e o clique em aprovar. `Membro::query()->findOrFail()` com
        // o escopo padrao devolveria um `ModelNotFoundException` cru — a
        // linha ainda ocupa o indice unico de CPF (soft delete), entao "sumiu"
        // sem aviso seria pior do que o proprio conflito de CPF que a guarda
        // ao lado ja trata.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $membro->delete();

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
        ]);

        $this->expectException(FichaAlvoIndisponivel::class);

        $this->servico()->aprovar($proposta, $admin);
    }

    public function test_lote_reporta_ficha_apagada_sem_perder_as_demais_propostas(): void
    {
        // O mesmo hazard do "48 de 50 silenciosos" que a checagem de CPF evita
        // — so que aqui a causa e uma ficha-alvo apagada, nao um CPF colidido.
        // Sem o catch alargado em `aprovarEmLote()`, o `FichaAlvoIndisponivel`
        // escaparia do laco e derrubaria a proposta boa que vem depois dela.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();

        $membroApagado = Membro::factory()->for($sede)->create(['cpf' => '00413032108']);
        $membroApagado->delete();

        $propostaComFichaApagada = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membroApagado->id,
            'cpf' => '00413032108',
            'nome' => 'Ficha Apagada',
        ]);
        $propostaBoa = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $resultado = $this->servico()->aprovarEmLote([$propostaComFichaApagada, $propostaBoa], $admin);

        $this->assertSame(1, $resultado->aprovados);
        $this->assertCount(1, $resultado->conflitos);
        $this->assertSame('Ficha Apagada', $resultado->conflitos[0]['nome']);
        $this->assertSame(StatusPreCadastro::Pendente, $propostaComFichaApagada->fresh()?->status);
    }

    public function test_lote_reporta_falha_de_foto_sem_perder_as_demais_propostas(): void
    {
        // A mesma familia de hazard das duas anteriores, agora pelo lado do
        // arquivo: um soluco de escrita (S3, disco cheio) no meio de um lote
        // de 740 nao pode custar as propostas que vem depois dela.
        // `FalhaAoMoverArquivo` so foi criada nesta rodada — sem ela herdar de
        // `FalhaAoAprovarProposta` e sem o catch de `aprovarEmLote()` capturar
        // a base, essa excecao escaparia do laco (o mesmo defeito do achado 1,
        // reaberto pela porta que o achado 2 abriu).
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();

        config(['filesystems.default' => 'local']);

        $disco = Mockery::mock(Filesystem::class);
        $disco->shouldReceive('exists')->once()->with('privado/foto.jpg')->andReturnTrue();
        $disco->shouldReceive('get')->once()->with('privado/foto.jpg')->andReturn('conteudo-da-foto');
        $disco->shouldReceive('put')->once()->andReturnFalse();
        $disco->shouldNotReceive('delete');

        Storage::shouldReceive('disk')->with('local')->andReturn($disco);

        $primeira = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        $comFotoRuim = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'cpf' => '06361063909',
            'nome' => 'Foto Com Falha',
            'foto' => 'privado/foto.jpg',
        ]);
        $terceira = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '41572548134']);

        $resultado = $this->servico()->aprovarEmLote([$primeira, $comFotoRuim, $terceira], $admin);

        $this->assertSame(2, $resultado->aprovados);
        $this->assertCount(1, $resultado->conflitos);
        $this->assertSame('Foto Com Falha', $resultado->conflitos[0]['nome']);
        // A terceira proposta, depois da que falhou, foi processada mesmo assim.
        $this->assertSame(StatusPreCadastro::Aprovado, $terceira->fresh()?->status);
        $this->assertSame(StatusPreCadastro::Pendente, $comFotoRuim->fresh()?->status);
    }

    public function test_recusar_guarda_o_motivo_e_libera_o_cpf(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->servico()->recusar($proposta, $admin, 'Ficha duplicada, já cadastrada em 2019.');
        $proposta->refresh();

        $this->assertSame(StatusPreCadastro::Recusado, $proposta->status);
        $this->assertSame('Ficha duplicada, já cadastrada em 2019.', $proposta->motivo_recusa);
        $this->assertNull($proposta->cpf_pendente);
        $this->assertSame(0, Membro::count());
    }

    public function test_lote_aprova_todas_e_reporta_as_que_conflitam(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();

        $boa = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        $conflitante = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'cpf' => '06361063909',
            'nome' => 'Marici Raquel',
        ]);
        Membro::factory()->for($sede)->create(['cpf' => '06361063909']);

        $resultado = $this->servico()->aprovarEmLote([$boa, $conflitante], $admin);

        $this->assertSame(1, $resultado->aprovados);
        $this->assertCount(1, $resultado->conflitos);
        $this->assertSame('Marici Raquel', $resultado->conflitos[0]['nome']);
        // A que conflitou continua na fila, nao some.
        $this->assertSame(StatusPreCadastro::Pendente, $conflitante->fresh()?->status);
    }

    public function test_lote_ignora_propostas_ja_resolvidas(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $resolvida = PreCadastro::factory()
            ->comStatus(StatusPreCadastro::Recusado)
            ->create(['cpf' => '00474330192']);

        $resultado = $this->servico()->aprovarEmLote([$resolvida], $admin);

        $this->assertSame(0, $resultado->aprovados);
        $this->assertSame(0, Membro::count());
    }
}
