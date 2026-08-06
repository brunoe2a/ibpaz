<?php

namespace App\Console\Commands;

use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Services\ArquivoDoSistema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Direito de exclusao da LGPD (art. 18, VI).
 *
 * O titular pode pedir que seus dados sejam apagados, mas a igreja precisa
 * manter o registro estatistico — quantas pessoas foram batizadas em 2026 nao
 * deixa de ser verdade porque uma delas pediu para sair. Por isso a ficha e
 * **anonimizada**, nao apagada: some tudo que identifica a pessoa e ficam os
 * numeros (congregacao, forma de entrada, datas).
 *
 * Uso: `php artisan ibpaz:anonimizar-membro 42`
 */
class AnonimizarMembro extends Command
{
    protected $signature = 'ibpaz:anonimizar-membro
                            {membro : ID do membro que pediu a exclusao}
                            {--force : Nao perguntar a confirmacao}';

    protected $description = 'Anonimiza a ficha de um membro a pedido do titular (LGPD)';

    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $id = (int) $this->argument('membro');
        $membro = Membro::withTrashed()->find($id);

        if ($membro === null) {
            $this->error("Membro #{$id} nao encontrado.");

            return self::FAILURE;
        }

        $this->line('');
        $this->line("  Membro: <options=bold>{$membro->nome}</> (#{$membro->id})");
        $this->line("  Congregacao: {$membro->congregacao->nome}");
        $this->line('');
        $this->warn('  Isto apaga nome, documentos, contatos, familia, foto e observacoes.');
        $this->warn('  A operacao NAO tem volta.');
        $this->line('');

        if (! $this->option('force') && ! $this->confirm('Confirma a anonimizacao?', false)) {
            $this->line('Cancelado.');

            return self::SUCCESS;
        }

        $nomeAnterior = $membro->nome;

        DB::transaction(function () use ($membro): void {
            // A foto sai do S3 junto — um arquivo com o rosto da pessoa
            // identifica tanto quanto o nome.
            $this->arquivos->apagar($membro->foto);

            // Os filhos sao dados de terceiros (muitas vezes menores) que so
            // existem por causa desta ficha: saem junto.
            $membro->filhos()->delete();

            $membro->forceFill($this->camposAnonimos($membro))->save();

            // O historico de status guarda motivo escrito a mao, que costuma
            // conter nome e circunstancia.
            $membro->historicoStatus()->update(['motivo' => null]);

            activity('membro')
                ->performedOn($membro)
                ->log('Ficha anonimizada a pedido do titular (LGPD)');

            $membro->delete();
        });

        $this->line('');
        $this->info("  Ficha de {$nomeAnterior} anonimizada. O registro #{$membro->id} virou 'Membro anonimizado' e foi arquivado.");
        $this->line('');

        return self::SUCCESS;
    }

    /**
     * O que fica: congregacao, forma de entrada, datas e status — o que a
     * igreja usa para contar. O que sai: tudo que aponta para uma pessoa.
     *
     * @return array<string, mixed>
     */
    private function camposAnonimos(Membro $membro): array
    {
        return [
            'nome' => "Membro anonimizado #{$membro->id}",
            'foto' => null,
            'status' => StatusMembro::Desligado,

            'data_nascimento' => null,
            'natural_de' => null,
            'nome_pai' => null,
            'nome_mae' => null,

            'endereco' => null,
            'bairro' => null,
            'cep' => null,
            'telefone_residencial' => null,
            'celular' => null,
            'email' => null,

            'ocupacao_principal' => null,
            'empresa' => null,
            'telefone_empresa' => null,
            'endereco_empresa' => null,
            'curso_formacao' => null,

            'igreja_anterior_nome' => null,
            'igreja_anterior_cidade' => null,
            'igreja_anterior_estado' => null,

            'preferencia_esporte' => null,
            'preferencia_comida' => null,
            'preferencia_leitura' => null,
            'talentos' => null,

            'conjuge_nome' => null,
            'conjuge_escolaridade' => null,
            'conjuge_profissao' => null,
            'conjuge_religiao' => null,
            'data_casamento' => null,

            'pg_qual' => null,
            'motivo_escolha_ibpaz' => null,
            'observacoes' => null,
        ];
    }
}
