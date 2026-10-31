<?php

namespace App\Models;

use App\Enums\PublicoDoEvento;
use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Enums\TipoMovimentoEvento;
use Carbon\CarbonInterface;
use Database\Factories\EventoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Evento da igreja — com inscrições, presença, financeiro, cardápio, compras,
 * cantina e equipes.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property CarbonInterface $data_inicio
 * @property CarbonInterface $data_fim
 * @property string|null $local
 * @property int|null $departamento_id
 * @property string|null $descricao
 * @property StatusEvento $status
 * @property string $valor_inscricao
 * @property int|null $vagas
 * @property bool $inscricao_publica
 * @property PublicoDoEvento $publico_inscricao
 * @property string|null $slug
 * @property int|null $inscritos_count contagem do withCount() da listagem
 * @property int|null $inscricoes_count contagem do withCount() dos relatorios
 * @property string|null $entradas soma do withSum() dos movimentos de entrada
 * @property string|null $saidas soma do withSum() dos movimentos de saida
 */
#[Fillable([
    'congregacao_id', 'nome', 'data_inicio', 'data_fim', 'local',
    'departamento_id', 'descricao', 'status', 'valor_inscricao', 'vagas',
    'inscricao_publica', 'publico_inscricao', 'slug',
])]
class Evento extends Model
{
    /** @use HasFactory<EventoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'eventos';

    protected static function booted(): void
    {
        // O sufixo evita que dois "Retiro de jovens" disputem o mesmo link.
        static::saving(function (self $evento): void {
            if ($evento->inscricao_publica && $evento->slug === null) {
                $evento->slug = Str::slug($evento->nome).'-'.Str::lower(Str::random(6));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_inicio' => 'date',
            'data_fim' => 'date',
            'status' => StatusEvento::class,
            'valor_inscricao' => 'decimal:2',
            'inscricao_publica' => 'boolean',
            'publico_inscricao' => PublicoDoEvento::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('evento');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** @return HasMany<EventoInscricao, $this> */
    public function inscricoes(): HasMany
    {
        return $this->hasMany(EventoInscricao::class);
    }

    /** @return HasMany<EventoPresenca, $this> */
    public function presencas(): HasMany
    {
        return $this->hasMany(EventoPresenca::class);
    }

    /** @return HasMany<EventoMovimento, $this> */
    public function movimentos(): HasMany
    {
        return $this->hasMany(EventoMovimento::class)->orderByDesc('data');
    }

    /** @return HasMany<EventoCardapio, $this> */
    public function cardapios(): HasMany
    {
        return $this->hasMany(EventoCardapio::class);
    }

    /** @return HasMany<EventoCompra, $this> */
    public function compras(): HasMany
    {
        return $this->hasMany(EventoCompra::class);
    }

    /** @return HasMany<EventoCantinaItem, $this> */
    public function cantinaItens(): HasMany
    {
        return $this->hasMany(EventoCantinaItem::class);
    }

    /** @return HasMany<EventoEquipe, $this> */
    public function equipes(): HasMany
    {
        return $this->hasMany(EventoEquipe::class);
    }

    /** @return HasMany<Programacao, $this> */
    public function programacoes(): HasMany
    {
        return $this->hasMany(Programacao::class);
    }

    // ------------------------------------------------------------ Regras

    /** Inscrições que ocupam vaga (tudo menos as canceladas). */
    public function inscritosAtivos(): int
    {
        return $this->inscricoes()
            ->where('status', '!=', StatusInscricao::Cancelada->value)
            ->count();
    }

    /** Ainda cabe alguém? Evento sem `vagas` não tem limite. */
    public function temVagaDisponivel(): bool
    {
        if ($this->vagas === null) {
            return true;
        }

        return $this->inscritosAtivos() < $this->vagas;
    }

    public function cobraInscricao(): bool
    {
        return (float) $this->valor_inscricao > 0;
    }

    /** O link público aceita inscrição agora? */
    public function inscricoesPublicasAbertas(): bool
    {
        return $this->inscricao_publica
            && $this->status->aceitaInscricoesPublicas()
            && now()->startOfDay()->lessThanOrEqualTo($this->data_fim);
    }

    /** Saldo do evento: entradas menos saídas. */
    public function saldo(): float
    {
        $entradas = (float) $this->movimentos()
            ->where('tipo', TipoMovimentoEvento::Entrada->value)
            ->sum('valor');

        $saidas = (float) $this->movimentos()
            ->where('tipo', TipoMovimentoEvento::Saida->value)
            ->sum('valor');

        return round($entradas - $saidas, 2);
    }

    /** Quantos dias o evento dura (inclusive). */
    public function dias(): int
    {
        return (int) $this->data_inicio->diffInDays($this->data_fim) + 1;
    }

    /**
     * As datas do evento, uma a uma — a lista de presença é feita por dia.
     *
     * @return array<int, string>
     */
    public function datasDoEvento(): array
    {
        $datas = [];
        $dia = $this->data_inicio->startOfDay();
        $fim = $this->data_fim->startOfDay();

        while ($dia->lessThanOrEqualTo($fim)) {
            $datas[] = $dia->format('Y-m-d');
            $dia = $dia->addDay();
        }

        return $datas;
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
