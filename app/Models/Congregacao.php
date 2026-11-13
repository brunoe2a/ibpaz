<?php

namespace App\Models;

use App\Enums\TipoCongregacao;
use Carbon\CarbonInterface;
use Database\Factories\CongregacaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Congregacao da IBPaz — a sede ou uma filial.
 *
 * Toda entidade de negocio do sistema pertence a uma congregacao. A sede e a
 * congregacao padrao dos formularios e so pode existir uma.
 *
 * @property int $id
 * @property string $nome
 * @property TipoCongregacao $tipo
 * @property string|null $endereco
 * @property string|null $bairro
 * @property string|null $cidade
 * @property string|null $estado
 * @property string|null $cep
 * @property string|null $telefone
 * @property string|null $email
 * @property string|null $pastor_responsavel
 * @property CarbonInterface|null $data_fundacao
 * @property bool $ativa
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable([
    'nome', 'tipo', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
    'telefone', 'email', 'pastor_responsavel', 'data_fundacao', 'ativa',
])]
class Congregacao extends Model
{
    /** @use HasFactory<CongregacaoFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * Models com `congregacao_id`. Registro em qualquer um deles impede a exclusao.
     *
     * @var list<class-string<Model>>
     */
    public const VINCULOS = [
        Album::class,
        Bem::class,
        Campanha::class,
        CandidatoBatismo::class,
        ChamadoManutencao::class,
        Departamento::class,
        EscalaRefeicao::class,
        EbdClasse::class,
        EbdPeriodo::class,
        Evento::class,
        GabineteAgendamento::class,
        Inventario::class,
        Membro::class,
        PreCadastro::class,
        ContaFinanceira::class,
        Crianca::class,
        InfantilSala::class,
        InfantilSessao::class,
        ContaPagar::class,
        ContagemCulto::class,
        Contribuicao::class,
        ContribuicaoPagamento::class,
        Fechamento::class,
        Lancamento::class,
        Orcamento::class,
        PequenoGrupo::class,
        PgRede::class,
        PgTema::class,
        Programacao::class,
        ProgramacaoSerie::class,
        Recado::class,
        Setor::class,
        SiteBanner::class,
        SiteConfiguracao::class,
        SiteLider::class,
        Tarefa::class,
        TurmaBatismo::class,
        User::class,
        Visitante::class,
        WhatsAppConexao::class,
    ];

    protected $table = 'congregacoes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoCongregacao::class,
            'data_fundacao' => 'date',
            'ativa' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('congregacao');
    }

    /** @return HasMany<User, $this> */
    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasOne<SiteConfiguracao, $this> */
    public function siteConfiguracao(): HasOne
    {
        return $this->hasOne(SiteConfiguracao::class);
    }

    /** Endereco numa linha so, para o site e para a agenda. */
    public function enderecoCompleto(): ?string
    {
        $cidade = trim(implode(' - ', array_filter([$this->cidade, $this->estado])));
        $partes = array_filter([$this->endereco, $this->bairro, $cidade]);

        if ($this->cep !== null && $this->cep !== '') {
            $digitos = preg_replace('/\D/', '', $this->cep) ?? '';
            $partes[] = 'CEP '.(strlen($digitos) === 8 ? substr($digitos, 0, 5).'-'.substr($digitos, 5) : $this->cep);
        }

        return $partes === [] ? null : implode(', ', $partes);
    }

    public function ehSede(): bool
    {
        return $this->tipo === TipoCongregacao::Sede;
    }

    /** @return HasMany<Membro, $this> */
    public function membros(): HasMany
    {
        return $this->hasMany(Membro::class);
    }

    /** @return HasMany<Departamento, $this> */
    public function departamentos(): HasMany
    {
        return $this->hasMany(Departamento::class);
    }

    /**
     * Esta congregacao tem algum vinculo que impeca a exclusao?
     *
     * Olha `VINCULOS`, nao as relacoes: a checagem fica num lugar so, e o teste de
     * `CongregacaoCrudTest` derruba quem criar tabela com `congregacao_id` sem somar
     * o model aqui.
     */
    public function temVinculos(): bool
    {
        foreach (self::VINCULOS as $modelo) {
            if ($modelo::query()->where('congregacao_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** A sede da igreja (usada como padrao nos formularios). */
    public static function sede(): ?self
    {
        return self::query()->where('tipo', TipoCongregacao::Sede)->first();
    }

    /** @param Builder<self> $query */
    public function scopeAtivas(Builder $query): void
    {
        $query->where('ativa', true);
    }
}
