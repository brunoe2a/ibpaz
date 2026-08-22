<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Filho declarado numa proposta de ficha.
 *
 * @property int $id
 * @property int $pre_cadastro_id
 * @property string $nome
 * @property CarbonInterface|null $data_nascimento
 */
#[Fillable(['pre_cadastro_id', 'nome', 'data_nascimento'])]
class PreCadastroFilho extends Model
{
    protected $table = 'pre_cadastro_filhos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data_nascimento' => 'date'];
    }

    /** @return BelongsTo<PreCadastro, $this> */
    public function preCadastro(): BelongsTo
    {
        return $this->belongsTo(PreCadastro::class);
    }
}
