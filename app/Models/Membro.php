<?php

namespace App\Models;

use App\Enums\CargoEclesiastico;
use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\FormaEntrada;
use App\Enums\Sexo;
use App\Enums\StatusMembro;
use Carbon\CarbonInterface;
use Database\Factories\MembroFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Membro da IBPaz — a ficha completa do "MODELO FICHA DE MEMBRO".
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string|null $foto
 * @property StatusMembro $status
 * @property FormaEntrada $forma_entrada
 * @property CargoEclesiastico|null $cargo
 * @property CarbonInterface|null $data_recebimento
 * @property string $nome
 * @property string|null $cpf
 * @property Sexo|null $sexo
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
 * @property CarbonInterface|null $batismo_data
 * @property string|null $batismo_igreja
 * @property string|null $batismo_cidade
 * @property string|null $batismo_estado
 * @property string|null $igreja_anterior_nome
 * @property string|null $igreja_anterior_cidade
 * @property string|null $igreja_anterior_estado
 * @property string|null $preferencia_esporte
 * @property string|null $preferencia_comida
 * @property string|null $preferencia_leitura
 * @property string|null $talentos
 * @property string|null $conjuge_nome
 * @property int|null $conjuge_membro_id
 * @property Escolaridade|null $conjuge_escolaridade
 * @property string|null $conjuge_profissao
 * @property string|null $conjuge_religiao
 * @property CarbonInterface|null $data_casamento
 * @property bool $pertence_pg
 * @property CarbonInterface|null $email_optout_em
 * @property CarbonInterface|null $whatsapp_optout_em
 * @property bool $lembrete_contribuicao
 * @property string|null $pg_qual
 * @property string|null $motivo_escolha_ibpaz
 * @property string|null $observacoes
 * @property CarbonInterface|null $consentimento_facial_em
 * @property int|null $consentimento_facial_por
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable([
    'congregacao_id', 'foto', 'status', 'forma_entrada', 'cargo', 'data_recebimento',
    'nome', 'cpf', 'sexo', 'estado_civil', 'data_nascimento', 'natural_de',
    'nome_pai', 'nome_mae', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
    'telefone_residencial', 'celular', 'email',
    'ocupacao_principal', 'empresa', 'telefone_empresa', 'endereco_empresa',
    'escolaridade', 'curso_formacao',
    'batismo_data', 'batismo_igreja', 'batismo_cidade', 'batismo_estado',
    'igreja_anterior_nome', 'igreja_anterior_cidade', 'igreja_anterior_estado',
    'preferencia_esporte', 'preferencia_comida', 'preferencia_leitura', 'talentos',
    'conjuge_nome', 'conjuge_membro_id', 'conjuge_escolaridade', 'conjuge_profissao', 'conjuge_religiao', 'data_casamento',
    'pertence_pg', 'pg_qual', 'motivo_escolha_ibpaz', 'observacoes',
])]
class Membro extends Model
{
    /** @use HasFactory<MembroFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'membros';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusMembro::class,
            'forma_entrada' => FormaEntrada::class,
            'cargo' => CargoEclesiastico::class,
            'sexo' => Sexo::class,
            'estado_civil' => EstadoCivil::class,
            'escolaridade' => Escolaridade::class,
            'conjuge_escolaridade' => Escolaridade::class,
            'data_recebimento' => 'date',
            'data_nascimento' => 'date',
            'batismo_data' => 'date',
            'data_casamento' => 'date',
            'pertence_pg' => 'boolean',
            'consentimento_facial_em' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('membro');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return HasMany<MembroFilho, $this> */
    public function filhos(): HasMany
    {
        return $this->hasMany(MembroFilho::class)->orderBy('data_nascimento');
    }

    /** @return HasMany<MembroHistoricoStatus, $this> */
    public function historicoStatus(): HasMany
    {
        return $this->hasMany(MembroHistoricoStatus::class)->latest('data');
    }

    /**
     * Participações em departamentos — atuais e passadas.
     *
     * @return HasMany<DepartamentoParticipante, $this>
     */
    public function participacoesEmDepartamentos(): HasMany
    {
        return $this->hasMany(DepartamentoParticipante::class)
            ->orderByRaw('data_saida IS NOT NULL')
            ->orderByDesc('data_entrada');
    }

