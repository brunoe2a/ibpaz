<?php

namespace App\Services;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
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
     * @throws ConflitoDeCpf
     */
    public function aprovar(PreCadastro $proposta, User $revisor, array $ajustes = []): Membro
    {
        return DB::transaction(function () use ($proposta, $revisor, $ajustes): Membro {
            $membro = $proposta->membro_id === null
                ? $this->criar($proposta, $ajustes)
                : $this->atualizar($proposta, $ajustes);

            $foto = $this->arquivos->mover($proposta->foto, self::DISCO_PRIVADO, 'membros');

            if ($foto !== null) {
                $this->arquivos->apagar($membro->foto);
                $membro->foto = $foto;
                $membro->save();
            }

            $this->sincronizarFilhos($proposta, $membro);

            $proposta->membro_id = $membro->getKey();
            $proposta->foto = null;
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
            } catch (ConflitoDeCpf $conflito) {
                $resultado->conflito($proposta->getKey(), $proposta->nome, $conflito->getMessage());
            }
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $ajustes
     *
     * @throws ConflitoDeCpf
     */
    private function criar(PreCadastro $proposta, array $ajustes): Membro
    {
        $this->garantirCpfLivre($proposta, membroExcluido: null);

        $membro = new Membro($this->campos($proposta, $ajustes));
        $membro->congregacao_id = $proposta->congregacao_id;
        $membro->status = StatusMembro::Ativo;
        $membro->forma_entrada = FormaEntrada::CadastroInicial;
        $membro->save();

        $this->status->registrarEntrada($membro);

        return $membro;
    }

    /**
     * @param  array<string, mixed>  $ajustes
     *
     * @throws ConflitoDeCpf
     */
    private function atualizar(PreCadastro $proposta, array $ajustes): Membro
    {
        /** @var Membro $membro */
        $membro = Membro::query()->findOrFail($proposta->membro_id);

        $this->garantirCpfLivre($proposta, membroExcluido: $membro->getKey());

        // O activity log do Spatie ja registra o diff campo a campo — nao
        // precisa de historico proprio para a atualizacao.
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

        return [...$campos, ...$ajustes];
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
