<?php

namespace Database\Seeders;

use App\Models\ContribuicaoTipo;
use App\Models\Fundo;
use App\Models\PlanoConta;
use Illuminate\Database\Seeder;

/**
 * Plano-base e tipos de contribuicao. Idempotente e so cria: o que a tesouraria mudou
 * depois continua como ela deixou.
 */
class FinanceiroSeeder extends Seeder
{
    private const RECEITAS = [
        '1.01' => 'Dízimos', '1.02' => 'Ofertas', '1.03' => 'Missões', '1.04' => 'Construção',
        '1.05' => 'Eventos', '1.06' => 'Cantina', '1.07' => 'Livraria', '1.08' => 'Doações', '1.09' => 'Outras receitas',
    ];

    private const DESPESAS = [
        '2.01' => 'Pessoal e prebendas', '2.02' => 'Água, luz e internet', '2.03' => 'Aluguel e condomínio',
        '2.04' => 'Manutenção', '2.05' => 'Missões', '2.06' => 'Ação social', '2.07' => 'Eventos',
        '2.08' => 'Material e escritório', '2.09' => 'Tarifas bancárias', '2.10' => 'Imobilizado', '2.11' => 'Outras despesas',
    ];

    /** Eventos e cantina so entram pelo espelho do evento. */
    private const AUTOMATICAS = ['1.05', '1.06', '2.07'];

    public function run(): void
    {
        $this->arvore('1', 'Receitas', 'receita', self::RECEITAS);
        $this->arvore('2', 'Despesas', 'despesa', self::DESPESAS);

        $missoes = Fundo::query()->firstOrCreate(['nome' => 'Missões'], ['descricao' => 'Ofertas destinadas a missões']);
        $construcao = Fundo::query()->firstOrCreate(['nome' => 'Construção'], ['descricao' => 'Ofertas destinadas à construção']);

        foreach ([
            ['Dízimo', '1.01', null], ['Oferta', '1.02', null],
            ['Missões', '1.03', $missoes->id], ['Construção', '1.04', $construcao->id],
        ] as [$nome, $codigo, $fundo]) {
            ContribuicaoTipo::query()->firstOrCreate(['nome' => $nome], [
                'plano_conta_id' => PlanoConta::query()->where('codigo', $codigo)->value('id'),
                'fundo_id' => $fundo,
            ]);
        }
    }

    /** @param array<string, string> $folhas */
    private function arvore(string $codigo, string $nome, string $tipo, array $folhas): void
    {
        $raiz = PlanoConta::query()->firstOrCreate(['codigo' => $codigo], [
            'nome' => $nome, 'tipo' => $tipo, 'aceita_lancamento' => false,
        ]);

        foreach ($folhas as $codigoFolha => $nomeFolha) {
            PlanoConta::query()->firstOrCreate(['codigo' => $codigoFolha], [
                'nome' => $nomeFolha,
                'tipo' => $tipo,
                'pai_id' => $raiz->id,
                'automatica' => in_array($codigoFolha, self::AUTOMATICAS, true),
                'imobilizado' => $codigoFolha === '2.10',
            ]);
        }
    }
}