    /**
     * Cônjuge, quando ele também é membro da igreja.
     *
     * O nome escrito à mão (`conjuge_nome`) continua servindo para o cônjuge
     * que não é da IBPaz — casamento com quem frequenta outra igreja, ou
     * nenhuma, é o caso mais comum de todos.
     *
     * @return BelongsTo<self, $this>
     */
    public function conjuge(): BelongsTo
    {
        return $this->belongsTo(self::class, 'conjuge_membro_id');
    }

    /** @return HasMany<PgParticipante, $this> */
    public function participacoesEmPg(): HasMany
    {
        return $this->hasMany(PgParticipante::class);
    }

    /**
     * Candidaturas ao batismo desta pessoa.
     *
     * @return HasMany<CandidatoBatismo, $this>
     */
    public function candidaturasAoBatismo(): HasMany
    {
        return $this->hasMany(CandidatoBatismo::class)->latest('created_at');
    }

    /** @return HasMany<TransferenciaSaida, $this> */
    public function transferenciasDeSaida(): HasMany
    {
        return $this->hasMany(TransferenciaSaida::class)->latest('data');
    }

    /**
     * Membros no formato que os selects do frontend consomem.
     *
     * Existia uma cópia disto em cada controller que precisava escolher um
     * membro (cozinha, departamentos, eventos, ficha). O que muda de um para o
     * outro é o recorte — e o recorte é justamente o que vem na consulta.
     *
     * A congregação vai junto porque algumas telas escolhem o membro **depois**
     * de escolher a congregação, e precisam filtrar a lista sem uma segunda
     * ida ao servidor. Quem não usa o campo simplesmente o ignora.
     *
     * @param  Builder<self>  $consulta
     * @return array<int, array{value: string, label: string, congregacao_id: int}>
     */
    public static function opcoesDeSelect(Builder $consulta): array
    {
        return $consulta
            ->orderBy('nome')
            ->get(['id', 'nome', 'congregacao_id'])
            ->map(fn (self $membro): array => [
                'value' => (string) $membro->id,
                'label' => $membro->nome,
                'congregacao_id' => $membro->congregacao_id,
            ])
            ->all();
    }

    /** @return HasOne<MembroRosto, $this> */
    public function rosto(): HasOne
    {
        return $this->hasOne(MembroRosto::class);
    }

    /** @return HasOne<User, $this> */
    public function usuario(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** @return HasMany<AlbumFotoMembro, $this> */
    public function vinculosEmFotos(): HasMany
    {
        return $this->hasMany(AlbumFotoMembro::class);
    }

    /** Nome do cônjuge: o do cadastro vinculado ou o texto escrito à mão. */
    public function nomeDoConjuge(): ?string
    {
        $conjuge = $this->conjuge;

        return $conjuge instanceof self ? $conjuge->nome : $this->conjuge_nome;
    }

    /** Idade em anos completos, ou null se a data de nascimento nao foi informada. */
    public function idade(): ?int
    {
        return $this->data_nascimento?->age;
    }

    /**
     * Sem data de nascimento não dá para saber se é adulto, e no reconhecimento
     * facial a dúvida conta como menor (LGPD, art. 14).
     */
    public function ehAdulto(): bool
    {
        return ($this->idade() ?? 0) >= 18;
    }

    /**
     * Membros que ainda contam como membresia da igreja.
     *
     * @param  Builder<self>  $query
     */
    public function scopePresentes(Builder $query): void
    {
        $query->whereIn('status', array_column(StatusMembro::presentes(), 'value'));
    }

    /**
     * Aniversariantes de um mes (1-12).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAniversariantesDoMes(Builder $query, int $mes): void
    {
        $query->whereNotNull('data_nascimento')->whereMonth('data_nascimento', $mes);
    }

    /**
     * Recorte por congregacao respeitando o vinculo do usuario.
     *
     * Quem esta preso a uma congregacao nunca ve as demais, mesmo que passe
     * outro `congregacao_id` na querystring — o filtro do usuario vence.
     *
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
