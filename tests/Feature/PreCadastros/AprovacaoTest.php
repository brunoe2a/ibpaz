<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\CargoEclesiastico;
use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\MembroHistoricoStatus;
use App\Models\PreCadastro;
use App\Services\AprovarPreCadastro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->assertSame(1, MembroHistoricoStatus::where('membro_id', $membro->id)->count());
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

    public function test_aprovar_com_ajustes_do_revisor(): void
    {
        // O revisor completa o que a planilha nao trazia — sexo, por exemplo.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192', 'sexo' => null]);

        $membro = $this->servico()->aprovar($proposta, $admin, ['sexo' => 'F']);

        $this->assertSame('F', $membro->sexo?->value);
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
