<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Liderança de um departamento — um membro cadastrado ou um nome livre.
 *
 * @property int $id
 * @property int $departamento_id
 * @property int|null $membro_id
 * @property string|null $lider_nome_livre
 * @property string|null $cargo
 */
#[Fillable(['departamento_id', 'membro_id', 'lider_nome_livre', 'cargo'])]
class DepartamentoLider extends Model
{
    protected $table = 'departamento_lideres';

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** Nome a exibir: o do membro cadastrado ou o nome livre do seeder. */
    public function nome(): string
    {
        $membro = $this->membro;

        return $membro instanceof Membro
            ? $membro->nome
            : (string) $this->lider_nome_livre;
    }
}
