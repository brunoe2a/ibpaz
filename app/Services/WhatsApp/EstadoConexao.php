<?php

namespace App\Services\WhatsApp;

/**
 * Estado de uma instância da Evolution, como o app entende.
 *
 * `CONECTADO` exige número pareado: instância recém-criada nasce `open` SEM
 * `ownerJid`.
 *
 * Inconclusivos — nunca mudam estado nenhum (`inconclusivo()` é o ÚNICO
 * lugar que diz isso):
 * - `INDISPONIVEL`: não foi possível perguntar (rede, 5xx/429, credencial
 *   ausente);
 * - `RECONECTANDO`: `connecting` da Evolution — o Baileys reconectando
 *   sozinho uma sessão viva. Tratar como queda daria alarme falso e seguraria
 *   mensagens à toa; se a sessão realmente morrer, vem o `close`.
 */
final readonly class EstadoConexao
{
    public const CONECTADO = 'conectado';

    public const AGUARDANDO_QR = 'aguardando_qr';

    public const DESCONECTADO = 'desconectado';

    public const INEXISTENTE = 'inexistente';

    public const INDISPONIVEL = 'indisponivel';

    public const RECONECTANDO = 'reconectando';

    public function __construct(public string $estado, public ?string $numero = null) {}

    public function conectado(): bool
    {
        return $this->estado === self::CONECTADO;
    }

    /** Não dá para concluir nada: quem lê não muda estado, não avisa, não retém. */
    public function inconclusivo(): bool
    {
        return in_array($this->estado, [self::INDISPONIVEL, self::RECONECTANDO], true);
    }
}
