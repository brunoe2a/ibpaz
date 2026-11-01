<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Preferencias que a igreja muda pela tela. O padrao vale ate alguem salvar, e lembrete
 * por e-mail comeca desligado: nada sai para fora sem a igreja pedir.
 */
class ConfiguracaoDeComunicacao
{
    /** Rotulo e antecedencia padrao de cada lembrete. */
    public const TIPOS_DE_LEMBRETE = [
        'evento' => ['rotulo' => 'Evento em que a pessoa está inscrita', 'antecedencia' => 2],
        'escala' => ['rotulo' => 'Escala da cozinha', 'antecedencia' => 1],
        'visitante' => ['rotulo' => 'Visitante aguardando contato', 'antecedencia' => 0],
        'culto' => ['rotulo' => 'Pessoa escalada em culto', 'antecedencia' => 3],
        'tarefa' => ['rotulo' => 'Tarefa perto do prazo', 'antecedencia' => 1],
        'bem_garantia' => ['rotulo' => 'Garantia de bem vencendo', 'antecedencia' => 30],
        'bem_emprestimo' => ['rotulo' => 'Empréstimo de bem atrasado', 'antecedencia' => 0],
        'bem_tombamento' => ['rotulo' => 'Compra aguardando tombamento', 'antecedencia' => 0],
        'gabinete' => ['rotulo' => 'Horário no gabinete (sem assunto)', 'antecedencia' => 1],
        'gabinete_contato' => ['rotulo' => 'Contato de acompanhamento', 'antecedencia' => 0],
        'pg_relatorio' => ['rotulo' => 'PG: relatório não lançado', 'antecedencia' => 0],
        'pg_tema' => ['rotulo' => 'PG: tema novo', 'antecedencia' => 0],
        'ebd_sem_chamada' => ['rotulo' => 'EBD: aula sem chamada', 'antecedencia' => 0],
        'ebd_faltoso' => ['rotulo' => 'EBD: aluno faltoso', 'antecedencia' => 0],
        'contribuicao_mensal' => ['rotulo' => 'Lembrete mensal pedido no portal', 'antecedencia' => 0],
        'conta_vencendo' => ['rotulo' => 'Conta a pagar vencendo', 'antecedencia' => 3],
        'conta_atrasada' => ['rotulo' => 'Conta a pagar atrasada', 'antecedencia' => 0],
        'tarefa_atrasada' => ['rotulo' => 'Tarefa atrasada (até 3 avisos)', 'antecedencia' => 0],
    ];

    private const PARABENS = [
        'ligado' => false,
        'assunto' => 'Feliz aniversário, {primeiro_nome}!',
        'corpo' => '<p>Olá, {primeiro_nome}!</p><p>A Igreja Batista da Paz agradece a Deus pela sua vida. Feliz aniversário!</p>',
    ];

    /** @return array{ligado: bool, assunto: string, corpo: string} */
    public function parabens(): array
    {
        $salvo = $this->ler('parabens');

        return [
            'ligado' => (bool) ($salvo['ligado'] ?? self::PARABENS['ligado']),
            'assunto' => (string) ($salvo['assunto'] ?? self::PARABENS['assunto']),
            'corpo' => (string) ($salvo['corpo'] ?? self::PARABENS['corpo']),
        ];
    }

    /** @return array<string, array{rotulo: string, ligado: bool, antecedencia: int, canais: list<string>}> */
    public function lembretes(): array
    {
        $salvos = $this->ler('lembretes');
        $lista = [];

        foreach (self::TIPOS_DE_LEMBRETE as $tipo => $padrao) {
            $lista[$tipo] = [
                'rotulo' => $padrao['rotulo'],
                'ligado' => (bool) ($salvos[$tipo]['ligado'] ?? true),
                'antecedencia' => (int) ($salvos[$tipo]['antecedencia'] ?? $padrao['antecedencia']),
                'canais' => array_values($salvos[$tipo]['canais'] ?? ['portal']),
            ];
        }

        return $lista;
    }

    /** @param array<string, mixed> $valor */
    public function salvar(string $chave, array $valor): void
    {
        DB::table('comunicacao_configuracoes')->updateOrInsert(
            ['chave' => $chave],
            ['valor' => json_encode($valor, JSON_THROW_ON_ERROR), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /** @return array<string, mixed> */
    private function ler(string $chave): array
    {
        $valor = DB::table('comunicacao_configuracoes')->where('chave', $chave)->value('valor');

        return $valor === null ? [] : (array) json_decode((string) $valor, true, flags: JSON_THROW_ON_ERROR);
    }
}
