<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Descritor facial de um membro: 128 números calculados da foto da ficha.
 *
 * É dado biométrico (LGPD, art. 5º, II). Só existe para quem tem consentimento
 * registrado, fica cifrado no banco e nunca vai para o log nem para a tela.
 *
 * @property int $id
 * @property int $membro_id
 * @property list<float> $descritor
 */
#[Fillable(['membro_id', 'descritor'])]
#[Hidden(['descritor'])]
class MembroRosto extends Model
{
    protected $table = 'membro_rostos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'descritor' => 'encrypted:array',
        ];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }
}
