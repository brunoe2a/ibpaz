<?php

namespace App\Services;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Exceptions\FalhaAoAprovarProposta;
use App\Exceptions\FalhaAoMoverArquivo;
use App\Exceptions\FichaAlvoIndisponivel;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Models\User;
use App\Support\ResultadoDoLote;
use Illuminate\Support\Facades\DB;

/**
 * Promove uma proposta de ficha a ficha de verdade.
 *
 * Dois caminhos, uma transacao:
 *
 * - proposta **nova** (`membro_id` nulo) -> nasce um `Membro`
 * - proposta de **atualizacao** -> os campos entram na ficha que ja existe
 *
 * A checagem anti-duplicata acontece **aqui**, e nao so na importacao: entre o
 * envio da proposta e a aprovacao pode ter nascido uma ficha com o mesmo CPF —
 * pelo cadastro interno, por outra aprovacao, pelo batismo. Sem essa checagem
 * o `save()` estouraria no indice unico com um erro de banco cru, no meio de
 * um lote.
 */
class AprovarPreCadastro
{
    /** Disco onde a foto do pre-cadastro fica ate ser aprovada. */
    public const DISCO_PRIVADO = 'local';

    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
        private readonly GerenciarStatusDoMembro $status,
    ) {}

    /**
     * @param  array<string, mixed>  $ajustes  Correcoes do revisor na hora de aprovar
     *
     * As tres excecoes abaixo compartilham a base `FalhaAoAprovarProposta`,
     * que e o que `aprovarEmLote()` captura — uma quarta excecao de dominio
     * entra no catch de graca, sem precisar editar aquele metodo.
     *
     * @throws ConflitoDeCpf
     * @throws FichaAlvoIndisponivel
     * @throws FalhaAoMoverArquivo
     */
    public function aprovar(PreCadastro $proposta, User $revisor, array $ajustes = []): Membro
    {
        return DB::transaction(function () use ($proposta, $revisor, $ajustes): Membro {
            $membro = $proposta->membro_id === null
                ? $this->criar($proposta, $ajustes, $revisor)
                : $this->atualizar($proposta, $ajustes);

            // Pode lancar FalhaAoMoverArquivo (escrita no destino falhou) — a
            // excecao reverte a transacao inteira, entao a foto original
            // (ainda no disco privado) nunca e apagada e a proposta nao e
            // marcada como aprovada pela metade.
            $foto = $this->arquivos->mover($proposta->foto, self::DISCO_PRIVADO, 'membros');

            if ($foto !== null) {
                // Guarda o caminho antigo antes de sobrescrever: se algo depois
                // daqui lancar, a transacao reverte `membros.foto` de volta
                // para este valor — entao o arquivo dele nao pode ter sumido
                // ainda. Mesmo raciocinio do delete adiado em
                // `ArquivoDoSistema::mover()` (achado 10), aplicado aqui ao
                // apagar da foto antiga no destino.
                $fotoAnterior = $membro->foto;
                $membro->foto = $foto;
                $membro->save();
                // So marca a proposta como "sem foto propria" quando a copia
                // de fato resolveu um caminho novo — devolver null de `mover()`
                // por origem ausente/vazia/ilegivel nao pode apagar o ponteiro
                // como se a copia tivesse dado certo (achado B).
                $proposta->foto = null;

                if ($fotoAnterior !== null) {
                    DB::afterCommit(fn () => $this->arquivos->apagar($fotoAnterior));
                }
            }

            $this->sincronizarFilhos($proposta, $membro);

            $proposta->membro_id = $membro->getKey();
            $proposta->status = StatusPreCadastro::Aprovado;
            $proposta->revisado_por = $revisor->getKey();
            $proposta->revisado_em = now();
            $proposta->save();

            return $membro;
        });
    }

    public function recusar(PreCadastro $proposta, User $revisor, string $motivo): void
    {
        $proposta->status = StatusPreCadastro::Recusado;
        $proposta->motivo_recusa = $motivo;
        $proposta->revisado_por = $revisor->getKey();
        $proposta->revisado_em = now();
        $proposta->save();
    }

    /**
     * @param  iterable<PreCadastro>  $propostas
     */
    public function aprovarEmLote(iterable $propostas, User $revisor): ResultadoDoLote
    {
        $resultado = new ResultadoDoLote;

        foreach ($propostas as $proposta) {
            // Uma proposta ja resolvida entre a montagem da tela e o clique nao
            // e erro — e so uma tela desatualizada. Passa batido.
            if ($proposta->status !== StatusPreCadastro::Pendente) {
                continue;
            }

            try {
                $this->aprovar($proposta, $revisor);
                $resultado->aprovados++;
            } catch (FalhaAoAprovarProposta $erro) {
                // Captura a base, nao cada subtipo: CPF colidido, ficha que
                // sumiu, foto que nao copiou — sao todas falhas de dado
                // esperaveis por proposta, nenhuma pode derrubar o lote
                // inteiro. Um quinto subtipo de dominio entra aqui de graca,
                // sem precisar editar este catch de novo. Qualquer excecao que
                // NAO seja FalhaAoAprovarProposta continua subindo: um bug de
                // verdade nao deve virar "conflito" silencioso no relatorio.
                $resultado->conflito($proposta->getKey(), $proposta->nome, $erro->getMessage());
            }
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $ajustes
     *
     * @throws ConflitoDeCpf
     */
    private function criar(PreCadastro $proposta, array $ajustes, User $revisor): Membro
    {
        $this->garantirCpfLivre($proposta, membroExcluido: null);

        $membro = new Membro($this->campos($proposta, $ajustes));
        $membro->congregacao_id = $proposta->congregacao_id;
        $membro->status = StatusMembro::Ativo;
        $membro->forma_entrada = FormaEntrada::CadastroInicial;
        $membro->save();

        $this->status->registrarEntrada($membro, $revisor);

        return $membro;
    }

    /**
     * @param  array<string, mixed>  $ajustes
     *
     * @throws ConflitoDeCpf
     * @throws FichaAlvoIndisponivel
     */
    private function atualizar(PreCadastro $proposta, array $ajustes): Membro
    {
        // `withTrashed()`: a ficha pode ter sido apagada (soft delete) entre o
        // envio da proposta e a aprovacao. `findOrFail` com o escopo padrao
        // devolveria `ModelNotFoundException` cru — e, no lote, isso escapa do
        // `catch` de baixo e derruba todas as propostas depois dela.
        $membro = Membro::withTrashed()->find($proposta->membro_id);

        if ($membro === null || $membro->trashed()) {
            throw new FichaAlvoIndisponivel($proposta->getKey(), (int) $proposta->membro_id);
        }

        $this->garantirCpfLivre($proposta, membroExcluido: $membro->getKey());

        // O activity log do Spatie ja registra o diff campo a campo — nao
        // precisa de historico proprio para a atualizacao.
        //
        // `congregacao_id` fica de fora de proposito (ao contrario de
        // `criar()`, que o define explicitamente): mudar a congregacao de uma
        // ficha existente e assunto do modulo de transferencias, nao de uma
        // proposta de atualizacao de dados.
        $membro->fill($this->campos($proposta, $ajustes));
        $membro->save();

        return $membro;
    }

    /**
     * Os valores da proposta, com os ajustes do revisor por cima.
     *
     * Campo nulo na proposta nao apaga o que a ficha ja tem: quem atualiza o
     * endereco pelo link publico e deixa a profissao em branco nao esta pedindo
     * para apagar a profissao.
     *
     * `$ajustes` e filtrado pela mesma lista de `camposDaProposta()` antes de
     * entrar no `fill()`/construtor do `Membro`. Sem isso, um `$ajustes` vindo
     * de uma request HTTP (Task 9) poderia carregar `status`, `forma_entrada`
     * ou `congregacao_id` — todos `#[Fillable]` em `Membro` — e reescrever a
     * ficha por fora do `GerenciarStatusDoMembro` (dessincronizando
     * `membros.status` do historico) ou por fora do modulo de transferencias.
     * A defesa mora aqui, no service, e nao so no controller: o service tem
     * que ser seguro para qualquer chamador, nao so para o Task 9 de hoje.
     *
     * @param  array<string, mixed>  $ajustes
     * @return array<string, mixed>
     */
    private function campos(PreCadastro $proposta, array $ajustes): array
    {
        $campos = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $valor = $proposta->{$campo};

            if ($valor !== null) {
                $campos[$campo] = $valor;
            }
        }

        $ajustesPermitidos = array_intersect_key($ajustes, array_flip(PreCadastro::camposDaProposta()));

        return [...$campos, ...$ajustesPermitidos];
    }

    /**
     * @throws ConflitoDeCpf
     */
    private function garantirCpfLivre(PreCadastro $proposta, ?int $membroExcluido): void
    {
        if ($proposta->cpf === null) {
            return;
        }

        $existente = Membro::withTrashed()
            ->where('cpf', $proposta->cpf)
            ->when($membroExcluido !== null, fn ($consulta) => $consulta->whereKeyNot($membroExcluido))
            ->first();

        if ($existente !== null) {
            throw new ConflitoDeCpf($proposta->cpf, $existente->getKey(), $existente->nome);
        }
    }

    private function sincronizarFilhos(PreCadastro $proposta, Membro $membro): void
    {
        foreach ($proposta->filhos as $filho) {
            // `firstOrCreate` porque aprovar uma atualizacao de quem ja tinha
            // filhos cadastrados nao pode duplicar a lista.
            $membro->filhos()->firstOrCreate(
                ['nome' => $filho->nome],
                ['data_nascimento' => $filho->data_nascimento],
            );
        }
    }
}
