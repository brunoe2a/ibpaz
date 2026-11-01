<?php

namespace App\Services\Lembretes;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final readonly class Lembrete
{
    /** @param User|string $destinatario conta do sistema ou, sem conta, um e-mail */
    public function __construct(
        public Model $referencia,
        public User|string $destinatario,
        public string $titulo,
        public string $texto,
        public ?string $url = null,
        /** Separa avisos repetidos da mesma referencia, como cada dia de atraso. */
        public ?string $variante = null,
    ) {}
}
