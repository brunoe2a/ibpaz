<?php

namespace App\Mail;

use App\Models\ContribuicaoPagamento;
use App\Services\Financeiro\DocumentosDeContribuicao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReciboDeContribuicaoEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ContribuicaoPagamento $pagamento) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Recibo da sua contribuição');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Recebemos sua contribuição. Obrigado! O recibo segue em anexo.</p>');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $contribuicao = $this->pagamento->contribuicao;

        if ($contribuicao === null) {
            return [];
        }

        return [Attachment::fromData(
            fn (): string => app(DocumentosDeContribuicao::class)->recibo($contribuicao, $this->pagamento->nome_informado)->output(),
            "recibo-{$contribuicao->id}.pdf",
        )->withMime('application/pdf')];
    }
}
