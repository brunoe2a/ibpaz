<?php

namespace App\Services\Pg;

use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\User;
use App\Services\RecorteDeLider;
use Closure;

/**
 * Quem faz o que num PG. Lider, supervisor e participante valem pelo vinculo com a
 * ficha, sem papel novo, e pedido de oracao e endereco de casa passam por aqui.
 */
class AcessoAoPg
{
    public const DEPARTAMENTO = "PG's";

    public function __construct(private readonly RecorteDeLider $recorte) {}

    /** Lider de departamento so entra se liderar o departamento de PGs. */
    public function noRecorte(User $usuario): bool
    {
        return $this->recorte->permite($usuario, self::DEPARTAMENTO);
    }

    /** Permissao do modulo, ja com o recorte do lider de departamento. */
    public function gestor(User $usuario): bool
    {
        return $usuario->can('pequenos-grupos.editar') && $this->noRecorte($usuario);
    }

    public function papelDoLider(User $usuario, PequenoGrupo $grupo): ?string
    {
        if ($usuario->membro_id === null) {
            return null;
        }

        return PgLider::query()
            ->where('pequeno_grupo_id', $grupo->id)
            ->where('membro_id', $usuario->membro_id)
            ->whereNull('fim')
            ->value('papel');
    }

    /** Titular e auxiliar lancam. Em formacao acompanha. */
    public function podeLancar(User $usuario, PequenoGrupo $grupo): bool
    {
        return in_array($this->papelDoLider($usuario, $grupo), ['lider', 'auxiliar'], true);
    }

    public function supervisiona(User $usuario, PequenoGrupo $grupo): bool
    {
        return $usuario->membro_id !== null && $grupo->regiao?->supervisor_membro_id === $usuario->membro_id;
    }

    public function coordena(User $usuario, PequenoGrupo $grupo): bool
    {
        return $usuario->membro_id !== null && $grupo->regiao?->rede?->coordenador_membro_id === $usuario->membro_id;
    }

    public function participa(User $usuario, PequenoGrupo $grupo): bool
    {
        return $usuario->membro_id !== null && PgParticipante::query()
            ->where('pequeno_grupo_id', $grupo->id)
            ->where('membro_id', $usuario->membro_id)
            ->whereNull('saida')
            ->exists();
    }

    /** Fala de terceiros e assunto intimo. Em formacao e auxiliar nao entram. */
    public function vePedidosDeOracao(User $usuario, PequenoGrupo $grupo): bool
    {
        return $this->papelDoLider($usuario, $grupo) === 'lider'
            || $this->supervisiona($usuario, $grupo)
            || $this->gestor($usuario);
    }

    /**
     * `vePedidosDeOracao` para listas: guarda a resposta por PG, senao cada linha
     * repetiria as consultas.
     *
     * @return Closure(PequenoGrupo): bool
     */
    public function filtroDeOracao(User $usuario): Closure
    {
        $gestor = $this->gestor($usuario);
        $respostas = [];

        return function (PequenoGrupo $grupo) use ($usuario, $gestor, &$respostas): bool {
            return $gestor || ($respostas[$grupo->id] ??= $this->vePedidosDeOracao($usuario, $grupo));
        };
    }

    /** E a casa de alguem. */
    public function veEndereco(User $usuario, PequenoGrupo $grupo): bool
    {
        return $this->participa($usuario, $grupo)
            || $this->papelDoLider($usuario, $grupo) !== null
            || $this->supervisiona($usuario, $grupo)
            || $this->coordena($usuario, $grupo)
            || $this->gestor($usuario);
    }

    /** Dentro do portal: quem tem qualquer vinculo de lideranca com o PG. */
    public function lideraOuSupervisiona(User $usuario, PequenoGrupo $grupo): bool
    {
        return $this->papelDoLider($usuario, $grupo) !== null
            || $this->supervisiona($usuario, $grupo)
            || $this->coordena($usuario, $grupo);
    }
}
