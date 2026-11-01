<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $congregacao_id
 * @property int $pastor_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property string|null $nome_livre
 * @property CarbonInterface $inicio_em UTC; a tela mostra em Cuiaba
 * @property CarbonInterface $fim_em
 * @property string $tipo
 * @property string $status
 * @property string|null $categoria
 * @property int|null $solicitado_por
 * @property int|null $programacao_id
 * @property string|null $chave_horario
 */
#[Fillable([
    'congregacao_id', 'pastor_id', 'membro_id', 'visitante_id', 'nome_livre', 'inicio_em', 'fim_em',
    'tipo', 'status', 'categoria', 'solicitado_por', 'programacao_id', 'chave_horario',
])]
class GabineteAgendamento extends Model
{
    use LogsActivity, TemPessoa;

    public const TIPOS = ['gabinete' => 'Gabinete', 'online' => 'Online', 'visita_domiciliar' => 'Visita domiciliar', 'visita_hospitalar' => 'Visita hospitalar'];

    public const STATUS = ['solicitado' => 'Solicitado', 'confirmado' => 'Confirmado', 'realizado' => 'Realizado', 'cancelado' => 'Cancelado', 'faltou' => 'Faltou'];

    public const CATEGORIAS = ['aconselhamento' => 'Aconselhamento', 'oracao' => 'Oração', 'familia' => 'Família', 'batismo' => 'Batismo', 'outro' => 'Outro'];

    protected $table = 'gabinete_agendamentos';

    protected $attributes = ['tipo' => 'gabinete', 'status' => 'solicitado'];

    /** @var list<string> */
    protected $hidden = ['categoria'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio_em' => 'datetime', 'fim_em' => 'datetime', 'categoria' => 'encrypted'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('gabinete');
    }

    /** @return BelongsTo<User, $this> */
    public function pastor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pastor_id');
    }

    /** @return BelongsTo<Programacao, $this> */
    public function programacao(): BelongsTo
    {
        return $this->belongsTo(Programacao::class);
    }

    /** @param Builder<self> $query */
    public function scopeVivos(Builder $query): void
    {
        $query->whereIn('status', ['solicitado', 'confirmado']);
    }

    public function nomeDaPessoa(): string
    {
        return $this->pessoaNome() ?? (string) $this->nome_livre;
    }
}
