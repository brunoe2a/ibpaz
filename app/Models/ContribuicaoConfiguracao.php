<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Linha unica.
 *
 * @property int $id
 * @property string $valor_minimo
 * @property string $valor_maximo
 * @property list<int>|null $tipos_online
 * @property string|null $texto
 * @property bool $cartao_publico
 * @property int $recusas_por_hora
 */
#[Fillable(['valor_minimo', 'valor_maximo', 'tipos_online', 'texto', 'cartao_publico', 'recusas_por_hora'])]
class ContribuicaoConfiguracao extends Model
{
    protected $table = 'contribuicao_configuracoes';

    protected $attributes = ['valor_minimo' => '5.00', 'valor_maximo' => '5000.00', 'cartao_publico' => true, 'recusas_por_hora' => 10];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['valor_minimo' => 'decimal:2', 'valor_maximo' => 'decimal:2', 'tipos_online' => 'array', 'cartao_publico' => 'boolean'];
    }

    public static function atual(): self
    {
        return self::query()->first() ?? new self;
    }

    /** @return list<array{value: string, label: string}> */
    public function tiposOferecidos(): array
    {
        return array_values(ContribuicaoTipo::query()
            ->where('ativo', true)
            ->when($this->tipos_online !== null, fn ($q) => $q->whereIn('id', $this->tipos_online ?? []))
            ->orderBy('id')
            ->get()
            ->map(fn (ContribuicaoTipo $tipo): array => ['value' => (string) $tipo->id, 'label' => $tipo->nome])
            ->all());
    }
}
