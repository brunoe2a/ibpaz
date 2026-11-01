<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pessoa do cadastro ou nome e telefone livres.
 *
 * @property int $id
 * @property int $crianca_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property string|null $nome
 * @property string|null $telefone
 * @property string|null $parentesco
 * @property bool $principal
 * @property bool $pode_retirar
 */
#[Fillable(['crianca_id', 'membro_id', 'visitante_id', 'nome', 'telefone', 'parentesco', 'principal', 'pode_retirar'])]
class CriancaResponsavel extends Model
{
    use TemPessoa;

    protected $table = 'crianca_responsaveis';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['principal' => 'boolean', 'pode_retirar' => 'boolean'];
    }

    /** @return BelongsTo<Crianca, $this> */
    public function crianca(): BelongsTo
    {
        return $this->belongsTo(Crianca::class);
    }

    public function nomeExibido(): string
    {
        return $this->pessoaNome() ?? (string) $this->nome;
    }

    public function telefoneExibido(): ?string
    {
        return $this->telefone ?? $this->membro->celular ?? $this->visitante->celular ?? null;
    }
}
