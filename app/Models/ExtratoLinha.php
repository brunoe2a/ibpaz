<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma linha do banco. O arquivo nao fica guardado, so o que foi lido dele.
 *
 * @property int $id
 * @property int $extrato_id
 * @property int $conta_id
 * @property CarbonInterface $data
 * @property string $descricao
 * @property string $valor assinado: negativo e debito
 * @property string $documento
 * @property string $status
 * @property int|null $lancamento_id
 * @property string|null $motivo_ignorado
 */
#[Fillable(['extrato_id', 'conta_id', 'data', 'descricao', 'valor', 'documento', 'status', 'lancamento_id', 'conciliado_em', 'motivo_ignorado'])]
class ExtratoLinha extends Model
{
    public const PENDENTE = 'pendente';

    public const CONCILIADO = 'conciliado';

    public const IGNORADO = 'ignorado';

    protected $table = 'extrato_linhas';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date', 'valor' => 'decimal:2', 'conciliado_em' => 'datetime'];
    }

    /** @return BelongsTo<Lancamento, $this> */
    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(Lancamento::class);
    }

    /** @return BelongsTo<ContaFinanceira, $this> */
    public function conta(): BelongsTo
    {
        return $this->belongsTo(ContaFinanceira::class, 'conta_id');
    }
}
