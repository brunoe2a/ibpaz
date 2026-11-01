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
 * O dado mais sensivel do sistema. O papel de pastor nao basta para ler: quem le e o
 * autor, ou a equipe quando ele compartilha. A regra esta aqui e na Policy.
 *
 * @property int $id
 * @property int|null $agendamento_id
 * @property int $autor_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property string|null $nome_livre
 * @property CarbonInterface $data
 * @property string $tipo
 * @property bool $compartilhado
 * @property bool $responsavel_presente
 * @property string|null $resumo
 * @property string|null $encaminhamentos
 */
#[Fillable([
    'agendamento_id', 'autor_id', 'membro_id', 'visitante_id', 'nome_livre', 'data', 'tipo',
    'compartilhado', 'responsavel_presente', 'resumo', 'encaminhamentos',
])]
class GabineteAtendimento extends Model
{
    use LogsActivity, TemPessoa;

    protected $table = 'gabinete_atendimentos';

    protected $attributes = ['tipo' => 'gabinete', 'compartilhado' => false, 'responsavel_presente' => false];

    /** @var list<string> */
    protected $hidden = ['resumo', 'encaminhamentos'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'date', 'compartilhado' => 'boolean', 'responsavel_presente' => 'boolean',
            'resumo' => 'encrypted', 'encaminhamentos' => 'encrypted',
        ];
    }

    /** Nunca `logFillable`: o log nao pode guardar conteudo nem quem foi atendido. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['compartilhado'])->logOnlyDirty()->dontLogEmptyChanges()->useLogName('gabinete');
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
