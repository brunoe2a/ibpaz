<?php

namespace App\Services\WhatsApp;

use App\Support\TelefoneWhatsApp;
use Illuminate\Support\Facades\Log;

/**
 * Payload do webhook da Evolution v2 reduzido ao que o app usa. A Evolution NÃO garante tipo nenhum, e
 * `(string)` num array vira "Array to string conversion" → 500 numa rota
 * pública. Tudo checado campo a campo; formato inesperado = `null`.
 */
final readonly class EventoDaEvolution
{
    public const CONEXAO = 'connection.update';

    public const MENSAGEM = 'messages.upsert';

    /** Mudança de status de mensagem ENVIADA (entregue, lida). */
    public const ATUALIZACAO = 'messages.update';

    /**
     * `status` do `messages.update` da Evolution v2 → status do registro.
     * A Evolution traduz o `WAMessageStatus` do Baileys (0 ERROR, 1 PENDING,
     * 2 SERVER_ACK, 3 DELIVERY_ACK, 4 READ, 5 PLAYED) para o nome; o número
     * cru também é aceito. Os demais não interessam ao rastreio.
     */
    private const STATUS_DA_ATUALIZACAO = [
        'DELIVERY_ACK' => 'entregue',
        'READ' => 'lida',
        'PLAYED' => 'lida',
        '3' => 'entregue',
        '4' => 'lida',
        '5' => 'lida',
    ];

    /** Status conhecidos que não mudam o rastreio: ignorados sem log. */
    private const STATUS_SEM_INTERESSE = ['ERROR', 'PENDING', 'SERVER_ACK', 'DELETED', '0', '1', '2'];

    public function __construct(
        public string $tipo,
        public ?string $estadoConexao = null,
        public ?string $mensagemId = null,
        public ?string $remetente = null,
        public bool $fromMe = false,
        public bool $ehGrupo = false,
        public ?string $texto = null,
        public ?string $statusDaMensagem = null,
    ) {}

    /** `event` normalizado (`MESSAGES_UPDATE` → `messages.update`); '' se ausente ou de tipo estranho. */
    public static function tipoDoEvento(mixed $event): string
    {
        return str_replace('_', '.', strtolower(self::texto($event) ?? ''));
    }

    /** @param  array<mixed>  $payload */
    public static function doPayload(array $payload): ?self
    {
        $tipo = self::tipoDoEvento($payload['event'] ?? null);
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        if ($tipo === self::CONEXAO) {
            $estado = self::texto($data['state'] ?? null);

            return $estado === null ? null : new self(self::CONEXAO, estadoConexao: $estado);
        }

        if ($tipo === self::ATUALIZACAO) {
            return self::atualizacao($data, $tipo);
        }

        if ($tipo !== self::MENSAGEM) {
            return null;
        }

        $key = $data['key'] ?? null;

        if (! is_array($key)) {
            return null;
        }

        $remoteJid = self::texto($key['remoteJid'] ?? null);
        $id = self::texto($key['id'] ?? null);

        if ($remoteJid === null || $id === null) {
            return null;
        }

        $mensagem = is_array($data['message'] ?? null) ? $data['message'] : [];
        $texto = self::textoDaMensagem($mensagem);

        // false: campo de texto presente com tipo inesperado — descarta.
        if ($texto === false) {
            return null;
        }

        return new self(
            tipo: self::MENSAGEM,
            mensagemId: $id,
            // LID: o telefone real vem no `remoteJidAlt`.
            remetente: self::texto($key['remoteJidAlt'] ?? null) ?? $remoteJid,
            fromMe: filter_var($key['fromMe'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ehGrupo: str_ends_with($remoteJid, '@g.us'),
            texto: $texto,
        );
    }

    /** Dígitos do JID (`5565...@s.whatsapp.net`, `...:12@...`) normalizados, ou `null` (LID sem Alt). */
    public function telefoneDoRemetente(): ?string
    {
        if ($this->remetente === null) {
            return null;
        }

        $usuario = explode(':', explode('@', $this->remetente)[0])[0];

        return TelefoneWhatsApp::normalizar($usuario);
    }

    /**
     * `messages.update` da Evolution v2: `data.keyId` (formato atual) ou
     * `data.key.id` (formato antigo), e `data.status`.
     *
     * @param  array<mixed>  $data
     */
    private static function atualizacao(array $data, string $tipo): ?self
    {
        if (array_is_list($data)) {
            return self::atualizacaoIgnorada('data em lista', $tipo, $data);
        }

        $key = is_array($data['key'] ?? null) ? $data['key'] : [];
        $id = self::texto($data['keyId'] ?? null) ?? self::texto($key['id'] ?? null);
        $status = $data['status'] ?? null;

        if ($id === null) {
            return self::atualizacaoIgnorada('sem id da mensagem', $tipo, $data);
        }

        if (! (is_string($status) || is_int($status))) {
            return self::atualizacaoIgnorada('status ausente ou de tipo inesperado', $tipo, $data);
        }

        $normalizado = strtoupper((string) $status);
        $mapeado = self::STATUS_DA_ATUALIZACAO[$normalizado] ?? null;

        if ($mapeado === null && ! in_array($normalizado, self::STATUS_SEM_INTERESSE, true)) {
            return self::atualizacaoIgnorada('status desconhecido: '.mb_substr($normalizado, 0, 30), $tipo, $data);
        }

        return $mapeado === null ? null : new self(self::ATUALIZACAO, mensagemId: $id, statusDaMensagem: $mapeado);
    }

    /**
     * Formato que o parser não reconhece: o webhook segue respondendo 200,
     * mas fica o rastro para diagnosticar na homologação. Só as CHAVES do
     * `data`, nunca valores (telefone, texto da conversa).
     *
     * @param  array<mixed>  $data
     */
    private static function atualizacaoIgnorada(string $motivo, string $tipo, array $data): null
    {
        Log::info('Webhook da Evolution: messages.update ignorado', [
            'motivo' => $motivo,
            'event' => $tipo,
            'chaves' => array_slice(array_map('strval', array_keys($data)), 0, 20),
        ]);

        return null;
    }

    private static function texto(mixed $valor): ?string
    {
        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    /**
     * @param  array<mixed>  $mensagem
     * @return string|null|false string = texto; null = sem texto (mídia); false = tipo inesperado
     */
    private static function textoDaMensagem(array $mensagem): string|null|false
    {
        if (array_key_exists('conversation', $mensagem)) {
            return self::campoDeTexto($mensagem['conversation']);
        }

        $extended = $mensagem['extendedTextMessage'] ?? null;

        if (! is_array($extended) || ! array_key_exists('text', $extended)) {
            return null;
        }

        return self::campoDeTexto($extended['text']);
    }

    private static function campoDeTexto(mixed $valor): string|null|false
    {
        if ($valor === null) {
            return null;
        }

        return is_string($valor) ? self::texto($valor) : false;
    }
}
