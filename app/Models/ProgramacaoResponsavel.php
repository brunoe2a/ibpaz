<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quem faz o que no culto. `nome_livre` e para convidado de fora.
 *
 * @property int $id
 * @property int $programacao_id
 * @property string $funcao
 * @property int|null $membro_id
 * @property int|null $departamento_id
 * @property string|null $nome_livre
 */
#[Fillable(['programacao_id', 'funcao', 'membro_id', 'departamento_id', 'nome_livre'])]
class ProgramacaoResponsavel extends Model
{
    public const FUNCOES = [
        'pregador' => 'Pregador',
        'dirigente' => 'Dirigente',
        'louvor' => 'Louvor',
        'recepcao' => 'Recepção',
        'midia' => 'Mídia',
        'outro' => 'Outro',
    ];

    protected $table = 'programacao_responsaveis';

    /** @return BelongsTo<Programacao, $this> */
    public function programacao(): BelongsTo
    {
        return $this->belongsTo(Programacao::class);
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<Departamento, $this> */
    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    public function nomeExibido(): string
    {
        return $this->membro->nome ?? $this->departamento->nome ?? (string) $this->nome_livre;
    }
}
