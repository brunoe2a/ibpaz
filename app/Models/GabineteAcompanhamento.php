<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $autor_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property string|null $nome_livre
 * @property string|null $motivo
 * @property CarbonInterface $inicio
 * @property CarbonInterface|null $fim
 * @property string $status
 * @property CarbonInterface|null $proximo_contato_em
 * @property bool $compartilhado
 */
#[Fillable([
    'autor_id', 'membro_id', 'visitante_id', 'nome_livre', 'motivo', 'inicio', 'fim', 'status',
    'proximo_contato_em', 'compartilhado',
])]
class GabineteAcompanhamento extends Model
{
    use LogsActivity, TemPessoa;

    protected $table = 'gabinete_acompanhamentos';

    protected $attributes = ['status' => 'ativo', 'compartilhado' => false];

    /** @var list<string> */
    protected $hidden = ['motivo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['inicio' => 'date', 'fim' => 'date', 'proximo_contato_em' => 'date', 'compartilhado' => 'boolean', 'motivo' => 'encrypted'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'compartilhado'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('gabinete');
    }

    /** @param Builder<self> $query */
    public function scopeVisiveisPara(Builder $query, User $usuario): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('autor_id', $usuario->id)
            ->when($usuario->can('gabinete.visualizar'), fn (Builder $e) => $e->orWhere('compartilhado', true)));
    }

    public function nomeDaPessoa(): string
    {
        return $this->pessoaNome() ?? (string) $this->nome_livre;
    }
}
