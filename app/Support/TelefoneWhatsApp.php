<?php

namespace App\Support;

/**
 * Telefone em formato internacional só de dígitos, do jeito que a Evolution API
 * espera (`5565999998888`).
 *
 * ## Recusa em vez de adivinhar
 *
 * `membros.celular` guarda dígitos, mas telefone importado de planilha pode vir
 * de qualquer jeito: `(65) 99999-8888`, `+55 65 9 9999-8888`.
 *
 * Quando o que sobra não é reconhecível com segurança, esta classe devolve
 * `null`, e quem chama trata como **sem canal** — cadastro incompleto, não
 * falha do sistema. Isso é deliberado: DDD chutado ou nono dígito inventado
 * entregam mensagem da igreja a um desconhecido.
 */
final class TelefoneWhatsApp
{
    /** DDI do Brasil — único país atendido hoje. */
    private const DDI_BR = '55';

    public static function normalizar(?string $bruto): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $bruto) ?? '';

        // 10 = DDD + 8 dígitos (fixo ou celular antigo); 11 = DDD + 9 dígitos.
        // Sem DDD não há como saber a cidade, e chutar o DDD da igreja
        // mandaria a mensagem para um assinante de outra pessoa.
        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            return self::DDI_BR.$digitos;
        }

        // Já veio com DDI: 12 = 55 + DDD + 8; 13 = 55 + DDD + 9.
        if ((strlen($digitos) === 12 || strlen($digitos) === 13) && str_starts_with($digitos, self::DDI_BR)) {
            return $digitos;
        }

        return null;
    }

    /**
     * O mesmo assinante com e sem o nono dígito — para COMPARAR, nunca para
     * enviar. Cadastro antigo guarda `65 9999-8888`, o WhatsApp devolve
     * `5565999998888`; o opt-out de um tem de valer para o outro.
     *
     * Só celular (assinante começando em 6–9) ganha variante; fixo não.
     *
     * @return list<string>
     */
    public static function variantes(string $normalizado): array
    {
        $ddd = substr($normalizado, 2, 2);
        $assinante = substr($normalizado, 4);

        if (strlen($assinante) === 9 && $assinante[0] === '9') {
            return [$normalizado, self::DDI_BR.$ddd.substr($assinante, 1)];
        }

        if (strlen($assinante) === 8 && in_array($assinante[0], ['6', '7', '8', '9'], true)) {
            return [$normalizado, self::DDI_BR.$ddd.'9'.$assinante];
        }

        return [$normalizado];
    }
}
