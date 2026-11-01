<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bem_id
 * @property string $tipo
 * @property int|null $origem_setor_id
 * @property int|null $destino_setor_id
 * @property int|null $origem_congregacao_id
 * @property int|null $destino_congregacao_id
 * @property int|null $destino_membro_id
 * @property string|null $destino_pessoa
 * @property CarbonInterface $data
 * @property CarbonInterface|null $previsao_devolucao
 * @property string|null $observacao
 * @property int|null $autor_id
 */
#[Fillable([
    'bem_id', 'tipo', 'origem_setor_id', 'destino_setor_id', 'origem_congregacao_id', 'destino_congregacao_id',
    'destino_membro_id', 'destino_pessoa', 'data', 'previsao_devolucao', 'observacao', 'autor_id',
])]
class BemMovimento extends Model
{
    public const TIPOS = ['transferencia' => 'Transferência', 'emprestimo' => 'Empréstimo', 'devolucao' => 'Devolução', 'manutencao' => 'Manutenção', 'retorno' => 'Retorno', 'baixa' => 'Baixa'];

    protected $table = 'bem_movimentos';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date', 'previsao_devolucao' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function membroDestino(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'destino_membro_id');
    }

    /** @return BelongsTo<Setor, $this> */
    public function setorDestino(): BelongsTo
    {
        return $this->belongsTo(Setor::class, 'destino_setor_id');
    }
}
