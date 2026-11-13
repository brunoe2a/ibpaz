<?php

namespace App\Http\Requests\Site;

use App\Enums\TipoProgramacao;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros da agenda publica. A autenticacao e do token do site, nao do usuario.
 */
class AgendaRequest extends FormRequest
{
    /** Teto do intervalo, para o site nao varrer o calendario inteiro numa chamada. */
    public const DIAS_MAXIMOS = 120;

    /** Janela padrao quando o site nao informa o fim. */
    public const DIAS_PADRAO = 60;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * So a query string conta. Validar `input()` (query + corpo) enquanto o resto
     * le a query deixaria um corpo valido encobrir datas fora do teto.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->query();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'tipo' => ['nullable', Rule::enum(TipoProgramacao::class)],
            'ministerio' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inicio.date_format' => 'Informe a data de início no formato AAAA-MM-DD.',
            'fim.date_format' => 'Informe a data final no formato AAAA-MM-DD.',
            'fim.after_or_equal' => 'A data final não pode ser anterior à data de início.',
            'tipo.enum' => 'O tipo informado não existe.',
            'ministerio.integer' => 'O ministério deve ser um número.',
            'ministerio.min' => 'O ministério deve ser um número.',
        ];
    }

    /**
     * O intervalo so e medido depois que as duas datas passaram na validacao de
     * formato; `2026-13-40` ja cai no `date_format` e nao chega a consulta.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['inicio', 'fim'])) {
                    return;
                }

                $intervalo = $this->intervalo();

                if ($intervalo['inicio']->diffInDays($intervalo['fim'], true) > self::DIAS_MAXIMOS) {
                    $validator->errors()->add('fim', 'O intervalo da agenda pode ter no máximo '.self::DIAS_MAXIMOS.' dias.');
                }
            },
        ];
    }

    /**
     * Intervalo ja com os padroes aplicados. O app roda em UTC, entao o "hoje"
     * sai do fuso de Cuiaba.
     *
     * @return array{inicio: CarbonImmutable, fim: CarbonImmutable}
     */
    public function intervalo(): array
    {
        $dados = $this->validationData();
        $inicio = ! empty($dados['inicio'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $dados['inicio'], 'America/Cuiaba')
            : CarbonImmutable::now('America/Cuiaba')->startOfDay();
        $inicio = $inicio ?: CarbonImmutable::now('America/Cuiaba')->startOfDay();

        $fim = ! empty($dados['fim'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $dados['fim'], 'America/Cuiaba')
            : $inicio->addDays(self::DIAS_PADRAO);

        return ['inicio' => $inicio, 'fim' => $fim ?: $inicio->addDays(self::DIAS_PADRAO)];
    }
}
