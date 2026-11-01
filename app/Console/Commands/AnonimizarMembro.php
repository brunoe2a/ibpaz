<?php

namespace App\Console\Commands;

use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Models\User;
use App\Models\Visitante;
use App\Services\AnonimizacaoDeVisitante;
use App\Services\AprovarPreCadastro;
use App\Services\ArquivoDoSistema;
use App\Support\VinculosDePessoa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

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
        private readonly AnonimizacaoDeVisitante $visitantes,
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

        $propostasAnonimizadas = DB::transaction(function () use ($membro): array {
            // Capturado antes do forceFill zerar a coluna: e a chave que
            // `anonimizarPreCadastros()` usa para achar uma duplicata em
            // quarentena/recusada que nunca chegou a ser vinculada a este
            // `Membro` (sem isso ela sobreviveria intacta ao pedido de
            // exclusao, com o mesmo CPF que acabou de sair da ficha).
            $cpfAnterior = $membro->cpf;
            $identificadores = array_values(array_filter([$membro->nome, $membro->cpf, $membro->email, $membro->celular]));

            // A foto sai do S3 junto — um arquivo com o rosto da pessoa
            // identifica tanto quanto o nome.
            $this->arquivos->apagar($membro->foto);

            // O descritor facial e dado biometrico, e as marcacoes em fotos dizem
            // que esta pessoa esteve ali. Aqui nao sobra nem a manual.
            $membro->rosto()->delete();
            $membro->vinculosEmFotos()->delete();

            // Sem isto a conta continuaria entrando, agora numa ficha sem dono.
            // Nome, e-mail e foto da conta identificam tanto quanto os da ficha.
            User::query()->where('membro_id', $membro->id)->get()->each(function (User $conta): void {
                $this->arquivos->apagar($conta->foto);
                $conta->notifications()->delete();
                $conta->syncRoles([]);
                activity()->withoutLogging(fn () => $conta->forceFill([
                    'name' => "Conta anonimizada #{$conta->id}",
                    'email' => "anonimizada-{$conta->id}@removido.invalid",
                    'foto' => null,
                    'password' => Str::random(64),
                    'remember_token' => null,
                    'ativo' => false,
                    'membro_id' => null,
                ])->save());
            });

            // Se a pessoa chegou como visitante, a ficha antiga continua com os dados.
            Visitante::withTrashed()->where('membro_id', $membro->id)->get()
                ->each(fn (Visitante $visitante) => $this->visitantes->anonimizar($visitante));

            // Os filhos sao dados de terceiros (muitas vezes menores) que so
            // existem por causa desta ficha: saem junto.
            $membro->filhos()->delete();

            // `Membro::getActivitylogOptions()` usa `logFillable()` — todo
            // campo fillable dirty (nome, cpf, endereco...) vira uma linha em
            // `activity_log` com o valor **antigo** em `attribute_changes.old`
            // antes mesmo deste `save()` terminar (achado critico da revisao
            // final: o proprio `forceFill()` que apaga o CPF da ficha e o que
            // grava o CPF de volta, numa tabela sem limpeza automatica
            // agendada). `withoutLogging()` desliga o log automatico do
            // Spatie so para este `save()` — o log manual mais abaixo, que
            // registra que a anonimizacao aconteceu, continua de fora dele.
            activity()->withoutLogging(
                fn () => $membro->forceFill($this->camposAnonimos($membro))->save(),
            );

            // O historico de status guarda motivo escrito a mao, que costuma
            // conter nome e circunstancia.
            $membro->historicoStatus()->update(['motivo' => null]);

            // `pre_cadastros` guarda o mesmo payload pessoal da ficha (CPF,
            // endereco, foto...) e nao tinha nenhum caminho de apagamento
            // (achado da revisao final): a aprovacao copia os dados para
            // `Membro` mas nunca limpa a proposta original.
            $propostas = $this->anonimizarPreCadastros($membro, $cpfAnterior);

            // A inscrição fica para a contagem do evento e a candidatura para a do
            // batismo; o que identifica a pessoa sai das duas.
            VinculosDePessoa::anonimizar('membro_id', $membro->id);

            // O log da criacao e de cada edicao guarda os valores antigos da ficha.
            Activity::query()->where('subject_type', $membro->getMorphClass())->where('subject_id', $membro->id)
                ->update(['attribute_changes' => null, 'properties' => null]);

            // E o de outras fichas pode citar a pessoa: o conjuge guarda o nome dela.
            foreach ($identificadores as $valor) {
                $trecho = trim((string) json_encode($valor), '"');

                Activity::query()->where(fn ($q) => $q->where('attribute_changes', 'like', "%{$trecho}%")->orWhere('properties', 'like', "%{$trecho}%"))
                    ->update(['attribute_changes' => null, 'properties' => null]);
            }

            activity('membro')
                ->performedOn($membro)
                ->log('Ficha anonimizada a pedido do titular (LGPD)');

            $membro->delete();

            return $propostas;
        });

        $this->line('');
        $this->info("  Ficha de {$nomeAnterior} anonimizada. O registro #{$membro->id} virou 'Membro anonimizado' e foi arquivado.");

        // Sem isto o operador nao tem como saber que o pedido tambem varreu
        // `pre_cadastros` — a unica pista hoje e o aviso antes da confirmacao.
        if ($propostasAnonimizadas === []) {
            $this->line('  Nenhum pre-cadastro ligado a esta pessoa foi encontrado.');
        } else {
            $ids = implode(', ', array_map(static fn (int $id): string => "#{$id}", $propostasAnonimizadas));
            $this->info('  '.count($propostasAnonimizadas)." pre-cadastro(s) tambem anonimizado(s): {$ids}.");
        }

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
            'consentimento_facial_em' => null,
            'consentimento_facial_por' => null,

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
     *
     * @return list<int> ids das propostas anonimizadas, para o operador ver
     *                   o que o comando tocou (hoje nao aparece em nenhuma
     *                   tela).
     */
    private function anonimizarPreCadastros(Membro $membro, ?string $cpfAnterior): array
    {
        $disco = Storage::disk(AprovarPreCadastro::DISCO_PRIVADO);

        $camposParaZerar = array_diff(
            PreCadastro::camposDaProposta(),
            ['nome', 'cargo', 'pertence_pg'],
        );

        $propostas = PreCadastro::query()
            ->where('membro_id', $membro->id)
            ->when($cpfAnterior !== null, fn ($consulta) => $consulta->orWhere('cpf', $cpfAnterior))
            ->get();

        /** @var list<int> $idsAnonimizados */
        $idsAnonimizados = [];

        foreach ($propostas as $proposta) {
            if ($proposta->foto !== null) {
                $disco->delete($proposta->foto);
            }

            // Mesmo raciocinio dos filhos do `Membro`: dados de terceiros
            // que so existem por causa desta proposta.
            $proposta->filhos()->delete();

            $dados = [
                ...array_fill_keys($camposParaZerar, null),
                'nome' => "Pré-cadastro anonimizado #{$proposta->id}",
                'foto' => null,
                'pertence_pg' => false,
                // IP de quem enviou o formulario publico e dado pessoal
                // (LGPD) — nao entra em `camposDaProposta()` porque nao e
                // campo de ficha, mas identifica tanto quanto o CPF que
                // acabou de sair.
                'consentimento_ip' => null,
                // Texto escrito a mao pela secretaria — mesma logica do
                // `motivo` em `membro_historico_status`: costuma conter
                // nome e circunstancia ("ficha duplicada da Maria...").
                // `status`/`revisado_por`/`revisado_em` ficam: e a parte
                // com valor de auditoria.
                'motivo_recusa' => null,
            ];

            // Uma proposta ainda pendente, com CPF agora nulo, passaria
            // batido por `AprovarPreCadastro::garantirCpfLivre()` (early
            // return em CPF nulo) — um clique em "Aprovar" criaria um
            // `Membro` em branco chamado "Pré-cadastro anonimizado #id"
            // (achado da revisao final). Uma proposta anonimizada nunca
            // pode virar ficha: sai da fila do mesmo jeito que uma recusa
            // manual sairia, sem preencher `motivo_recusa` (ja zerado
            // acima, e nao ha motivo de secretaria pra registrar aqui).
            if ($proposta->status === StatusPreCadastro::Pendente) {
                $dados['status'] = StatusPreCadastro::Recusado;
            }

            // `motivo_recusa` esta na lista curta de `PreCadastro::logOnly()`
            // (Task 4) — feita curta exatamente para nao duplicar o payload
            // pessoal da ficha dentro de `activity_log`. Zera-lo num `save()`
            // logado gravaria o texto antigo em `attribute_changes.old`
            // mesmo assim (mesma falha do achado critico, agora em
            // `pre_cadastros`) — `withoutLogging()` fecha essa porta aqui
            // tambem.
            activity()->withoutLogging(fn () => $proposta->forceFill($dados)->save());

            $idsAnonimizados[] = $proposta->id;
        }

        return $idsAnonimizados;
    }
}
