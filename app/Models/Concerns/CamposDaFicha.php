<?php

namespace App\Models\Concerns;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;

/**
 * Os campos que a ficha de membro e a ficha de batismo têm em comum.
 *
 * As duas fichas físicas da IBPaz pedem exatamente os mesmos dados pessoais,
 * profissionais e de família. Manter a lista aqui evita que um campo novo entre
 * numa ficha e falte na outra — e evita que os casts divirjam, que é o tipo de
 * bug que só aparece quando alguém compara um enum com uma string.
 */
trait CamposDaFicha
{
    /** @var list<string> */
    public const CAMPOS_PESSOAIS = [
        'nome', 'cpf', 'sexo', 'estado_civil', 'data_nascimento', 'natural_de',
        'nome_pai', 'nome_mae', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
        'telefone_residencial', 'celular', 'email',
    ];

    /** @var list<string> */
    public const CAMPOS_PROFISSIONAIS = [
        'ocupacao_principal', 'empresa', 'telefone_empresa', 'endereco_empresa',
        'escolaridade', 'curso_formacao',
    ];

    /** @var list<string> */
    public const CAMPOS_FAMILIA = [
        'conjuge_nome', 'conjuge_membro_id', 'conjuge_escolaridade',
        'conjuge_profissao', 'conjuge_religiao', 'data_casamento',
    ];

    /** @var list<string> */
    public const CAMPOS_VIDA_NA_IGREJA = [
        'pertence_pg', 'pg_qual', 'motivo_escolha_ibpaz',
    ];

    /**
     * Tudo que viaja de uma ficha para a outra quando um candidato vira membro.
     *
     * @return list<string>
     */
    public static function camposComuns(): array
    {
        return [
            ...self::CAMPOS_PESSOAIS,
            ...self::CAMPOS_PROFISSIONAIS,
            ...self::CAMPOS_FAMILIA,
            ...self::CAMPOS_VIDA_NA_IGREJA,
            'talentos',
        ];
    }

    /**
     * Casts comuns às duas fichas.
     *
     * @return array<string, string>
     */
    protected function castsDaFicha(): array
    {
        return [
            'sexo' => Sexo::class,
            'estado_civil' => EstadoCivil::class,
            'escolaridade' => Escolaridade::class,
            'conjuge_escolaridade' => Escolaridade::class,
            'data_nascimento' => 'date',
            'data_casamento' => 'date',
            'pertence_pg' => 'boolean',
        ];
    }
}
