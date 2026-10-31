<?php

namespace App\Console\Commands;

use App\Exceptions\PlanilhaIlegivel;
use App\Models\Congregacao;
use App\Services\ImportadorDeFichas;
use App\Support\ResultadoDaImportacao;
use Illuminate\Console\Command;

/**
 * Importa as fichas do sistema antigo como pre-cadastro pendente.
 *
 * Uso tipico, com os dois arquivos de uma vez:
 *
 *   php artisan ibpaz:importar-fichas \
 *       storage/app/private/ficha-1.xls \
 *       storage/app/private/ficha-2.xls
 *
 * Sempre rodar antes com `--dry-run`: ele faz o trabalho inteiro e nao grava,
 * entao o relatorio sai igual e da para conferir os avisos com calma.
 */
class ImportarFichas extends Command
{
    protected $signature = 'ibpaz:importar-fichas
                            {arquivos* : Caminhos dos .xls exportados do sistema antigo}
                            {--congregacao= : ID da congregacao de destino (padrao: a sede)}
                            {--dry-run : Roda tudo e nao grava nada}';

    protected $description = 'Importa fichas do sistema antigo para a fila de pre-cadastro';

    public function __construct(private readonly ImportadorDeFichas $importador)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $congregacao = $this->congregacao();

        if ($congregacao === null) {
            return self::FAILURE;
        }

        /** @var list<string> $arquivos */
        $arquivos = $this->argument('arquivos');

        // Confere TODOS os caminhos antes de importar qualquer um. Cada linha
        // e sua propria transacao (ver ImportadorDeFichas::processar()) — se a
        // checagem morasse dentro do laco de importacao, um arquivo digitado
        // errado no meio da lista deixaria os arquivos anteriores gravados
        // sem que o relatorio saisse, e o operador perderia o rastro do que
        // ja entrou na fila.
        foreach ($arquivos as $arquivo) {
            if (! is_file($arquivo)) {
                $this->error("Arquivo nao encontrado: {$arquivo}");

                return self::FAILURE;
            }
        }

        $simular = (bool) $this->option('dry-run');
        $total = new ResultadoDaImportacao;

        if ($simular) {
            $this->warn('  Modo simulacao: nada sera gravado.');
            $this->line('');
        }

        foreach ($arquivos as $arquivo) {
            $this->line("  Lendo <options=bold>{$arquivo}</>...");

            try {
                $total->somar($this->importador->importar($arquivo, $congregacao, $simular));
            } catch (PlanilhaIlegivel $erro) {
                $this->error($erro->getMessage());

                // O que ja foi importado nos arquivos anteriores a este fica
                // gravado (cada linha e sua propria transacao) — reportar
                // aqui e o que evita que o operador perca o rastro do que
                // entrou na fila antes do arquivo ilegivel.
                $this->relatorio($total, $congregacao);

                return self::FAILURE;
            }
        }

        $this->relatorio($total, $congregacao);

        return self::SUCCESS;
    }

    private function congregacao(): ?Congregacao
    {
        $id = $this->option('congregacao');

        if ($id !== null) {
            $id = (int) $id;
            $congregacao = Congregacao::find($id);

            if ($congregacao === null) {
                $this->error("Congregacao #{$id} nao encontrada.");
            }

            return $congregacao;
        }

        $sede = Congregacao::sede();

        if ($sede === null) {
            $this->error('Nao existe congregacao sede. Rode o CongregacaoSeeder ou passe --congregacao=.');
        }

        return $sede;
    }

    private function relatorio(ResultadoDaImportacao $resultado, Congregacao $congregacao): void
    {
        $this->line('');
        $this->line("  Congregacao de destino: <options=bold>{$congregacao->nome}</>");
        $this->line('');

        $this->table(
            ['Lidos', 'Criados', 'Atualizados', 'Pulados', 'Rejeitados'],
            [[
                $resultado->lidos,
                $resultado->criados,
                $resultado->atualizados,
                $resultado->pulados,
                $resultado->rejeitados,
            ]],
        );

        if ($resultado->avisos === []) {
            $this->info('  Nenhum caso pendente de conferencia.');

            return;
        }

        $this->line('');
        $this->warn('  '.count($resultado->avisos).' caso(s) precisam de conferencia:');
        $this->line('');

        $this->table(
            ['Linha', 'Nome', 'Motivo'],
            array_map(
                static fn (array $aviso): array => [$aviso['linha'], $aviso['nome'], $aviso['motivo']],
                $resultado->avisos,
            ),
        );
    }
}
