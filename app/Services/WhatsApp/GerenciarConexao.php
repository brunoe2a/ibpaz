<?php

namespace App\Services\WhatsApp;

use App\Jobs\EnviarWhatsApp;
use App\Models\User;
use App\Models\WhatsAppConexao;
use App\Notifications\AvisoDoSistema;
use App\Support\Permissoes;
use Illuminate\Support\Str;

/** Estado e webhook de uma conexao. A tela, o webhook e o comando passam todos por aqui. */
class GerenciarConexao
{
    public function __construct(private readonly AgendaDeEnvio $agenda) {}

    public function cliente(WhatsAppConexao $conexao): ClienteDaEvolution
    {
        return new ClienteDaEvolution($conexao);
    }

    public function verificar(WhatsAppConexao $conexao): EstadoConexao
    {
        $estado = $this->cliente($conexao)->estado();
        $this->aplicar($conexao, $estado);

        return $estado;
    }

    /** Inconclusivo nao muda nada: oscilacao da Evolution nao e queda. */
    public function aplicar(WhatsAppConexao $conexao, EstadoConexao $estado): void
    {
        $conexao->forceFill(['ultima_verificacao_em' => now()]);

        if ($estado->inconclusivo()) {
            $conexao->save();

            return;
        }

        $estavaConectada = $conexao->conectada();

        $conexao->forceFill([
            'estado' => $estado->estado,
            'numero' => $estado->numero ?? $conexao->numero,
            'conectado_em' => $estado->conectado() && ! $estavaConectada ? now() : $conexao->conectado_em,
            'desconectado_em' => ! $estado->conectado() && $estavaConectada ? now() : $conexao->desconectado_em,
        ])->save();

        if ($estavaConectada && ! $estado->conectado()) {
            $this->avisarQueda($conexao);
        }

        if ($estado->conectado() && ! $estavaConectada) {
            $this->liberarRetidas($conexao);
        }
    }

    /** O token aparece aqui uma vez, a caminho da Evolution. No banco fica so o hash. */
    public function configurarWebhook(WhatsAppConexao $conexao): void
    {
        $token = Str::random(48);
        $url = $this->urlDoWebhook($conexao);

        $this->cliente($conexao)->configurarWebhook($url, $token);

        $conexao->forceFill([
            'webhook_token_hash' => hash('sha256', $token),
            'webhook_url' => $url,
            'webhook_eventos' => ClienteDaEvolution::assinaturaDosEventos(),
            'webhook_configurado_em' => now(),
        ])->save();
    }

    /** @return array{situacao: string, esperada: string, atual: string} */
    public function conferirWebhook(WhatsAppConexao $conexao): array
    {
        $atual = $this->cliente($conexao)->webhookAtual();
        $esperada = $this->urlDoWebhook($conexao);
        $eventos = array_map(fn (string $evento): string => strtoupper(str_replace('.', '_', $evento)), $atual['eventos']);

        $situacao = match (true) {
            $atual['url'] === '' => 'ausente',
            $atual['url'] !== $esperada || array_diff(ClienteDaEvolution::EVENTOS_DO_WEBHOOK, $eventos) !== [] => 'divergente',
            default => 'configurado',
        };

        return ['situacao' => $situacao, 'esperada' => $esperada, 'atual' => $atual['url']];
    }

    /** Parte do APP_URL, nunca do host da requisicao. */
    public function urlDoWebhook(WhatsAppConexao $conexao): string
    {
        return rtrim((string) config('app.url'), '/').route('webhooks.whatsapp', $conexao->instancia, false);
    }

    private function avisarQueda(WhatsAppConexao $conexao): void
    {
        $administradores = User::role(Permissoes::PAPEL_ADMINISTRADOR)->where('ativo', true)->get();

        foreach ($administradores as $administrador) {
            $administrador->notify(new AvisoDoSistema(
                "WhatsApp desconectado: {$conexao->nome}",
                'As mensagens ficam guardadas até o número voltar. Conecte de novo pela tela de conexões.',
                route('whatsapp.conexoes.index'),
            ));
        }
    }

    private function liberarRetidas(WhatsAppConexao $conexao): void
    {
        $retidas = $conexao->mensagens()->where('status', 'aguardando_conexao')->orderBy('id')->get();

        foreach ($retidas as $mensagem) {
            $horario = $this->agenda->reservar($conexao);
            $mensagem->update(['status' => 'pendente', 'agendada_para' => $horario]);
            EnviarWhatsApp::dispatch($mensagem->id)->delay($horario);
        }
    }
}
