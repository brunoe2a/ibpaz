<?php

namespace App\Services;

use App\Models\EventoInscricao;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * O QR da credencial: `IBP1.{evento}.{inscricao}.{assinatura}`.
 *
 * Não há tabela de credenciais. O código é derivado da inscrição e assinado com
 * uma chave por evento, e quem decide se ele ainda vale é o status da inscrição
 * na portaria: cancelou, o QR para de abrir a porta sem precisar revogar nada.
 *
 * Correção de erro nível H porque o QR é lido de celular, com tela riscada e sol.
 * SVG na tela, porque não perde nitidez; PNG no e-mail e no PDF, porque o Gmail
 * não mostra SVG.
 */
class CredencialDoEvento
{
    private const VERSAO = 'IBP1';

    private const TAMANHO_DA_ASSINATURA = 16;

    public function codigo(EventoInscricao $inscricao): string
    {
        $base = self::VERSAO.'.'.$inscricao->evento_id.'.'.$inscricao->id;

        return $base.'.'.$this->assinatura($base, $inscricao->evento_id);
    }

    /** Devolve o id da inscrição se o código é legítimo e deste evento. */
    public function conferir(string $lido, int $eventoId): ?int
    {
        $partes = explode('.', trim($lido));

        if (count($partes) !== 4 || $partes[0] !== self::VERSAO
            || ! ctype_digit($partes[1]) || ! ctype_digit($partes[2])
            || (int) $partes[1] !== $eventoId) {
            return null;
        }

        $base = self::VERSAO.'.'.$partes[1].'.'.$partes[2];

        return hash_equals($this->assinatura($base, $eventoId), $partes[3]) ? (int) $partes[2] : null;
    }

    /** De qual evento o código diz ser, sem validar: serve só para explicar a recusa. */
    public function eventoDoCodigo(string $lido): ?int
    {
        $partes = explode('.', trim($lido));

        return count($partes) === 4 && $partes[0] === self::VERSAO && ctype_digit($partes[1])
            ? (int) $partes[1]
            : null;
    }

    public function svgDataUri(EventoInscricao $inscricao, int $tamanho = 320): string
    {
        $renderer = new ImageRenderer(new RendererStyle($tamanho, 1), new SvgImageBackEnd);

        return 'data:image/svg+xml;base64,'.base64_encode($this->escrever($renderer, $inscricao));
    }

    public function png(EventoInscricao $inscricao, int $tamanho = 360): string
    {
        return $this->escrever(new GDLibRenderer($tamanho, 1), $inscricao);
    }

    private function escrever(ImageRenderer|GDLibRenderer $renderer, EventoInscricao $inscricao): string
    {
        return (new Writer($renderer))->writeString(
            $this->codigo($inscricao),
            Encoder::DEFAULT_BYTE_MODE_ECODING,
            ErrorCorrectionLevel::H(),
        );
    }

    /**
     * A chave por evento é o que faz o QR de um evento não abrir outro. Trocar a
     * `APP_KEY` invalida os QR já enviados.
     */
    private function assinatura(string $base, int $eventoId): string
    {
        $chave = hash_hmac('sha256', 'credencial:'.$eventoId, (string) config('app.key'));

        return substr(hash_hmac('sha256', $base, $chave), 0, self::TAMANHO_DA_ASSINATURA);
    }
}
