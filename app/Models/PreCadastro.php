<?php

namespace App\Models;

use App\Enums\CargoEclesiastico;
use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Concerns\CamposDaFicha;
use Carbon\CarbonInterface;
use Database\Factories\PreCadastroFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Uma proposta de ficha esperando aprovacao.
 *
 * @property int $id
 * @property int|null $membro_id
 * @property int $congregacao_id
 * @property OrigemPreCadastro $origem
 * @property string|null $origem_referencia
 * @property StatusPreCadastro $status
 * @property string|null $cpf_pendente
 * @property string|null $foto
 * @property CarbonInterface|null $consentimento_em
 * @property string|null $consentimento_ip
 * @property int|null $revisado_por
 * @property CarbonInterface|null $revisado_em
 * @property string|null $motivo_recusa
 * @property string $nome
 * @property string|null $cpf
 * @property CargoEclesiastico|null $cargo
 * @property CarbonInterface|null $data_nascimento
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'membro_id', 'congregacao_id', 'origem', 'origem_referencia', 'status',
    'foto', 'consentimento_em', 'consentimento_ip',
    'nome', 'cpf', 'cargo', 'sexo', 'estado_civil', 'data_nascimento', 'natural_de',
    'nome_pai', 'nome_mae', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
    'telefone_residencial', 'celular', 'email',
    'ocupacao_principal', 'empresa', 'telefone_empresa', 'endereco_empresa',
    'escolaridade', 'curso_formacao',
    'batismo_data', 'batismo_igreja', 'batismo_cidade', 'batismo_estado',
    'igreja_anterior_nome', 'igreja_anterior_cidade', 'igreja_anterior_estado',
    'preferencia_esporte', 'preferencia_comida', 'preferencia_leitura', 'talentos',
    'conjuge_nome', 'conjuge_escolaridade', 'conjuge_profissao', 'conjuge_religiao',
    'data_casamento', 'pertence_pg', 'pg_qual', 'motivo_escolha_ibpaz',
])]
class PreCadastro extends Model
{
    /** @use HasFactory<PreCadastroFactory> */
    use CamposDaFicha, HasFactory, LogsActivity;

    protected $table = 'pre_cadastros';

    /**
     * Mantem o `cpf_pendente` em dia sem depender de ninguem lembrar.
     *
     * A coluna e o que impede duas propostas abertas para a mesma pessoa. Se
     * a manutencao dela morasse no service, bastaria um caminho novo esquecer
     * de atualiza-la para o unique virar decoracao.
     */
    protected static function booted(): void
    {
        static::saving(function (self $proposta): void {
            // Sem isto, quem cria a proposta contando so com o default da
            // coluna (`default('pendente')` na migration) nunca seta o
            // atributo em memoria: a comparacao abaixo cairia no `else` e a
            // proposta ficaria pendente no banco com `cpf_pendente` NULL —
            // o mesmo furo que este hook existe para fechar.
            $proposta->status ??= StatusPreCadastro::Pendente;

            $proposta->cpf_pendente = $proposta->status === StatusPreCadastro::Pendente
                ? $proposta->cpf
                : null;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->castsDaFicha(),
            'origem' => OrigemPreCadastro::class,
            'status' => StatusPreCadastro::class,
            'cargo' => CargoEclesiastico::class,
            'batismo_data' => 'date',
            'consentimento_em' => 'datetime',
            'revisado_em' => 'datetime',
        ];
    }

    /**
     * So os campos de CONTROLE vao pro log — nunca o payload da ficha.
     *
     * `pre_cadastros` nao tem soft delete (decisao explicita: proposta
     * resolvida e historico, nao rascunho para restaurar), e as linhas do
     * activity_log **sobrevivem** ao delete da linha original. `logFillable()`
     * gravaria CPF, endereco, telefone e email dentro de
     * `activity_log.attribute_changes` — a pessoa perderia o dado da tabela e
     * ele reapareceria intacto no log, que hoje nao tem limpeza automatica
     * agendada em lugar nenhum do projeto. O objetivo aqui e so nao perder o
     * rastro da **decisao**
     * (quem aprovou/recusou, quando, por que) quando a proposta some — nao
     * duplicar o documento da pessoa numa segunda tabela.
     *
     * Nao trocar de volta para `logFillable()` "por consistencia" com
     * `Membro`/`CandidatoBatismo`: os dois tem `SoftDeletes`, entao a
     * historia de apagamento deles ja e parcial e o log nao contradiz
     * nenhuma garantia. Aqui contradiz.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'membro_id', 'origem', 'revisado_por', 'revisado_em', 'motivo_recusa'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('pre-cadastro');
    }

    /**
     * Campos que viajam da proposta para a ficha de membro na aprovacao.
     *
     * Sai `conjuge_membro_id` (a proposta so tem o nome escrito a mao) e
     * entram os campos que a ficha de membro tem alem dos comuns.
     *
     * @return list<string>
     */
    public static function camposDaProposta(): array
    {
        return [
            ...array_values(array_diff(self::camposComuns(), ['conjuge_membro_id'])),
            'cargo',
            'batismo_data', 'batismo_igreja', 'batismo_cidade', 'batismo_estado',
            'igreja_anterior_nome', 'igreja_anterior_cidade', 'igreja_anterior_estado',
            'preferencia_esporte', 'preferencia_comida', 'preferencia_leitura',
        ];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<User, $this> */
    public function revisadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por');
    }

    /** @return HasMany<PreCadastroFilho, $this> */
    public function filhos(): HasMany
    {
        return $this->hasMany(PreCadastroFilho::class)->orderBy('data_nascimento');
    }

    /** @param Builder<self> $query */
    public function scopePendentes(Builder $query): void
    {
        $query->where('status', StatusPreCadastro::Pendente);
    }

    /** Proposta de atualizacao de ficha existente, e nao de ficha nova. */
    public function ehAtualizacao(): bool
    {
        return $this->membro_id !== null;
    }
}
