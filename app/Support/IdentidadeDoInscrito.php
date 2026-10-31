<?php

namespace App\Support;

use App\Models\Evento;
use Illuminate\Http\Request;

/**
 * Quem passou pela identificação de um evento, guardado em sessão por 30 minutos.
 *
 * O CPF não fica aqui: basta o HMAC para barrar a inscrição repetida, e o nome
 * do membro é lido da ficha na hora em que precisa aparecer.
 */
class IdentidadeDoInscrito
{
    private const MINUTOS = 30;

    public function __construct(
        public readonly string $documentoHash,
        public readonly ?int $membroId,
        public readonly int $expiraEm,
    ) {}

    public static function nova(string $cpf, string $dataNascimento, ?int $membroId): self
    {
        return new self(
            documentoHash: hash_hmac('sha256', $cpf.'|'.$dataNascimento, (string) config('app.key')),
            membroId: $membroId,
            expiraEm: now()->addMinutes(self::MINUTOS)->getTimestamp(),
        );
    }

    public static function daSessao(Request $request, Evento $evento): ?self
    {
        /** @var array<string, mixed>|null $guardado */
        $guardado = $request->session()->get(self::chave($evento));

        if (! is_array($guardado) || (int) ($guardado['expira_em'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::chave($evento));

            return null;
        }

        return new self(
            documentoHash: (string) $guardado['documento_hash'],
            membroId: isset($guardado['membro_id']) ? (int) $guardado['membro_id'] : null,
            expiraEm: (int) $guardado['expira_em'],
        );
    }

    public function guardar(Request $request, Evento $evento): void
    {
        $request->session()->put(self::chave($evento), [
            'documento_hash' => $this->documentoHash,
            'membro_id' => $this->membroId,
            'expira_em' => $this->expiraEm,
        ]);
    }

    public static function esquecer(Request $request, Evento $evento): void
    {
        $request->session()->forget(self::chave($evento));
    }

    public static function chave(Evento $evento): string
    {
        return 'inscricao_evento.'.$evento->id;
    }
}
