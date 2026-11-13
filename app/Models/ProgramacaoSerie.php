<?php

namespace App\Models;

use App\Enums\TipoProgramacao;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Regra de recorrencia. As ocorrencias viram linhas em `programacoes`: calculadas na
 * leitura, quebrariam as consultas por data do calendario, do PDF e do portal.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $titulo
 * @property TipoProgramacao $tipo
 * @property string $frequencia
 * @property int $dia_semana 0 = domingo
 * @property int|null $semana_do_mes
 * @property string|null $hora_inicio
 * @property string|null $hora_fim
 * @property string|null $local
 * @property int|null $departamento_id
 * @property int|null $setor_id
 * @property string $visibilidade publica, lideranca ou interna; cada ocorrencia gerada nasce com ela
 * @property CarbonInterface $inicio
 * @property CarbonInterface|null $fim
 * @property bool $ativa
 */
#[Fillable([
    'congregacao_id', 'titulo', 'tipo', 'frequencia', 'dia_semana', 'semana_do_mes',
    'hora_inicio', 'hora_fim', 'local', 'departamento_id', 'setor_id', 'visibilidade', 'inicio', 'fim', 'ativa',
])]
class ProgramacaoSerie extends Model
{
    use LogsActivity;

    protected $table = 'programacao_series';

    /**
     * Sem isto o model recem-criado le `ativa` nula, e o gerador nao cria data nenhuma.
     * A visibilidade repete o padrao da coluna pelo mesmo motivo.
     */
    protected $attributes = ['ativa' => true, 'visibilidade' => 'publica'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoProgramacao::class,
            'dia_semana' => 'integer',
            'semana_do_mes' => 'integer',
            'inicio' => 'date',
            'fim' => 'date',
            'ativa' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges()->useLogName('programacao-serie');
    }

    /** @return HasMany<Programacao, $this> */
    public function ocorrencias(): HasMany
    {
        return $this->hasMany(Programacao::class, 'serie_id');
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }
}
