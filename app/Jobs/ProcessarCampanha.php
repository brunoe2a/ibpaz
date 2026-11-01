<?php

namespace App\Jobs;

use App\Enums\StatusCampanha;
use App\Models\Campanha;
use App\Models\CampanhaDestinatario;
use App\Models\WhatsAppMensagem;
use App\Services\PublicoDaComunicacao;
use App\Services\WhatsApp\EnfileirarWhatsApp;
use App\Support\TelefoneWhatsApp;
use App\Support\TextoRico;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Fotografa o publico e despacha um job por pessoa. O unique de
 * `campanha_destinatarios` e o `status` fazem rodar de novo nao reenviar a ninguem.
 */
class ProcessarCampanha implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $campanhaId)
    {
        $this->onQueue('comunicacao');
    }

    public function handle(PublicoDaComunicacao $publico, EnfileirarWhatsApp $envio): void
    {
        $campanha = Campanha::query()->find($this->campanhaId);

        if ($campanha === null || ! in_array($campanha->status, [StatusCampanha::Agendada, StatusCampanha::Enviando], true)) {
            return;
        }

        $remetente = $campanha->remetente;

        if ($remetente === null) {
            $campanha->update(['status' => StatusCampanha::Cancelada]);

            return;
        }

        $campanha->update(['status' => StatusCampanha::Enviando, 'iniciada_em' => $campanha->iniciada_em ?? now()]);

        $filtros = [...$campanha->publico];

        if ($campanha->congregacao_id !== null) {
            $filtros['congregacao_id'] = $campanha->congregacao_id;
        }

        $porWhatsApp = $campanha->canal === 'whatsapp';
        $contato = $porWhatsApp ? 'celular' : 'email';
        $optout = $porWhatsApp ? 'optout_whatsapp' : 'optout_email';

        foreach ($publico->resolver($filtros, $remetente) as $pessoa) {
            $sem = blank($pessoa[$contato])
                || ($porWhatsApp && TelefoneWhatsApp::normalizar($pessoa['celular']) === null);
            $saiu = $pessoa[$optout];

            CampanhaDestinatario::query()->firstOrCreate(
                ['campanha_id' => $campanha->id, "{$pessoa['tipo']}_id" => $pessoa['id']],
                [
                    'nome' => $pessoa['nome'],
                    'endereco' => $pessoa[$contato],
                    'status' => $sem || $saiu ? 'ignorado' : 'pendente',
                    'motivo' => $sem ? 'sem_contato' : ($saiu ? 'optout' : null),
                ],
            );
        }

        if ($porWhatsApp) {
            $this->enfileirarNoWhatsApp($campanha, $envio);
        } else {
            $intervalo = 60 / max(1, (int) config('ibpaz.comunicacao.emails_por_minuto'));

            $campanha->destinatarios()->where('status', 'pendente')->pluck('id')
                ->each(fn (int $id, int $ordem) => EnviarEmailDaCampanha::dispatch($id)
                    ->delay(now()->addSeconds((int) ceil($ordem * $intervalo))));
        }

        $campanha->encerrarSeTerminou();
    }

    /** So entra quem ainda nao tem mensagem: rodar de novo nao reenfileira ninguem. */
    private function enfileirarNoWhatsApp(Campanha $campanha, EnfileirarWhatsApp $envio): void
    {
        $conexao = $campanha->conexao;

        if ($conexao === null) {
            $campanha->destinatarios()->where('status', 'pendente')->update(['status' => 'falhou', 'erro' => 'Conexão removida.']);

            return;
        }

        $pendentes = $campanha->destinatarios()
            ->where('status', 'pendente')
            ->whereNotIn('id', WhatsAppMensagem::query()
                ->where('origem_type', (new CampanhaDestinatario)->getMorphClass())
                ->select('origem_id'))
            ->with(['membro', 'visitante'])
            ->get();

        foreach ($pendentes as $linha) {
            $envio->enfileirar(
                $conexao,
                $linha->endereco,
                TextoRico::preencherSimples($campanha->corpo, $linha->nome, $campanha->congregacao?->nome),
                $linha->pessoa(),
                $linha,
            );
        }
    }
}
