<?php

namespace App\Mail;

use App\Models\Membro;
use App\Support\TextoRico;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ParabensEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Membro $membro,
        public readonly string $assunto,
        public readonly string $corpo,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: strip_tags(TextoRico::preencher($this->assunto, $this->membro->nome, null)));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.simples', with: [
            'corpo' => TextoRico::preencher($this->corpo, $this->membro->nome, $this->membro->congregacao?->nome),
        ]);
    }
}
