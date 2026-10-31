<?php

namespace App\Models;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Enums\StatusCandidato;
use App\Models\Concerns\CamposDaFicha;
use Carbon\CarbonInterface;
use Database\Factories\CandidatoBatismoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Candidato ao batismo — a "FICHA DE BATISMO" digitalizada.
 *
 * Repete os blocos da ficha de membro porque o papel e assim. Ao ser batizado
 * com "deseja ser membro = sim", os campos comuns viajam para `membros` sem
 * redigitacao (ver App\Services\RegistrarBatismo).
 *
 * @property int $id
 * @property int $congregacao_id
 * @property int|null $turma_batismo_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property StatusCandidato $status
 * @property string $nome
 * @property string|null $cpf
 * @property Sexo $sexo
 * @property EstadoCivil|null $estado_civil
 * @property CarbonInterface|null $data_nascimento
 * @property string|null $natural_de
 * @property string|null $nome_pai
 * @property string|null $nome_mae
 * @property string|null $endereco
 * @property string|null $bairro
 * @property string|null $cidade
 * @property string|null $estado
 * @property string|null $cep
 * @property string|null $telefone_residencial
 * @property string|null $celular
 * @property string|null $email
 * @property string|null $ocupacao_principal
 * @property string|null $empresa
 * @property string|null $telefone_empresa
 * @property string|null $endereco_empresa
 * @property Escolaridade|null $escolaridade
 * @property string|null $curso_formacao
 * @property string|null $talentos
 * @property string|null $conjuge_nome
 * @property int|null $conjuge_membro_id
 * @property Escolaridade|null $conjuge_escolaridade
 * @property string|null $conjuge_profissao
 * @property string|null $conjuge_religiao
 * @property CarbonInterface|null $data_casamento
 * @property bool $pertence_pg
 * @property string|null $pg_qual
 * @property string|null $motivo_escolha_ibpaz
 * @property bool $deseja_ser_membro
 * @property string|null $batismo_local
 * @property CarbonInterface|null $batismo_data
 */
#[Fillable([
    'congregacao_id', 'turma_batismo_id', 'status',
    'nome', 'cpf', 'sexo', 'estado_civil', 'data_nascimento', 'natural_de',
    'nome_pai', 'nome_mae', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
    'telefone_residencial', 'celular', 'email',
    'ocupacao_principal', 'empresa', 'telefone_empresa', 'endereco_empresa',
    'escolaridade', 'curso_formacao', 'talentos',
    'membro_id', 'visitante_id',
    'conjuge_nome', 'conjuge_membro_id', 'conjuge_escolaridade', 'conjuge_profissao', 'conjuge_religiao', 'data_casamento',
    'pertence_pg', 'pg_qual', 'motivo_escolha_ibpaz', 'deseja_ser_membro',
    'batismo_local', 'batismo_data',
])]
class CandidatoBatismo extends Model
{
    use CamposDaFicha;

    /** @use HasFactory<CandidatoBatismoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'candidatos_batismo';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->castsDaFicha(),
            'status' => StatusCandidato::class,
            'deseja_ser_membro' => 'boolean',
            'batismo_data' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('candidato-batismo');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<TurmaBatismo, $this> */
    public function turma(): BelongsTo
    {
        return $this->belongsTo(TurmaBatismo::class, 'turma_batismo_id');
    }

    /** @return BelongsTo<Visitante, $this> */
    public function visitante(): BelongsTo
    {
        return $this->belongsTo(Visitante::class);
    }

    /**
     * Membro criado a partir deste candidato (depois do batismo).
     *
     * @return BelongsTo<Membro, $this>
     */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return HasMany<CandidatoBatismoFilho, $this> */
    public function filhos(): HasMany
    {
        return $this->hasMany(CandidatoBatismoFilho::class, 'candidato_batismo_id');
    }

    /** @return HasMany<PresencaAulaBatismo, $this> */
    public function presencas(): HasMany
    {
        return $this->hasMany(PresencaAulaBatismo::class, 'candidato_batismo_id');
    }

    /**
     * Percentual de presenca nas aulas da turma.
     *
     * Sem aula cadastrada devolve `null` (e nao 0%): "ainda nao houve aula" e
     * uma informacao diferente de "faltou a todas".
     */
    public function percentualPresenca(): ?float
    {
        $totalAulas = $this->turma?->aulas()->count() ?? 0;

        if ($totalAulas === 0) {
            return null;
        }

        $presentes = $this->presencas()->where('presente', true)->count();

        return round($presentes / $totalAulas * 100, 1);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisiveisPara(Builder $query, User $usuario, ?int $congregacaoId = null): void
    {
        if (! $usuario->veTodasCongregacoes()) {
            $query->where('congregacao_id', $usuario->congregacao_id);

            return;
        }

        if ($congregacaoId !== null) {
            $query->where('congregacao_id', $congregacaoId);
        }
    }
}
