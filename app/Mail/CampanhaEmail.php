<?php

namespace App\Mail;

use App\Models\CampanhaDestinatario;
use App\Support\TextoRico;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CampanhaEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CampanhaDestinatario $destinatario) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->destinatario->campanha->assunto);
    }

    public function content(): Content
    {
        $campanha = $this->destinatario->campanha;

        return new Content(view: 'mail.campanha', with: [
            'corpo' => TextoRico::preencher($campanha->corpo, $this->destinatario->nome, $campanha->congregacao?->nome),
            'descadastro' => $this->linkDeDescadastro(),
        ]);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => "<{$this->linkDeDescadastro()}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    private function linkDeDescadastro(): string
    {
        $tipo = $this->destinatario->membro_id !== null ? 'membro' : 'visitante';

        return URL::signedRoute('descadastro.mostrar', [
            'tipo' => $tipo,
            'id' => $this->destinatario->membro_id ?? $this->destinatario->visitante_id,
        ]);
    }
}
