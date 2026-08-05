<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $candidato_batismo_id
 * @property string $nome
 * @property CarbonInterface|null $data_nascimento
 */
#[Fillable(['candidato_batismo_id', 'nome', 'data_nascimento'])]
class CandidatoBatismoFilho extends Model
{
    protected $table = 'candidato_batismo_filhos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data_nascimento' => 'date'];
    }

    /** @return BelongsTo<CandidatoBatismo, $this> */
    public function candidato(): BelongsTo
    {
        return $this->belongsTo(CandidatoBatismo::class, 'candidato_batismo_id');
    }
}
