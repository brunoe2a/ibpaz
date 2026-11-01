<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $classe_id
 * @property int $periodo_id
 * @property int $membro_id
 * @property string $papel
 */
#[Fillable(['classe_id', 'periodo_id', 'membro_id', 'papel'])]
class EbdClasseProfessor extends Model
{
    protected $table = 'ebd_classe_professores';

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<EbdClasse, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(EbdClasse::class, 'classe_id');
    }

    /** @return BelongsTo<EbdPeriodo, $this> */
    public function periodo(): BelongsTo
    {
        return $this->belongsTo(EbdPeriodo::class, 'periodo_id');
    }
}
