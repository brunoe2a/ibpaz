<?php

namespace Tests\Feature\Usuarios;

use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * O que cada papel pode em cada modulo, escrito por extenso.
 *
 * A repeticao e proposital: esta tabela e o desenho que se quer, e `porPapel()` e o
 * codigo que tenta chegar nele. Modulo ou papel novo sem linha aqui derruba o teste,
 * entao ninguem acrescenta um deles sem decidir quem recebe o que.
 */
class MatrizDePermissoesTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private const TUDO = ['visualizar', 'cadastrar', 'editar', 'deletar'];

    private const LER = ['visualizar'];

    private const NADA = [];

    /** @return array<string, array<string, list<string>>> */
    private static function matriz(): array
    {
        $tudoMenosApagar = ['visualizar', 'cadastrar', 'editar'];

        return [
            Permissoes::PAPEL_ADMINISTRADOR => ['comunicacao' => [...self::TUDO, 'enviar'], 'financeiro' => [...self::TUDO, 'fechar', 'aprovar'], 'infantil' => [...self::TUDO, 'excepcional', 'exportar'], 'gabinete' => self::NADA, 'gabinete-agenda' => self::NADA] + array_fill_keys(Permissoes::MODULOS, self::TUDO),
            Permissoes::PAPEL_PASTOR => ['usuarios' => $tudoMenosApagar, 'comunicacao' => [...self::TUDO, 'enviar'], 'whatsapp' => self::NADA, 'financeiro' => [...self::TUDO, 'fechar', 'aprovar'], 'contribuicoes' => self::NADA, 'infantil' => [...self::TUDO, 'excepcional', 'exportar']]
                + array_fill_keys(Permissoes::MODULOS, self::TUDO),
            Permissoes::PAPEL_SECRETARIA => [
                'financeiro' => self::NADA,
                'contribuicoes' => self::NADA,
                'infantil' => self::NADA,
                'gabinete' => self::NADA,
                'gabinete-agenda' => self::TUDO,
                'patrimonio' => ['visualizar'],
                'usuarios' => self::LER,
                'congregacoes' => self::LER,
                'membros' => self::TUDO,
                'pre-cadastros' => self::TUDO,
                'visitantes' => self::TUDO,
                'batismo' => self::TUDO,
                'transferencias' => self::TUDO,
                'departamentos' => self::LER,
                'manutencao' => self::LER,
                'cozinha' => self::LER,
                'calendario' => self::TUDO,
                'agenda' => self::TUDO,
                'tarefas' => self::TUDO,
                'ebd' => self::TUDO,
                'pequenos-grupos' => self::LER,
                'eventos' => self::TUDO,
                'portaria' => self::TUDO,
                'galeria' => self::TUDO,
                'site' => self::TUDO,
                'comunicacao' => [...self::TUDO, 'enviar'],
                'whatsapp' => self::NADA,
                'relatorios' => self::LER,
            ],
            Permissoes::PAPEL_LIDER_DEPARTAMENTO => [
                'membros' => self::LER,
                'departamentos' => ['visualizar', 'editar'],
                'comunicacao' => ['visualizar', 'cadastrar', 'editar', 'enviar'],
                'ebd' => $tudoMenosApagar,
                'pequenos-grupos' => self::TUDO,
                'patrimonio' => ['visualizar'],
                'relatorios' => self::LER,
            ] + array_fill_keys(Permissoes::MODULOS, self::NADA),
            Permissoes::PAPEL_PORTARIA => ['portaria' => ['visualizar', 'cadastrar']]
                + array_fill_keys(Permissoes::MODULOS, self::NADA),
            Permissoes::PAPEL_RECEPCAO => ['visitantes' => ['visualizar', 'cadastrar']]
                + array_fill_keys(Permissoes::MODULOS, self::NADA),
            Permissoes::PAPEL_TESOUREIRO => ['financeiro' => [...self::TUDO, 'fechar', 'aprovar'], 'contribuicoes' => self::TUDO]
                + array_fill_keys(Permissoes::MODULOS, self::NADA),
            Permissoes::PAPEL_CONSELHO_FISCAL => ['financeiro' => self::LER] + array_fill_keys(Permissoes::MODULOS, self::NADA),
            Permissoes::PAPEL_KIDS => ['infantil' => ['visualizar', 'cadastrar']] + array_fill_keys(Permissoes::MODULOS, self::NADA),
            Permissoes::PAPEL_MEMBRO => array_fill_keys(Permissoes::MODULOS, self::NADA),
        ];
    }

    /** @return array<string, array{string}> */
    public static function papeis(): array
    {
        return array_combine(Permissoes::PAPEIS, array_map(
            fn (string $papel): array => [$papel],
            Permissoes::PAPEIS,
        ));
    }

    #[DataProvider('papeis')]
    public function test_papel_recebe_exatamente_o_que_a_matriz_diz(string $papel): void
    {
        $this->semearPermissoes();

        $esperado = [];

        foreach (self::matriz()[$papel] as $modulo => $acoes) {
            foreach ($acoes as $acao) {
                $esperado[] = "{$modulo}.{$acao}";
            }
        }

        sort($esperado);

        $recebido = Role::findByName($papel, 'web')->permissions->pluck('name')->sort()->values()->all();

        $this->assertSame($esperado, $recebido);
    }

    public function test_todo_papel_e_todo_modulo_tem_linha_na_matriz(): void
    {
        $matriz = self::matriz();

        $this->assertEqualsCanonicalizing(Permissoes::PAPEIS, array_keys($matriz));

        foreach ($matriz as $papel => $modulos) {
            $this->assertEqualsCanonicalizing(Permissoes::MODULOS, array_keys($modulos), "Papel {$papel}");
        }
    }

    public function test_permissoes_saem_do_papel_e_chegam_ao_usuario(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $membro = User::factory()->create();
        $membro->assignRole(Permissoes::PAPEL_MEMBRO);

        $this->assertTrue($secretaria->can('membros.deletar'));
        $this->assertFalse($secretaria->can('usuarios.editar'));
        $this->assertFalse($membro->can('membros.visualizar'));
    }

    public function test_modulo_restrito_nao_vem_por_heranca(): void
    {
        $papeis = Permissoes::porPapel([...Permissoes::MODULOS, 'gabinete', 'contribuicoes', 'financeiro']);

        $this->assertSame([], array_intersect(Permissoes::doModulo('gabinete'), $papeis[Permissoes::PAPEL_ADMINISTRADOR]));
        $this->assertSame([], array_intersect(Permissoes::doModulo('contribuicoes'), $papeis[Permissoes::PAPEL_PASTOR]));

        foreach (['gabinete', 'contribuicoes', 'financeiro'] as $modulo) {
            $this->assertSame([], array_intersect(Permissoes::doModulo($modulo), $papeis[Permissoes::PAPEL_SECRETARIA]), $modulo);
        }

        $this->assertContains('gabinete.visualizar', $papeis[Permissoes::PAPEL_PASTOR]);
        $this->assertContains('contribuicoes.visualizar', $papeis[Permissoes::PAPEL_ADMINISTRADOR]);
        $this->assertContains('financeiro.editar', $papeis[Permissoes::PAPEL_PASTOR]);
    }

    public function test_modulo_comum_novo_continua_herdando_como_antes(): void
    {
        $papeis = Permissoes::porPapel([...Permissoes::MODULOS, 'modulo-comum']);

        $this->assertContains('modulo-comum.deletar', $papeis[Permissoes::PAPEL_ADMINISTRADOR]);
        $this->assertContains('modulo-comum.deletar', $papeis[Permissoes::PAPEL_PASTOR]);
        $this->assertContains('modulo-comum.visualizar', $papeis[Permissoes::PAPEL_SECRETARIA]);
        $this->assertNotContains('modulo-comum.editar', $papeis[Permissoes::PAPEL_SECRETARIA]);
    }

    public function test_regra_de_modulo_que_ainda_nao_existe_nao_concede_nada(): void
    {
        $this->assertNotContains('gabinete.visualizar', Permissoes::todas(['membros']));
        $this->assertNotContains('gabinete.visualizar', Permissoes::porPapel(['membros'])[Permissoes::PAPEL_PASTOR]);
    }

    public function test_acao_extra_entra_junto_com_o_modulo(): void
    {
        $this->assertContains('financeiro.fechar', Permissoes::todas(['financeiro']));
        $this->assertContains('financeiro.aprovar', Permissoes::doModulo('financeiro'));
        $this->assertContains('comunicacao.enviar', Permissoes::todas(['comunicacao']));
        $this->assertCount(4, Permissoes::doModulo('membros'));
    }
}
