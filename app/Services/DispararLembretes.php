<?php

namespace App\Services;

use App\Contracts\FonteDeLembretes;
use App\Mail\LembreteEmail;
use App\Models\User;
use App\Models\WhatsAppConexao;
use App\Notifications\AvisoDoSistema;
use App\Services\Lembretes\AlunoFaltoso;
use App\Services\Lembretes\AulaSemChamada;
use App\Services\Lembretes\ContaAPagarAtrasada;
use App\Services\Lembretes\ContaAPagarVencendo;
use App\Services\Lembretes\ContatoDeAcompanhamento;
use App\Services\Lembretes\CultoEscalado;
use App\Services\Lembretes\EmprestimoDeBemAtrasado;
use App\Services\Lembretes\EscalaDaCozinha;
use App\Services\Lembretes\EventoProximo;
use App\Services\Lembretes\GarantiaDeBemVencendo;
use App\Services\Lembretes\HorarioNoGabinete;
use App\Services\Lembretes\Lembrete;
use App\Services\Lembretes\LembreteDeContribuicao;
use App\Services\Lembretes\RelatorioPgPendente;
use App\Services\Lembretes\TarefaAtrasada;
use App\Services\Lembretes\TarefaVencendo;
use App\Services\Lembretes\TemaDoPgDisponivel;
use App\Services\Lembretes\TombamentoParado;
use App\Services\Lembretes\VisitanteSemContato;
use App\Services\WhatsApp\EnfileirarWhatsApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * O motor. Grava em `lembretes_enviados` antes de entregar: com o unique, duas execucoes
 * que se cruzam nao mandam o mesmo lembrete, e so quem inseriu a linha envia.
 */
class DispararLembretes
{
    /** @var list<class-string<FonteDeLembretes>> */
    public const FONTES = [
        EventoProximo::class,
        EscalaDaCozinha::class,
        VisitanteSemContato::class,
        CultoEscalado::class,
        TarefaVencendo::class,
        TarefaAtrasada::class,
        ContaAPagarVencendo::class,
        ContaAPagarAtrasada::class,
        LembreteDeContribuicao::class,
        AulaSemChamada::class,
        AlunoFaltoso::class,
        RelatorioPgPendente::class,
        TemaDoPgDisponivel::class,
        HorarioNoGabinete::class,
        ContatoDeAcompanhamento::class,
        GarantiaDeBemVencendo::class,
        EmprestimoDeBemAtrasado::class,
        TombamentoParado::class,
    ];

    public function __construct(
        private readonly ConfiguracaoDeComunicacao $configuracao,
        private readonly EnfileirarWhatsApp $whatsapp,
    ) {}

    public function executar(): int
    {
        $regras = $this->configuracao->lembretes();
        $enviados = 0;

        foreach (self::FONTES as $classe) {
            $fonte = app($classe);
            $regra = $regras[$fonte->tipo()];

            if (! $regra['ligado']) {
                continue;
            }

            foreach ($fonte->devidos($regra['antecedencia']) as $lembrete) {
                foreach ($regra['canais'] as $canal) {
                    $enviados += $this->entregar($fonte->tipo(), $lembrete, $canal);
                }
            }
        }

        return $enviados;
    }

    private function entregar(string $tipo, Lembrete $lembrete, string $canal): int
    {
        $conta = $lembrete->destinatario instanceof User ? $lembrete->destinatario : null;
        $email = $conta !== null ? $conta->email : (string) $lembrete->destinatario;

        // Sem conta nao ha sino: a pessoa so pode ser avisada por e-mail.
        $canal = $conta === null ? 'email' : $canal;

        if ($canal === 'email' && blank($email)) {
            return 0;
        }

        $membro = $conta?->membro;

        if ($canal === 'whatsapp' && ($membro === null || blank($membro->celular) || $membro->whatsapp_optout_em !== null)) {
            return 0;
        }

        $inseridas = DB::table('lembretes_enviados')->insertOrIgnore([
            'tipo' => $lembrete->variante === null ? $tipo : "{$tipo}:{$lembrete->variante}",
            'referencia_type' => $lembrete->referencia->getMorphClass(),
            'referencia_id' => $lembrete->referencia->getKey(),
            'destinatario' => $conta !== null ? "user:{$conta->id}" : "email:{$email}",
            'canal' => $canal,
            'enviado_em' => now(),
        ]);

        if ($inseridas === 0) {
            return 0;
        }

        if ($canal === 'portal' && $conta !== null) {
            $conta->notify(new AvisoDoSistema($lembrete->titulo, $lembrete->texto, $lembrete->url));
        }

        if ($canal === 'email') {
            Mail::to((string) $email)->queue((new LembreteEmail($lembrete->titulo, $lembrete->texto))->onQueue('comunicacao'));
        }

        $conexao = $canal === 'whatsapp' ? WhatsAppConexao::principal() : null;

        if ($conexao !== null) {
            $this->whatsapp->enfileirar($conexao, $membro->celular, "{$lembrete->titulo}\n\n{$lembrete->texto}", $membro);
        }

        return 1;
    }
}
