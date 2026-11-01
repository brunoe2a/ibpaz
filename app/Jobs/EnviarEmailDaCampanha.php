<?php

namespace App\Jobs;

use App\Enums\StatusCampanha;
use App\Mail\CampanhaEmail;
use App\Models\CampanhaDestinatario;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EnviarEmailDaCampanha implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $destinatarioId)
    {
        $this->onQueue('comunicacao');
    }

    public function handle(): void
    {
        // Reivindica a linha: dois workers, ou job repetido, nao mandam duas vezes.
        $reivindicada = CampanhaDestinatario::query()
            ->whereKey($this->destinatarioId)
            ->where('status', 'pendente')
            ->update(['status' => 'enviando']);

        if ($reivindicada === 0) {
            return;
        }

        $destinatario = CampanhaDestinatario::query()->with('campanha.congregacao')->findOrFail($this->destinatarioId);
        $campanha = $destinatario->campanha;

        if ($campanha->status !== StatusCampanha::Enviando) {
            $destinatario->update(['status' => 'ignorado', 'motivo' => 'interrompida']);

            return;
        }

        try {
            Mail::to((string) $destinatario->endereco)->send(new CampanhaEmail($destinatario));
            $destinatario->update(['status' => 'enviado', 'enviado_em' => now()]);
        } catch (Throwable $erro) {
            report($erro);
            $destinatario->update(['status' => 'falhou', 'erro' => mb_substr($erro->getMessage(), 0, 500)]);
        }

        $campanha->encerrarSeTerminou();
    }
}
