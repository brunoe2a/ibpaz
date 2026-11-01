<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** O que aparece no sino do painel e do portal. */
class AvisoDoSistema extends Notification
{
    public function __construct(
        public readonly string $titulo,
        public readonly string $texto,
        public readonly ?string $url = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['titulo' => $this->titulo, 'texto' => $this->texto, 'url' => $this->url];
    }
}
