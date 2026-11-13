<?php

namespace App\Http\Resources\Site;

use App\Models\Congregacao;
use App\Models\Programacao;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Uma ocorrencia da agenda publica. Nao expoe responsaveis, cor, serie nem
 * dados de membro. Datas e horas ja estao no horario de Cuiaba.
 *
 * @mixin Programacao
 */
class ProgramacaoResource extends JsonResource
{
    public function __construct(Programacao $programacao, private readonly Congregacao $congregacao)
    {
        parent::__construct($programacao);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->data_inicio->toDateString();
        $horaInicio = $this->hhmm($this->hora_inicio);
        $horaFim = $this->hhmm($this->hora_fim);

        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'tipo' => $this->tipo->value,
            'tipo_rotulo' => $this->tipo->rotulo(),
            'data' => $data,
            'inicio' => $this->iso($data, $horaInicio ?? '00:00'),
            'fim' => $horaFim === null ? null : $this->iso($this->dataDoFim($horaInicio, $horaFim), $horaFim),
            'hora_inicio' => $horaInicio,
            'hora_fim' => $horaFim,
            'ministerio' => $this->departamento === null ? null : [
                'id' => $this->departamento->id,
                'nome' => $this->departamento->nome,
            ],
            'local' => $this->local !== null && trim($this->local) !== '' ? $this->local : $this->setor?->nome,
            'endereco' => $this->congregacao->enderecoCompleto(),
            'descricao' => $this->descricao,
            'inscricao_url' => $this->urlDeInscricao(),
        ];
    }

    private function urlDeInscricao(): ?string
    {
        $evento = $this->evento;

        // `aceitaInscricoesPublicas` (e nao `aceitaInscricoes`): evento ainda em
        // planejamento nao pode receber inscricao de quem ve o site.
        if ($evento === null || ! $evento->inscricao_publica || $evento->slug === null || $evento->slug === ''
            || ! $evento->status->aceitaInscricoesPublicas()) {
            return null;
        }

        return route('inscricao-evento.evento', $evento->slug);
    }

    /**
     * Sem `data_fim`, o fim e no mesmo dia, menos quando a hora final e menor que a
     * inicial (vigilia das 22h as 2h): ai termina no dia seguinte, e o fim nunca sai
     * antes do inicio.
     */
    private function dataDoFim(?string $horaInicio, string $horaFim): string
    {
        if ($this->data_fim !== null) {
            return $this->data_fim->toDateString();
        }

        return $horaInicio !== null && $horaFim < $horaInicio
            ? $this->data_inicio->copy()->addDay()->toDateString()
            : $this->data_inicio->toDateString();
    }

    private function hhmm(?string $hora): ?string
    {
        return $hora === null || $hora === '' ? null : substr($hora, 0, 5);
    }

    private function iso(string $data, string $hora): string
    {
        return CarbonImmutable::parse("{$data} {$hora}", 'America/Cuiaba')->toIso8601String();
    }
}
