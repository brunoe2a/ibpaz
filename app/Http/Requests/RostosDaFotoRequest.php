<?php

namespace App\Http\Requests;

use App\Services\ReconhecimentoFacial;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Rostos encontrados pelo navegador numa foto. Lista vazia é resposta válida:
 * significa que a foto foi analisada e não tinha ninguém.
 */
class RostosDaFotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('galeria.cadastrar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tamanho = ReconhecimentoFacial::TAMANHO_DO_DESCRITOR;

        return [
            'rostos' => ['present', 'array', 'max:100'],
            'rostos.*.descritor' => ['required', 'array', "size:{$tamanho}"],
            'rostos.*.descritor.*' => ['required', 'numeric', 'between:-2,2'],
            'rostos.*.caixa' => ['required', 'array'],
            'rostos.*.caixa.x' => ['required', 'numeric', 'between:0,1'],
            'rostos.*.caixa.y' => ['required', 'numeric', 'between:0,1'],
            'rostos.*.caixa.largura' => ['required', 'numeric', 'between:0,1'],
            'rostos.*.caixa.altura' => ['required', 'numeric', 'between:0,1'],
        ];
    }

    /**
     * Normaliza para float: é o que vai para a conta, e nada além destes campos
     * passa adiante.
     *
     * @return list<array{descritor: list<float>, caixa: array{x: float, y: float, largura: float, altura: float}}>
     */
    public function rostos(): array
    {
        /** @var list<array{descritor: array<array-key, float|int|string>, caixa: array{x: float|int|string, y: float|int|string, largura: float|int|string, altura: float|int|string}}> $rostos */
        $rostos = $this->validated('rostos');

        $normalizados = [];

        foreach ($rostos as $rosto) {
            $normalizados[] = [
                'descritor' => array_map(floatval(...), array_values($rosto['descritor'])),
                'caixa' => [
                    'x' => (float) $rosto['caixa']['x'],
                    'y' => (float) $rosto['caixa']['y'],
                    'largura' => (float) $rosto['caixa']['largura'],
                    'altura' => (float) $rosto['caixa']['altura'],
                ],
            ];
        }

        return $normalizados;
    }
}
