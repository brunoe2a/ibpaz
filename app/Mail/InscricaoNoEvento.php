<?php

namespace App\Mail;

use App\Enums\StatusInscricao;
use App\Models\EventoInscricao;
use App\Services\CredencialDoEvento;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InscricaoNoEvento extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly EventoInscricao $inscricao,
    ) {}

    public function envelope(): Envelope
    {
        $nome = $this->inscricao->evento->nome;

        return new Envelope(
            subject: $this->inscricao->status === StatusInscricao::Confirmada
                ? "Inscrição confirmada: {$nome}"
                : "Falta o pagamento da sua inscrição: {$nome}",
        );
    }

    public function content(): Content
    {
        $confirmada = $this->inscricao->status === StatusInscricao::Confirmada;

        return new Content(view: 'mail.inscricao-evento', with: [
            'evento' => $this->inscricao->evento,
            'confirmada' => $confirmada,
            'qr' => $confirmada ? app(CredencialDoEvento::class)->png($this->inscricao) : null,
            'prazo' => $this->inscricao->pagamento_expira_em,
            'link' => route('inscricao-evento.acompanhar', $this->inscricao->token),
        ]);
    }
}
