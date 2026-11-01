<?php

namespace App\Models;

use App\Support\Permissoes;
use Carbon\CarbonImmutable;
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
 * @property int $id
 * @property int $congregacao_id
 * @property string $plaqueta
 * @property int $categoria_id
 * @property string $nome
 * @property string|null $descricao
 * @property string|null $marca
 * @property string|null $modelo
 * @property string|null $numero_serie
 * @property int|null $setor_id
 * @property int|null $departamento_id
 * @property int|null $responsavel_membro_id
 * @property CarbonInterface|null $data_aquisicao
 * @property string $valor_aquisicao
 * @property string $forma_aquisicao
 * @property int|null $fornecedor_id
 * @property string|null $doador
 * @property string|null $documento
 * @property CarbonInterface|null $garantia_ate
 * @property string $status
 * @property CarbonInterface|null $previsao_devolucao
 * @property CarbonInterface|null $baixado_em
 * @property string|null $motivo_baixa
 * @property string|null $valor_baixa
 * @property int|null $baixa_solicitada_por
 * @property int|null $lancamento_baixa_id
 * @property int|null $lancamento_id
 * @property int|null $conta_pagar_id
 */
#[Fillable([
    'congregacao_id', 'plaqueta', 'categoria_id', 'nome', 'descricao', 'marca', 'modelo', 'numero_serie',
    'setor_id', 'departamento_id', 'responsavel_membro_id', 'data_aquisicao', 'valor_aquisicao',
    'forma_aquisicao', 'fornecedor_id', 'doador', 'documento', 'garantia_ate', 'status', 'previsao_devolucao',
    'baixado_em', 'motivo_baixa', 'valor_baixa', 'baixa_solicitada_por', 'lancamento_baixa_id',
    'lancamento_id', 'conta_pagar_id',
])]
class Bem extends Model
{
    use LogsActivity, SoftDeletes;

    public const FORMAS = ['compra' => 'Compra', 'doacao' => 'Doação', 'transferencia' => 'Transferência', 'outro' => 'Outro'];

    public const STATUS = ['ativo' => 'Ativo', 'emprestado' => 'Emprestado', 'em_manutencao' => 'Em manutenção', 'baixado' => 'Baixado'];

    public const MOTIVOS_BAIXA = ['quebra' => 'Quebra', 'perda' => 'Perda', 'furto' => 'Furto', 'doacao' => 'Doação', 'venda' => 'Venda', 'descarte' => 'Descarte'];

    protected $table = 'bens';

    protected $attributes = ['status' => 'ativo', 'forma_aquisicao' => 'compra', 'valor_aquisicao' => '0.00'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data_aquisicao' => 'date', 'garantia_ate' => 'date', 'baixado_em' => 'date',
            'previsao_devolucao' => 'date', 'valor_aquisicao' => 'decimal:2', 'valor_baixa' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nome', 'setor_id', 'congregacao_id', 'valor_aquisicao', 'status', 'motivo_baixa'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('patrimonio');
    }

    /** @return BelongsTo<PatrimonioCategoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(PatrimonioCategoria::class, 'categoria_id');
    }

    /** @return BelongsTo<Setor, $this> */
    public function setor(): BelongsTo
    {
        return $this->belongsTo(Setor::class);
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

    /** @return BelongsTo<Membro, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'responsavel_membro_id');
    }

    /** @return BelongsTo<Fornecedor, $this> */
    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /** @return HasMany<BemMovimento, $this> */
    public function movimentos(): HasMany
    {
        return $this->hasMany(BemMovimento::class);
    }

    /** @return HasMany<BemFoto, $this> */
    public function fotos(): HasMany
    {
        return $this->hasMany(BemFoto::class);
    }

    /** @return HasMany<BemDocumento, $this> */
    public function documentos(): HasMany
    {
        return $this->hasMany(BemDocumento::class);
    }

    /** @return HasMany<ChamadoManutencao, $this> */
    public function chamados(): HasMany
    {
        return $this->hasMany(ChamadoManutencao::class);
    }

    /**
     * Congregacao do usuario. Quem so e lider de departamento ve os bens do proprio.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('bens.congregacao_id', $usuario->congregacao_id));

        if ($usuario->getRoleNames()->all() === [Permissoes::PAPEL_LIDER_DEPARTAMENTO]) {
            $query->whereIn('bens.departamento_id', DepartamentoLider::query()
                ->where('membro_id', $usuario->membro_id ?? 0)
                ->select('departamento_id'));
        }
    }

    /** @param Builder<self> $query */
    public function scopeEmUso(Builder $query): void
    {
        $query->where('bens.status', '!=', 'baixado');
    }

    /** Linear, em centavos, so para relatorio: a contabilidade continua com o contador. */
    public function valorDepreciado(?CarbonInterface $em = null): string
    {
        $total = (int) round((float) $this->valor_aquisicao * 100);
        $vidaUtil = $this->categoria->vida_util_meses ?? 0;

        if ($this->data_aquisicao === null || $vidaUtil === 0) {
            return number_format($total / 100, 2, '.', '');
        }

        $meses = (int) CarbonImmutable::parse($this->data_aquisicao->toDateString())->diffInMonths($em ?? now('America/Cuiaba'));
        $perda = (int) floor($total * min(max($meses, 0), $vidaUtil) / $vidaUtil);

        return number_format(($total - $perda) / 100, 2, '.', '');
    }
}
