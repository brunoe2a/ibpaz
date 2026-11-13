<?php

namespace Tests\Unit\Site;

use App\Enums\TipoProgramacao;
use App\Models\Departamento;
use App\Models\ProgramacaoSerie;
use App\Services\Site\GradeSemanal;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Sem consulta ao banco: as series sao models nao persistidos (o TestCase so sobe o app para os models). */
class GradeSemanalTest extends TestCase
{
    /** @param array<string, mixed> $atributos */
    private function serie(string $titulo, int $dia, ?string $hora, string $frequencia = 'semanal', ?int $semana = null, array $atributos = []): ProgramacaoSerie
    {
        return new ProgramacaoSerie([
            'titulo' => $titulo, 'tipo' => TipoProgramacao::Culto, 'frequencia' => $frequencia,
            'dia_semana' => $dia, 'semana_do_mes' => $semana, 'hora_inicio' => $hora, ...$atributos,
        ]);
    }

    /**
     * @param  list<ProgramacaoSerie>  $series
     * @return array<string, mixed>
     */
    private function montar(array $series): array
    {
        return GradeSemanal::montar(new Collection($series));
    }

    public function test_semanal_agrupa_por_dia_e_ordena_por_hora(): void
    {
        $grade = $this->montar([
            $this->serie('Culto da noite', 0, '18:00:00'),
            $this->serie('EBD', 0, '09:00'),
            $this->serie('Oracao', 0, '07:30'),
            $this->serie('Culto da manha', 0, '10:15'),
            $this->serie('Estudo', 3, '19:30'),
        ]);

        $this->assertSame([0, 3], array_column($grade['semanal'], 'dia_semana'));
        $this->assertSame('Domingo', $grade['semanal'][0]['dia_semana_rotulo']);
        $this->assertArrayNotHasKey('dia_rotulo', $grade['semanal'][0]);
        $this->assertSame(['07:30', '09:00', '10:15', '18:00'], array_column($grade['semanal'][0]['itens'], 'hora_inicio'));
        $this->assertSame(['titulo', 'tipo', 'hora_inicio', 'hora_fim', 'ministerio'], array_keys($grade['semanal'][0]['itens'][0]));
        $this->assertSame('culto', $grade['semanal'][0]['itens'][0]['tipo']);
    }

    public function test_ministerio_e_hora_nulos(): void
    {
        $serie = $this->serie('Livre', 2, null);
        $serie->setRelation('departamento', (new Departamento(['nome' => 'Louvor']))->forceFill(['id' => 7]));

        $itens = $this->montar([$serie, $this->serie('Sem dep', 2, '10:00')])['semanal'][0]['itens'];

        $this->assertSame('Sem dep', $itens[0]['titulo']);
        $this->assertNull($itens[0]['ministerio']);
        $this->assertNull($itens[1]['hora_inicio']);
        // Mesmo formato da agenda: {id, nome}.
        $this->assertSame(['id' => 7, 'nome' => 'Louvor'], $itens[1]['ministerio']);
    }

    public function test_quinzenal_vai_para_lista_propria(): void
    {
        $grade = $this->montar([$this->serie('Jovens', 6, '19:00', 'quinzenal')]);

        $this->assertSame([], $grade['semanal']);
        $this->assertSame('Sábado', $grade['quinzenal'][0]['dia_semana_rotulo']);
        $this->assertSame(6, $grade['quinzenal'][0]['dia_semana']);
        $this->assertSame('Jovens', $grade['quinzenal'][0]['titulo']);
    }

    public function test_mensal_funde_series_com_mesmo_titulo_dia_e_hora(): void
    {
        $grade = $this->montar([
            $this->serie('DEJOCA', 5, '20:00', 'mensal', 3),
            $this->serie('DEJOCA', 5, '20:00', 'mensal', 1),
        ]);

        $this->assertCount(1, $grade['mensal']);
        $this->assertSame([1, 3], $grade['mensal'][0]['semanas_do_mes']);
        $this->assertSame('1ª e 3ª sexta-feira', $grade['mensal'][0]['rotulo']);
        $this->assertSame('20:00', $grade['mensal'][0]['hora_inicio']);
        $this->assertNull($grade['mensal'][0]['ministerio']);
    }

    public function test_mensal_nao_funde_horarios_diferentes(): void
    {
        $grade = $this->montar([
            $this->serie('DEJOCA', 5, '20:00', 'mensal', 1),
            $this->serie('DEJOCA', 5, '19:00', 'mensal', 3),
        ]);

        $this->assertCount(2, $grade['mensal']);
        $this->assertSame(['3ª sexta-feira', '1ª sexta-feira'], array_column($grade['mensal'], 'rotulo'));
    }

    public function test_rotulo_de_uma_semana(): void
    {
        $grade = $this->montar([
            $this->serie('A', 4, '19:00', 'mensal', 3),
            $this->serie('B', 6, '19:00', 'mensal', 4),
            $this->serie('C', 0, '19:00', 'mensal', 1),
        ]);

        $this->assertSame(['1º domingo', '3ª quinta-feira', '4º sábado'], array_column($grade['mensal'], 'rotulo'));
    }

    public function test_rotulo_de_tres_semanas_e_quinta_semana(): void
    {
        $grade = $this->montar([
            $this->serie('A', 3, '19:00', 'mensal', 4),
            $this->serie('A', 3, '19:00', 'mensal', 1),
            $this->serie('A', 3, '19:00', 'mensal', 2),
            $this->serie('B', 0, '10:00', 'mensal', 5),
            $this->serie('C', 1, '10:00', 'mensal', null),
        ]);

        $titulos = array_column($grade['mensal'], 'titulo', 'rotulo');
        $this->assertArrayHasKey('1ª, 2ª e 4ª quarta-feira', $titulos);
        $this->assertArrayHasKey('5º domingo', $titulos);
        // Sem semana definida o gerador assume a primeira.
        $this->assertArrayHasKey('1ª segunda-feira', $titulos);
    }
}
