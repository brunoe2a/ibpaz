<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cadastro proprio: `membro_filhos` e apagada e recriada a cada edicao da ficha, entao
 * nao serve de chave estrangeira.
 *
 * Sem LogsActivity de proposito: `logFillable` copiaria dado de saude para o log. O que
 * se registra e quem abriu a ficha.
 *
 * @property int $id
 * @property int $congregacao_id
 * @property string $nome
 * @property CarbonInterface|null $data_nascimento
 * @property string|null $sexo
 * @property string|null $foto
 * @property string|null $alergias
 * @property string|null $medicamentos
 * @property string|null $necessidades_especiais
 * @property string|null $observacoes
 * @property bool $autoriza_imagem
 * @property CarbonInterface|null $consentimento_em
 * @property int|null $consentimento_por
 * @property int|null $consentimento_responsavel_id
 */
#[Fillable([
    'congregacao_id', 'nome', 'data_nascimento', 'sexo', 'foto', 'alergias', 'medicamentos',
    'necessidades_especiais', 'observacoes', 'autoriza_imagem', 'consentimento_em',
    'consentimento_por', 'consentimento_responsavel_id',
])]
class Crianca extends Model
{
    use SoftDeletes;

    protected $table = 'criancas';

    /** @var list<string> */
    protected $hidden = ['alergias', 'medicamentos', 'necessidades_especiais', 'observacoes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data_nascimento' => 'date',
            'autoriza_imagem' => 'boolean',
            'consentimento_em' => 'datetime',
            'alergias' => 'encrypted',
            'medicamentos' => 'encrypted',
            'necessidades_especiais' => 'encrypted',
            'observacoes' => 'encrypted',
        ];
    }

    /** @return HasMany<CriancaResponsavel, $this> */
    public function responsaveis(): HasMany
    {
        return $this->hasMany(CriancaResponsavel::class);
    }

    /** @return HasMany<InfantilCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(InfantilCheckin::class);
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->when(! $usuario->veTodasCongregacoes(), fn (Builder $q) => $q->where('congregacao_id', $usuario->congregacao_id));
    }

    public function completa(): bool
    {
        return $this->consentimento_em !== null;
    }

    public function idadeEm(string $data): ?int
    {
        return $this->data_nascimento === null ? null : (int) $this->data_nascimento->diffInYears($data);
    }

    public function primeiroNome(): string
    {
        return (string) strtok($this->nome, ' ');
    }

    /** O que o operador precisa ver em destaque na entrada. */
    public function alertaDeSaude(): ?string
    {
        $partes = array_filter(['Alergias' => $this->alergias, 'Medicamentos' => $this->medicamentos, 'Necessidades especiais' => $this->necessidades_especiais]);

        if ($partes === []) {
            return null;
        }

        return implode(' · ', array_map(fn (string $rotulo, string $texto): string => "{$rotulo}: {$texto}", array_keys($partes), $partes));
    }
}
