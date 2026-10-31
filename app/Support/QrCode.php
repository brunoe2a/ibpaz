<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Correcao de erro nivel H porque o QR e lido de celular, com tela riscada e sol.
 */
final class QrCode
{
    public static function svgDataUri(string $conteudo, int $tamanho = 320): string
    {
        $renderer = new ImageRenderer(new RendererStyle($tamanho, 1), new SvgImageBackEnd);

        return 'data:image/svg+xml;base64,'.base64_encode(self::escrever($renderer, $conteudo));
    }

    public static function png(string $conteudo, int $tamanho = 360): string
    {
        return self::escrever(new GDLibRenderer($tamanho, 1), $conteudo);
    }

    private static function escrever(ImageRenderer|GDLibRenderer $renderer, string $conteudo): string
    {
        return (new Writer($renderer))->writeString(
            $conteudo,
            Encoder::DEFAULT_BYTE_MODE_ECODING,
            ErrorCorrectionLevel::H(),
        );
    }
}
