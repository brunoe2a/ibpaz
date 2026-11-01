<?php

namespace App\Models;

use App\Enums\CategoriaVisitante;
use App\Enums\OrigemVisitante;
use App\Enums\Sexo;
use App\Enums\SituacaoVisitante;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Quem frequenta a igreja sem ser membro: visitante ou congregado.
 *
 * Congregado mora aqui, e nao em `membros`, porque aquela tabela alimenta contagens,
 * relatorios e selecoes que nao esperam alguem fora da membresia.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property CategoriaVisitante $categoria
 * @property SituacaoVisitante $situacao
 * @property string $nome
 * @property Sexo|null $sexo
 * @property CarbonInterface|null $data_nascimento
 * @property string|null $celular
 * @property string|null $email
 * @property string|null $bairro
 * @property string|null $cidade
 * @property string|null $como_conheceu
 * @property int|null $convidado_por_membro_id
 * @property string|null $igreja_de_origem
 * @property CarbonInterface|null $primeira_visita_em
 * @property CarbonInterface|null $ultima_visita_em
 * @property CarbonInterface|null $ultimo_contato_em
 * @property CarbonInterface|null $congregado_em
 * @property int|null $responsavel_user_id
 * @property int|null $membro_id
 * @property OrigemVisitante $origem
 * @property bool $aceita_contato
 * @property CarbonInterface|null $consentimento_em
 * @property string|null $consentimento_ip
 * @property string|null $observacoes
 * @property CarbonInterface|null $anonimizado_em
 * @property CarbonInterface|null $email_optout_em
 * @property CarbonInterface|null $whatsapp_optout_em
 */
#[Fillable([
    'congregacao_id', 'categoria', 'situacao', 'nome', 'sexo', 'data_nascimento', 'celular',
    'email', 'bairro', 'cidade', 'como_conheceu', 'convidado_por_membro_id', 'igreja_de_origem',
    'primeira_visita_em', 'ultima_visita_em', 'ultimo_contato_em', 'congregado_em',
    'responsavel_user_id', 'membro_id', 'origem', 'aceita_contato', 'consentimento_em',
    'consentimento_ip', 'observacoes',
])]
class Visitante extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'visitantes';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'categoria' => CategoriaVisitante::class,
            'situacao' => SituacaoVisitante::class,
            'origem' => OrigemVisitante::class,
            'sexo' => Sexo::class,
            'data_nascimento' => 'date',
            'primeira_visita_em' => 'date',
            'ultima_visita_em' => 'date',
            'ultimo_contato_em' => 'date',
            'congregado_em' => 'date',
            'aceita_contato' => 'boolean',
            'consentimento_em' => 'datetime',
            'anonimizado_em' => 'datetime',
            'email_optout_em' => 'datetime',
            'whatsapp_optout_em' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['categoria', 'situacao', 'congregacao_id', 'responsavel_user_id', 'membro_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('visitante');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<Membro, $this> */
    public function convidadoPor(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'convidado_por_membro_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_user_id');
    }

    /** @return HasMany<VisitanteVisita, $this> */
    public function visitas(): HasMany
    {
        return $this->hasMany(VisitanteVisita::class);
    }

    /** @return HasMany<VisitanteAcompanhamento, $this> */
    public function acompanhamentos(): HasMany
    {
        return $this->hasMany(VisitanteAcompanhamento::class);
    }

    /** @param Builder<self> $query */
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

    /**
     * Quem aceitou contato e esta ha mais de N dias sem nenhum, contando da primeira
     * visita para quem nunca foi procurado.
     *
     * @param  Builder<self>  $query
     */
    public function scopePrecisandoDeContato(Builder $query): void
    {
        $limite = now('America/Cuiaba')
            ->subDays((int) config('ibpaz.visitantes.dias_sem_contato'))
            ->toDateString();

        $query->where('aceita_contato', true)
            ->whereIn('situacao', [SituacaoVisitante::Novo, SituacaoVisitante::EmAcompanhamento])
            ->whereRaw('COALESCE(ultimo_contato_em, primeira_visita_em) <= ?', [$limite]);
    }

    public function podeVirarMembro(): bool
    {
        return $this->situacao !== SituacaoVisitante::Membro && $this->anonimizado_em === null;
    }
}
