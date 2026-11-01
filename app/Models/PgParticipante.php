<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $pequeno_grupo_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property CarbonInterface $entrada
 * @property CarbonInterface|null $saida
 * @property string|null $observacoes
 */
#[Fillable(['pequeno_grupo_id', 'membro_id', 'visitante_id', 'entrada', 'saida', 'observacoes'])]
class PgParticipante extends Model
{
    use TemPessoa;

    /** Passou disso sem reuniao, a lista geral chama a atencao. */
    public const DIAS_SEM_REUNIAO = 29;

    protected $table = 'pg_participantes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['entrada' => 'date', 'saida' => 'date'];
    }

    /** @return BelongsTo<PequenoGrupo, $this> */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(PequenoGrupo::class, 'pequeno_grupo_id');
    }

    /** Quem nunca veio conta desde a entrada, para nao marcar quem chegou ontem. */
    public function sumiu(?string $ultimaReuniao, string $hoje): bool
    {
        $limite = CarbonImmutable::parse($hoje)->subDays(self::DIAS_SEM_REUNIAO)->toDateString();

        return ($ultimaReuniao ?? $this->entrada->toDateString()) < $limite;
    }

    /** Para a sugestao de contadores: crente e quem tem batismo na ficha. */
    public function batizado(): bool
    {
        return $this->membro?->batismo_data !== null;
    }

    public function menorDe12(string $data): bool
    {
        $nascimento = $this->pessoa()?->data_nascimento;

        return $nascimento !== null && (int) $nascimento->diffInYears($data) < 12;
    }
}
