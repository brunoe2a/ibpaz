<?php

namespace App\Models;

use App\Models\Concerns\TemPessoa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $conexao_id
 * @property int|null $membro_id
 * @property int|null $visitante_id
 * @property string|null $telefone
 * @property string|null $texto
 * @property string|null $mensagem_externa_id
 * @property string $status
 * @property string|null $erro
 * @property CarbonInterface|null $agendada_para
 * @property CarbonInterface|null $enviada_em
 */
#[Fillable([
    'conexao_id', 'membro_id', 'visitante_id', 'telefone', 'texto', 'mensagem_externa_id',
    'status', 'erro', 'origem_type', 'origem_id', 'agendada_para', 'enviada_em',
])]
class WhatsAppMensagem extends Model
{
    use TemPessoa;

    protected $table = 'whatsapp_mensagens';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['agendada_para' => 'datetime', 'enviada_em' => 'datetime'];
    }

    /** @return BelongsTo<WhatsAppConexao, $this> */
    public function conexao(): BelongsTo
    {
        return $this->belongsTo(WhatsAppConexao::class, 'conexao_id');
    }

    /** @return MorphTo<Model, $this> */
    public function origem(): MorphTo
    {
        return $this->morphTo();
    }
}
