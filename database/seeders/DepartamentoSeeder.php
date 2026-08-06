<?php

namespace Database\Seeders;

use App\Models\Congregacao;
use App\Models\Departamento;
use Illuminate\Database\Seeder;

/**
 * Os 21 departamentos da sede da IBPaz, com as lideranças reais.
 *
 * Idempotente: procura pelo nome dentro da sede antes de criar. As lideranças
 * entram como `lider_nome_livre` porque a maioria ainda não tem ficha de membro
 * cadastrada — quando tiver, basta apontar o `membro_id`.
 */
class DepartamentoSeeder extends Seeder
{
    /** @var list<array{nome: string, lideres: list<string>}> */
    private const DEPARTAMENTOS = [
        ['nome' => 'Atitude Jovens', 'lideres' => ['Bruno', 'Fer']],
        ['nome' => 'Atitude Mulher', 'lideres' => ['Erneza']],
        ['nome' => 'Atitude Solidária', 'lideres' => ['Cácia']],
        ['nome' => 'Atitude Teen', 'lideres' => ['Paulo Thyago', 'Ana']],
        ['nome' => 'Coral', 'lideres' => ['Aline']],
        ['nome' => 'Dep. Dança Restaurar', 'lideres' => ['Natasha']],
        ['nome' => "Dep. Infantil Kid's", 'lideres' => ['Dani Donda']],
        ['nome' => 'Bom Samaritano', 'lideres' => ['Pr Celso']],
        ['nome' => 'Dep. Teatro', 'lideres' => ['Douglas']],
        ['nome' => 'Diáconos', 'lideres' => ['Luiz']],
        ['nome' => 'EBD', 'lideres' => ['Breno']],
        ['nome' => 'Dejoca', 'lideres' => ['Diogo', 'Andressa']],
        ['nome' => 'Livraria', 'lideres' => ['Valéria']],
        ['nome' => 'Louvor', 'lideres' => ['Dubone']],
        ['nome' => 'Mídia', 'lideres' => ['Said']],
        ['nome' => "PG's", 'lideres' => ['Micheline']],
        ['nome' => 'Projeto de Deus', 'lideres' => ['Erita']],
        ['nome' => 'Recepção', 'lideres' => ['Eddyanne']],
        ['nome' => 'Secretaria', 'lideres' => ['Thiago']],
        ['nome' => 'Tesouraria', 'lideres' => ['Dimas']],
        ['nome' => 'Geral', 'lideres' => ['Isaias']],
    ];

    public function run(): void
    {
        $sede = Congregacao::sede();

        if ($sede === null) {
            $this->command->warn('Sede não encontrada — rode o CongregacaoSeeder antes.');

            return;
        }

        foreach (self::DEPARTAMENTOS as $dados) {
            $departamento = Departamento::firstOrCreate(
                ['congregacao_id' => $sede->id, 'nome' => $dados['nome']],
                ['ativo' => true],
            );

            foreach ($dados['lideres'] as $lider) {
                $departamento->lideres()->firstOrCreate(['lider_nome_livre' => $lider]);
            }
        }

        $this->command->info(count(self::DEPARTAMENTOS).' departamentos prontos na sede.');
    }
}
