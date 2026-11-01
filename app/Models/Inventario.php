<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property CarbonInterface $inicio
 * @property CarbonInterface|null $fim
 * @property string $status
 * @property int|null $responsavel_id
 */
#[Fillable(['congregacao_id', 'nome', 'inicio', 'fim', 'status', 'responsavel_id'])]
class Inventario extends Model
{
    protected $table = 'inventarios';

    protected $attributes = ['status' => 'aberto'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio' => 'date', 'fim' => 'date'];
    }

    /** @return HasMany<InventarioItem, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(InventarioItem::class);
    }
}
