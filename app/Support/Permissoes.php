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
        'visitantes',
        'batismo',
        'transferencias',
        'departamentos',
        'manutencao',
        'cozinha',
        'calendario',
        'agenda',
        'tarefas',
        'eventos',
        'portaria',
        'galeria',
        'site',
        'comunicacao',
        'whatsapp',
        'financeiro',
        'contribuicoes',
        'infantil',
        'ebd',
        'pequenos-grupos',
        'gabinete',
        'gabinete-agenda',
        'patrimonio',
        'relatorios',
    ];

    /** Papeis iniciais e o que cada um enxerga. */
    public const PAPEL_ADMINISTRADOR = 'administrador';

    public const PAPEL_PASTOR = 'pastor';

    public const PAPEL_SECRETARIA = 'secretaria';

    public const PAPEL_LIDER_DEPARTAMENTO = 'lider-departamento';

    public const PAPEL_PORTARIA = 'portaria';

    public const PAPEL_RECEPCAO = 'recepcao';

    public const PAPEL_TESOUREIRO = 'tesoureiro';

    public const PAPEL_CONSELHO_FISCAL = 'conselho-fiscal';

    public const PAPEL_KIDS = 'kids';

    public const PAPEL_MEMBRO = 'membro';

    public const PAPEIS = [
        self::PAPEL_ADMINISTRADOR,
        self::PAPEL_PASTOR,
        self::PAPEL_SECRETARIA,
        self::PAPEL_LIDER_DEPARTAMENTO,
        self::PAPEL_PORTARIA,
        self::PAPEL_RECEPCAO,
        self::PAPEL_TESOUREIRO,
        self::PAPEL_CONSELHO_FISCAL,
        self::PAPEL_KIDS,
        self::PAPEL_MEMBRO,
    ];

    /** Rotulos amigaveis para exibicao em telas e selects. */
    public const ROTULOS_PAPEIS = [
        self::PAPEL_ADMINISTRADOR => 'Administrador',
        self::PAPEL_PASTOR => 'Pastor',
        self::PAPEL_SECRETARIA => 'Secretaria',
        self::PAPEL_LIDER_DEPARTAMENTO => 'Líder de departamento',
        self::PAPEL_PORTARIA => 'Portaria',
        self::PAPEL_RECEPCAO => 'Recepção',
        self::PAPEL_TESOUREIRO => 'Tesoureiro',
        self::PAPEL_CONSELHO_FISCAL => 'Conselho fiscal',
        self::PAPEL_KIDS => 'Voluntário do Kids',
        self::PAPEL_MEMBRO => 'Membro (portal)',
    ];

    /**
     * Modulos que ficam fora da heranca de `porPapel()`: so os papeis listados recebem.
     *
     * Sem isto, um modulo novo em `MODULOS` nasce visivel para a secretaria e aberto
     * para administrador e pastor, sem ninguem ter pedido. Dado de atendimento pastoral
     * e o dizimo de cada pessoa nao podem depender de alguem lembrar disso na hora.
     * Por isso a regra vem antes do modulo: enquanto ele nao estiver em `MODULOS`, a
     * linha nao concede nada.
     */
    public const MODULOS_RESTRITOS = [
        // Nem o administrador do sistema le atendimento pastoral.
        'gabinete' => [self::PAPEL_PASTOR],
        // Dia, hora, nome e status. Nunca o assunto.
        'gabinete-agenda' => [self::PAPEL_PASTOR, self::PAPEL_SECRETARIA],
        // Quem contribuiu com quanto. O pastor ve totais pelo modulo financeiro.
        'contribuicoes' => [self::PAPEL_ADMINISTRADOR, self::PAPEL_TESOUREIRO],
        'financeiro' => [self::PAPEL_ADMINISTRADOR, self::PAPEL_PASTOR, self::PAPEL_TESOUREIRO],
        // Dado de crianca e de saude: a secretaria nao recebe o `visualizar` automatico.
        'infantil' => [self::PAPEL_ADMINISTRADOR, self::PAPEL_PASTOR],
        // Guarda a chave da Evolution e aponta o sistema para uma URL digitada na tela.
        'whatsapp' => [self::PAPEL_ADMINISTRADOR],
    ];

    /** Permissoes fora do CRUD, por modulo. Entram junto com o modulo. */
    public const ACOES_EXTRAS = [
        'financeiro' => ['fechar', 'aprovar'],
        'comunicacao' => ['enviar'],
        'infantil' => ['excepcional', 'exportar'],
    ];

    /**
     * Todas as permissoes do sistema (`modulo.acao`).
     *
     * @param  list<string>  $modulos
     * @return list<string>
     */
    public static function todas(array $modulos = self::MODULOS): array
    {
        return array_merge(...array_map(self::doModulo(...), $modulos));
    }

    /**
     * Todas as permissoes de um modulo.
     *
     * @return list<string>
     */
    public static function doModulo(string $modulo): array
    {
        return array_map(
            fn (string $acao): string => "{$modulo}.{$acao}",
            [...self::ACOES, ...(self::ACOES_EXTRAS[$modulo] ?? [])],
        );
    }

    /**
     * Permissoes de cada papel inicial.
     *
     * @param  list<string>  $modulos
     * @return array<string, list<string>>
     */
    public static function porPapel(array $modulos = self::MODULOS): array
    {
        $comuns = array_values(array_diff($modulos, array_keys(self::MODULOS_RESTRITOS)));
        $todas = self::todas($comuns);

        // Pastor: tudo, menos apagar usuarios (quem some com conta e o administrador).
        $pastor = array_values(array_diff($todas, ['usuarios.deletar']));

        // Secretaria: CRUD completo do que e trabalho de secretaria; o resto so leitura.
        // Pre-cadastro entra aqui porque aprovar ficha nova e, literalmente, o
        // trabalho dela — o Administrador aprova tambem, por herdar tudo.
        $modulosSecretaria = ['membros', 'pre-cadastros', 'visitantes', 'batismo', 'transferencias', 'calendario', 'agenda', 'tarefas', 'ebd', 'eventos', 'portaria', 'galeria', 'site', 'comunicacao'];
        $secretaria = [];

        foreach ($modulosSecretaria as $modulo) {
            $secretaria = [...$secretaria, ...self::doModulo($modulo)];
        }

        foreach (array_diff($comuns, $modulosSecretaria) as $modulo) {
            $secretaria[] = "{$modulo}.visualizar";
        }

        // Lider de departamento: le membros e cuida do proprio departamento.
        // O recorte "proprio departamento" e aplicado na policy, nao na permissao.
        $lider = [
            'membros.visualizar',
            'departamentos.visualizar',
            'departamentos.editar',
            'relatorios.visualizar',
            // O alcance fica em PublicoDaComunicacao: so o proprio departamento.
            'comunicacao.visualizar',
            'comunicacao.cadastrar',
            'comunicacao.editar',
            'comunicacao.enviar',
            // O recorte fica no controller: so quem lidera o departamento EBD.
            ...(in_array('ebd', $modulos, true) ? ['ebd.visualizar', 'ebd.cadastrar', 'ebd.editar'] : []),
            ...(in_array('pequenos-grupos', $modulos, true) ? self::doModulo('pequenos-grupos') : []),
            // O recorte fica em `Bem::scopeVisiveisPara`: so o proprio departamento.
            ...(in_array('patrimonio', $modulos, true) ? ['patrimonio.visualizar'] : []),
        ];

        $papeis = [
            self::PAPEL_ADMINISTRADOR => $todas,
            self::PAPEL_PASTOR => $pastor,
            self::PAPEL_SECRETARIA => array_values(array_unique($secretaria)),
            self::PAPEL_LIDER_DEPARTAMENTO => $lider,
            // Voluntário da porta: confere credencial e mais nada.
            self::PAPEL_PORTARIA => ['portaria.visualizar', 'portaria.cadastrar'],
            // Equipe da recepcao no domingo: recebe quem chega e mais nada.
            self::PAPEL_RECEPCAO => ['visitantes.visualizar', 'visitantes.cadastrar'],
            // O portal vale pelo vinculo com a ficha, nao por permissao de modulo.
            self::PAPEL_TESOUREIRO => [],
            // Le o livro e nao escreve. Contribuicao individual fica de fora.
            self::PAPEL_CONSELHO_FISCAL => in_array('financeiro', $modulos, true) ? ['financeiro.visualizar'] : [],
            // Voluntario do domingo: entrada e saida, sem ficha, sem contato, sem exportar.
            self::PAPEL_KIDS => in_array('infantil', $modulos, true) ? ['infantil.visualizar', 'infantil.cadastrar'] : [],
            self::PAPEL_MEMBRO => [],
        ];

        foreach (array_intersect_key(self::MODULOS_RESTRITOS, array_flip($modulos)) as $modulo => $autorizados) {
            foreach ($autorizados as $papel) {
                $papeis[$papel] = [...$papeis[$papel], ...self::doModulo($modulo)];
            }
        }

        return $papeis;
    }
}
