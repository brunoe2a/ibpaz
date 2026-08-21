<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Quem esta preenchendo a ficha publica, guardado em sessao.
 *
 * Guarda o **minimo**: o CPF que a pessoa digitou, a data que ela declarou, e
 * — so quando a conferencia bateu — o vinculo com a ficha existente. Nunca o
 * nome, o endereco ou qualquer outro dado: se a conferencia falhou, nao ha
 * nada de terceiro na sessao para vazar.
 *
 * Expira em 30 minutos. Uma ficha longa deixada aberta num computador
 * compartilhado nao pode continuar valendo horas depois.
 */
class IdentidadePublica
{
    public const CHAVE = 'pre_cadastro.identidade';

    private const MINUTOS = 30;

    public function __construct(
        public readonly string $cpf,
        public readonly string $dataNascimento,
        public readonly ?int $membroId,
        public readonly ?int $preCadastroId,
        public readonly int $expiraEm,
    ) {}

    public static function nova(string $cpf, string $dataNascimento, ?int $membroId, ?int $preCadastroId): self
    {
        return new self(
            cpf: $cpf,
            dataNascimento: $dataNascimento,
            membroId: $membroId,
            preCadastroId: $preCadastroId,
            expiraEm: now()->addMinutes(self::MINUTOS)->getTimestamp(),
        );
    }

    public static function daSessao(Request $request): ?self
    {
        /** @var array<string, mixed>|null $guardado */
        $guardado = $request->session()->get(self::CHAVE);

        if (! is_array($guardado)) {
            return null;
        }

        $identidade = new self(
            cpf: (string) ($guardado['cpf'] ?? ''),
            dataNascimento: (string) ($guardado['data_nascimento'] ?? ''),
            membroId: isset($guardado['membro_id']) ? (int) $guardado['membro_id'] : null,
            preCadastroId: isset($guardado['pre_cadastro_id']) ? (int) $guardado['pre_cadastro_id'] : null,
            expiraEm: (int) ($guardado['expira_em'] ?? 0),
        );

        if ($identidade->cpf === '' || $identidade->expiraEm < now()->getTimestamp()) {
            $request->session()->forget(self::CHAVE);

            return null;
        }

        return $identidade;
    }

    public function guardar(Request $request): void
    {
        $request->session()->put(self::CHAVE, [
            'cpf' => $this->cpf,
            'data_nascimento' => $this->dataNascimento,
            'membro_id' => $this->membroId,
            'pre_cadastro_id' => $this->preCadastroId,
            'expira_em' => $this->expiraEm,
        ]);
    }

    /** A conferencia bateu: a ficha existente pode ser mostrada. */
    public function conferida(): bool
    {
        return $this->membroId !== null || $this->preCadastroId !== null;
    }
}
