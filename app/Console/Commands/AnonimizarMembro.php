<?php

namespace App\Console\Commands;

use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Services\AprovarPreCadastro;
use App\Services\ArquivoDoSistema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
        $this->warn('  Isto apaga nome, documentos, contatos, familia, foto e observacoes —');
        $this->warn('  inclusive de qualquer pre-cadastro ligado a esta pessoa.');
        $this->warn('  A operacao NAO tem volta.');
        $this->line('');

        if (! $this->option('force') && ! $this->confirm('Confirma a anonimizacao?', false)) {
            $this->line('Cancelado.');

            return self::SUCCESS;
        }

        $nomeAnterior = $membro->nome;

        DB::transaction(function () use ($membro): void {
            // Capturado antes do forceFill zerar a coluna: e a chave que
            // `anonimizarPreCadastros()` usa para achar uma duplicata em
            // quarentena/recusada que nunca chegou a ser vinculada a este
            // `Membro` (sem isso ela sobreviveria intacta ao pedido de
            // exclusao, com o mesmo CPF que acabou de sair da ficha).
            $cpfAnterior = $membro->cpf;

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

            // `pre_cadastros` guarda o mesmo payload pessoal da ficha (CPF,
            // endereco, foto...) e nao tinha nenhum caminho de apagamento
            // (achado da revisao final): a aprovacao copia os dados para
            // `Membro` mas nunca limpa a proposta original.
            $this->anonimizarPreCadastros($membro, $cpfAnterior);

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
     * `cargo` fica de fora de proposito: e um papel eclesiastico (diacono,
     * presbitero...) que a igreja usa pra contar quantos ocupantes de cada
     * funcao ela tem, nao um dado que aponta pra uma pessoa especifica — a
     * mesma logica que mantem `congregacao_id` e `forma_entrada`.
     *
     * @return array<string, mixed>
     */
    private function camposAnonimos(Membro $membro): array
    {
        return [
            'nome' => "Membro anonimizado #{$membro->id}",
            'foto' => null,
            'status' => StatusMembro::Desligado,

            // CPF e o identificador mais forte da ficha — a Task 2 (migration
            // `add_cpf_cargo_cidade_e_estado`) entrou depois deste comando
            // existir, e a lista abaixo nunca foi revisada para incluir as
            // colunas novas. Zerar o CPF aqui tem um efeito colateral bom de
            // graca: libera o indice unico que ele ocupava, que e a resposta
            // mais barata para o problema (separado, ainda em aberto) de um
            // membro com soft delete reservar o proprio CPF para sempre.
            'cpf' => null,
            'cidade' => null,
            'estado' => null,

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

    /**
     * Fecha o lado de `pre_cadastros`.
     *
     * Casa por `membro_id` (proposta ja promovida a esta ficha, atualizacao
     * ou a que originou o cadastro) e por CPF (cobre uma duplicata em
     * quarentena ou recusada que nunca chegou a ser vinculada a um
     * `Membro`, mas carrega o mesmo CPF — sem essa segunda condicao ela
     * sobreviveria intacta ao pedido de exclusao).
     *
     * **Scrub, nao delete.** A linha em si — status, quem revisou, quando,
     * o motivo textual a parte — tem valor de auditoria: e o registro de
     * que uma proposta chegou e o que a secretaria decidiu sobre ela,
     * mesma razao pela qual `Membro` vira "anonimizado" em vez de sumir.
     * O payload pessoal, esse nao precisa sobreviver a um pedido de
     * exclusao: fica reduzido ao mesmo "anonimizado #id" que `Membro` usa.
     *
     * `cargo` fica de fora pelo mesmo motivo de `camposAnonimos()`: papel
     * eclesiastico, nao identificador. `pertence_pg` fica de fora porque a
     * coluna e `NOT NULL` (`default(false)` na migration) — zera para
     * `false` em vez de `null`. A foto mora no disco **privado** da
     * aprovacao (`AprovarPreCadastro::DISCO_PRIVADO`), nao no disco de
     * `ArquivoDoSistema` (S3, so para fichas ja aprovadas) — por isso sai
     * direto pelo `Storage::disk()`, e nao pelo `$this->arquivos`.
     */
    private function anonimizarPreCadastros(Membro $membro, ?string $cpfAnterior): void
    {
        $disco = Storage::disk(AprovarPreCadastro::DISCO_PRIVADO);

        $camposParaZerar = array_diff(
            PreCadastro::camposDaProposta(),
            ['nome', 'cargo', 'pertence_pg'],
        );

        PreCadastro::query()
            ->where('membro_id', $membro->id)
            ->when($cpfAnterior !== null, fn ($consulta) => $consulta->orWhere('cpf', $cpfAnterior))
            ->get()
            ->each(function (PreCadastro $proposta) use ($disco, $camposParaZerar): void {
                if ($proposta->foto !== null) {
                    $disco->delete($proposta->foto);
                }

                // Mesmo raciocinio dos filhos do `Membro`: dados de
                // terceiros que so existem por causa desta proposta.
                $proposta->filhos()->delete();

                $proposta->forceFill([
                    ...array_fill_keys($camposParaZerar, null),
                    'nome' => "Pré-cadastro anonimizado #{$proposta->id}",
                    'foto' => null,
                    'pertence_pg' => false,
                    // IP de quem enviou o formulario publico e dado
                    // pessoal (LGPD) — nao entra em `camposDaProposta()`
                    // porque nao e campo de ficha, mas identifica tanto
                    // quanto o CPF que acabou de sair.
                    'consentimento_ip' => null,
                    // Texto escrito a mao pela secretaria — mesma logica
                    // do `motivo` em `membro_historico_status`: costuma
                    // conter nome e circunstancia ("ficha duplicada da
                    // Maria..."). `status`/`revisado_por`/`revisado_em`
                    // ficam: e a parte com valor de auditoria.
                    'motivo_recusa' => null,
                ])->save();
            });
    }
}
