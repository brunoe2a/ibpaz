<?php

namespace App\Support;

/**
 * Catalogo central de permissoes do IBPaz.
 *
 * O padrao e sempre `{modulo}.{acao}` com as quatro acoes de CRUD. Manter a lista
 * aqui (e nao espalhada pelos seeders/controllers) e o que garante que o
 * PermissionSeeder, os middlewares de rota e o `auth.can` do Inertia falem sempre
 * do mesmo conjunto — se um modulo novo entrar, entra em um lugar so.
 */
final class Permissoes
{
    /** Acoes disponiveis em todo modulo. */
    public const ACOES = ['visualizar', 'cadastrar', 'editar', 'deletar'];

    /** Modulos do sistema, na ordem em que aparecem na navegacao. */
    public const MODULOS = [
        'usuarios',
        'congregacoes',
        'membros',
        'pre-cadastros',
        'batismo',
        'transferencias',
        'departamentos',
        'manutencao',
        'cozinha',
        'calendario',
        'eventos',
        'portaria',
        'galeria',
        'relatorios',
    ];

    /** Papeis iniciais e o que cada um enxerga. */
    public const PAPEL_ADMINISTRADOR = 'administrador';

    public const PAPEL_PASTOR = 'pastor';

    public const PAPEL_SECRETARIA = 'secretaria';

    public const PAPEL_LIDER_DEPARTAMENTO = 'lider-departamento';

    public const PAPEL_PORTARIA = 'portaria';

    public const PAPEL_MEMBRO = 'membro';

    public const PAPEIS = [
        self::PAPEL_ADMINISTRADOR,
        self::PAPEL_PASTOR,
        self::PAPEL_SECRETARIA,
        self::PAPEL_LIDER_DEPARTAMENTO,
        self::PAPEL_PORTARIA,
        self::PAPEL_MEMBRO,
    ];

    /** Rotulos amigaveis para exibicao em telas e selects. */
    public const ROTULOS_PAPEIS = [
        self::PAPEL_ADMINISTRADOR => 'Administrador',
        self::PAPEL_PASTOR => 'Pastor',
        self::PAPEL_SECRETARIA => 'Secretaria',
        self::PAPEL_LIDER_DEPARTAMENTO => 'Líder de departamento',
        self::PAPEL_PORTARIA => 'Portaria',
        self::PAPEL_MEMBRO => 'Membro (portal)',
    ];

    /**
     * Todas as permissoes do sistema (`modulo.acao`).
     *
     * @return list<string>
     */
    public static function todas(): array
    {
        $permissoes = [];

        foreach (self::MODULOS as $modulo) {
            foreach (self::ACOES as $acao) {
                $permissoes[] = "{$modulo}.{$acao}";
            }
        }

        return $permissoes;
    }

    /**
     * Todas as permissoes de um modulo.
     *
     * @return list<string>
     */
    public static function doModulo(string $modulo): array
    {
        return array_map(fn (string $acao): string => "{$modulo}.{$acao}", self::ACOES);
    }

    /**
     * Permissoes de cada papel inicial.
     *
     * @return array<string, list<string>>
     */
    public static function porPapel(): array
    {
        $todas = self::todas();

        // Pastor: tudo, menos apagar usuarios (quem some com conta e o administrador).
        $pastor = array_values(array_diff($todas, ['usuarios.deletar']));

        // Secretaria: CRUD completo do que e trabalho de secretaria; o resto so leitura.
        // Pre-cadastro entra aqui porque aprovar ficha nova e, literalmente, o
        // trabalho dela — o Administrador aprova tambem, por herdar tudo.
        $modulosSecretaria = ['membros', 'pre-cadastros', 'batismo', 'transferencias', 'calendario', 'eventos', 'portaria', 'galeria'];
        $secretaria = [];

        foreach ($modulosSecretaria as $modulo) {
            $secretaria = [...$secretaria, ...self::doModulo($modulo)];
        }

        foreach (array_diff(self::MODULOS, $modulosSecretaria) as $modulo) {
            $secretaria[] = "{$modulo}.visualizar";
        }

        // Lider de departamento: le membros e cuida do proprio departamento.
        // O recorte "proprio departamento" e aplicado na policy, nao na permissao.
        $lider = [
            'membros.visualizar',
            'departamentos.visualizar',
            'departamentos.editar',
            'relatorios.visualizar',
        ];

        return [
            self::PAPEL_ADMINISTRADOR => $todas,
            self::PAPEL_PASTOR => $pastor,
            self::PAPEL_SECRETARIA => array_values(array_unique($secretaria)),
            self::PAPEL_LIDER_DEPARTAMENTO => $lider,
            // Voluntário da porta: confere credencial e mais nada.
            self::PAPEL_PORTARIA => ['portaria.visualizar', 'portaria.cadastrar'],
            // O portal vale pelo vinculo com a ficha, nao por permissao de modulo.
            self::PAPEL_MEMBRO => [],
        ];
    }
}
