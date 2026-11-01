<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $classe_id
 * @property int $periodo_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property int|null $crianca_id
 * @property CarbonInterface $data
 * @property string $status
 * @property string|null $chave_ativa
 */
#[Fillable(['classe_id', 'periodo_id', 'membro_id', 'visitante_id', 'crianca_id', 'data', 'status', 'chave_ativa'])]
class EbdMatricula extends Model
{
    use TemPessoa;

    public const ROTULOS_STATUS = ['ativa' => 'Ativa', 'transferida' => 'Transferida', 'concluida' => 'Concluída', 'desistente' => 'Desistente'];

    protected $table = 'ebd_matriculas';

    protected $attributes = ['status' => 'ativa'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'date'];
    }

    /** @return BelongsTo<Crianca, $this> */
    public function crianca(): BelongsTo
    {
        return $this->belongsTo(Crianca::class)->withTrashed();
    }

    /** A EBD e o unico lugar em que a pessoa tambem pode ser crianca. */
    public function pessoa(): Membro|Visitante|Crianca|null
    {
        return $this->membro ?? $this->visitante ?? $this->crianca;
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

    /** @return HasMany<EbdPresenca, $this> */
    public function presencas(): HasMany
    {
        return $this->hasMany(EbdPresenca::class, 'matricula_id');
    }

    public function chave(): string
    {
        $tipo = $this->membro_id !== null ? 'm'.$this->membro_id : ($this->visitante_id !== null ? 'v'.$this->visitante_id : 'c'.$this->crianca_id);

        return "{$this->periodo_id}:{$tipo}";
    }

    /** Sem chamada ainda e null. Justificada nao entra na conta. */
    public function percentual(): ?float
    {
        $presencas = $this->presencas->where('status', '!=', 'justificada');

        return $presencas->isEmpty()
            ? null
            : round($presencas->where('status', 'presente')->count() / $presencas->count() * 100, 1);
    }
}
