<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sessao_id
 * @property int $crianca_id
 * @property int $sala_id
 * @property int|null $responsavel_entrada_id
 * @property CarbonInterface $checkin_em
 * @property int|null $checkin_por
 * @property string $codigo_retirada hash, nunca o codigo
 * @property int $tentativas_codigo
 * @property bool $sem_consentimento
 * @property CarbonInterface|null $checkout_em
 * @property int|null $checkout_por
 * @property int|null $retirado_por_id
 * @property string|null $retirada_excepcional_motivo
 * @property int|null $retirada_excepcional_por
 */
#[Fillable([
    'sessao_id', 'crianca_id', 'sala_id', 'responsavel_entrada_id', 'checkin_em', 'checkin_por',
    'codigo_retirada', 'tentativas_codigo', 'sem_consentimento', 'checkout_em', 'checkout_por',
    'retirado_por_id', 'retirada_excepcional_motivo', 'retirada_excepcional_por',
])]
class InfantilCheckin extends Model
{
    protected $table = 'infantil_checkins';

    /** @var list<string> */
    protected $hidden = ['codigo_retirada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['checkin_em' => 'datetime', 'checkout_em' => 'datetime', 'sem_consentimento' => 'boolean'];
    }

    /** @return BelongsTo<Crianca, $this> */
    public function crianca(): BelongsTo
    {
        return $this->belongsTo(Crianca::class)->withTrashed();
    }

    /** @return BelongsTo<InfantilSala, $this> */
    public function sala(): BelongsTo
    {
        return $this->belongsTo(InfantilSala::class, 'sala_id');
    }

    /** @return BelongsTo<InfantilSessao, $this> */
    public function sessao(): BelongsTo
    {
        return $this->belongsTo(InfantilSessao::class, 'sessao_id');
    }
}
