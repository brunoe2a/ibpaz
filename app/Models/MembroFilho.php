<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $membro_id
 * @property int|null $filho_membro_id
 * @property string $nome
 * @property CarbonInterface|null $data_nascimento
 */
#[Fillable(['membro_id', 'filho_membro_id', 'nome', 'data_nascimento'])]
class MembroFilho extends Model
{
    protected $table = 'membro_filhos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data_nascimento' => 'date'];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }
}
