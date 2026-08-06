<?php

namespace Tests\Feature\Relatorios;

use App\Enums\StatusCandidato;
use App\Models\CandidatoBatismo;
use App\Models\ChamadoManutencao;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\Membro;
use App\Models\TurmaBatismo;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * Central de relatorios.
 *
 * O conteudo do PDF e binario e nao vale a pena inspecionar; o que se garante
 * aqui e que cada relatorio gera sem erro, sai com o cabecalho certo e so abre
 * para quem tem `relatorios.visualizar`.
 */
class RelatorioTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    /**
     * Rotas de PDF, com os filtros que a tela costuma enviar.
     *
     * @return array<string, array{0: string, 1: array<string, string>}>
     */
    public static function relatoriosEmPdf(): array
    {
        return [
            'aniversariantes' => ['relatorios.membros.aniversariantes', ['mes' => '3']],
            'por departamento' => ['relatorios.membros.por-departamento', []],
            'sem departamento' => ['relatorios.membros.sem-departamento', []],
            'entradas e saidas' => ['relatorios.membros.entradas-e-saidas', []],
            'turmas de batismo' => ['relatorios.batismo.turmas', []],
            'batizados' => ['relatorios.batismo.batizados', []],
            'chamados por setor' => ['relatorios.manutencao.por-setor', []],
            'consolidado de eventos' => ['relatorios.eventos.consolidado', []],
        ];
    }

    #[DataProvider('relatoriosEmPdf')]
    public function test_relatorio_gera_pdf(string $rota, array $filtros): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->popularBase();

        $resposta = $this->actingAs($pastor)->get(route($rota, $filtros));

        $resposta->assertOk();
        $this->assertSame('application/pdf', $resposta->headers->get('content-type'));
        $this->assertStringContainsString('attachment;', (string) $resposta->headers->get('content-disposition'));
    }

    #[DataProvider('relatoriosEmPdf')]
    public function test_relatorio_nega_quem_nao_tem_permissao(string $rota, array $filtros): void
    {
        // Usuario sem papel nenhum: nao tem `relatorios.visualizar`.
        $this->semearPermissoes();
        // `ativo` vem do default do banco — sem o `fresh()` o middleware
        // `usuario.ativo` derruba a sessao antes de chegar na permissao.
        $comum = User::factory()->create()->fresh();

        $this->actingAs($comum)->get(route($rota, $filtros))->assertForbidden();
    }

    public function test_relatorio_de_membros_sai_em_excel(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->popularBase();

        $resposta = $this->actingAs($pastor)->get(route('relatorios.membros.excel'));

        $resposta->assertOk();
        $this->assertStringContainsString(
            'relatorio-membros.xlsx',
            (string) $resposta->headers->get('content-disposition'),
        );
    }

    public function test_central_de_relatorios_lista_somente_para_quem_pode_ver(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)
            ->get(route('relatorios.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('Relatorios/Index')
                ->has('congregacoes')
                ->has('opcoes.status_membro')
                ->has('opcoes.formas_entrada')
                ->where('ano_atual', (int) now()->year)
            );

        // `ativo` vem do default do banco — sem o `fresh()` o middleware
        // `usuario.ativo` derruba a sessao antes de chegar na permissao.
        $comum = User::factory()->create()->fresh();

        $this->actingAs($comum)->get(route('relatorios.index'))->assertForbidden();
    }

    public function test_periodo_invertido_nao_quebra_o_relatorio(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->popularBase();

        $this->actingAs($pastor)
            ->get(route('relatorios.membros.entradas-e-saidas', [
                'de' => now()->toDateString(),
                'ate' => now()->subYear()->toDateString(),
            ]))
            ->assertOk();
    }

    public function test_mes_fora_do_intervalo_cai_no_mes_corrente(): void
    {
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $this->popularBase();

        $this->actingAs($pastor)
            ->get(route('relatorios.membros.aniversariantes', ['mes' => '99']))
            ->assertOk();
    }

    /** Base minima para os relatorios terem o que imprimir. */
    private function popularBase(): void
    {
        $sede = Congregacao::factory()->sede()->create();

        Membro::factory()->count(3)->create(['congregacao_id' => $sede->id]);
        Membro::factory()->batizado()->create(['congregacao_id' => $sede->id]);

        $turma = TurmaBatismo::factory()->create(['congregacao_id' => $sede->id]);

        CandidatoBatismo::factory()->create([
            'turma_batismo_id' => $turma->id,
            'congregacao_id' => $sede->id,
            'status' => StatusCandidato::Batizado,
            'batismo_data' => now()->subMonth(),
        ]);

        ChamadoManutencao::factory()->count(2)->create(['congregacao_id' => $sede->id]);
        Evento::factory()->create([
            'congregacao_id' => $sede->id,
            'data_inicio' => now()->startOfMonth(),
        ]);
    }
}
