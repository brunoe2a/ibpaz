<?php

namespace App\Services\Infantil;

use App\Models\Membro;
use App\Support\QrCode;

/**
 * QR do responsavel: `IBK1.{membro}.{assinatura}`, na ideia da `CredencialDoEvento`, com
 * chave propria. Nao carrega autorizacao nenhuma: quem decide e `pode_retirar`, lido na
 * hora. Tirou a permissao, o QR para de valer sem precisar revogar nada.
 */
class CredencialDoResponsavel
{
    private const VERSAO = 'IBK1';

    private const TAMANHO_DA_ASSINATURA = 20;

    public function codigo(Membro $membro): string
    {
        $base = self::VERSAO.'.'.$membro->id;

        return $base.'.'.$this->assinatura($base);
    }

    public function conferir(string $lido): ?int
    {
        $partes = explode('.', trim($lido));

        if (count($partes) !== 3 || $partes[0] !== self::VERSAO || ! ctype_digit($partes[1])) {
            return null;
        }

        return hash_equals($this->assinatura($partes[0].'.'.$partes[1]), $partes[2]) ? (int) $partes[1] : null;
    }

    public function svgDataUri(Membro $membro): string
    {
        return QrCode::svgDataUri($this->codigo($membro));
    }

    private function assinatura(string $base): string
    {
        $chave = hash_hmac('sha256', 'credencial-infantil', (string) config('app.key'));

        return substr(hash_hmac('sha256', $base, $chave), 0, self::TAMANHO_DA_ASSINATURA);
    }
}
