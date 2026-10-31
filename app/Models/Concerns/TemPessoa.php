<?php

namespace App\Models\Concerns;

use App\Models\Membro;
use App\Models\Visitante;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Para tabela que registra alguem que pode ser membro ou visitante.
 *
 * Sao duas chaves estrangeiras, com exatamente uma preenchida, e nao uma relacao
 * polimorfica: assim o banco guarda a integridade. A tabela tambem entra em
 * `App\Support\VinculosDePessoa`, que cuida da conversao e da anonimizacao.
 */
trait TemPessoa
{
    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<Visitante, $this> */
    public function visitante(): BelongsTo
    {
        return $this->belongsTo(Visitante::class);
    }

    public function pessoa(): Membro|Visitante|null
    {
        return $this->membro ?? $this->visitante;
    }

    public function pessoaNome(): ?string
    {
        return $this->pessoa()?->nome;
    }
}
