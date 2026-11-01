<?php

namespace App\Services;

use App\Models\Recado;
use App\Models\User;

/** Recados e avisos de uma pessoa, para o sino, o dashboard e o portal. */
class MuralDoUsuario
{
    /** @return list<array<string, mixed>> */
    public function recados(User $usuario, int $limite = 5): array
    {
        $recados = Recado::query()
            ->noAr()
            ->paraUsuario($usuario)
            ->withExists(['leitores as lido' => fn ($q) => $q->whereKey($usuario->id)])
            ->orderByDesc('fixado')
            ->orderByDesc('inicio_em')
            ->limit($limite)
            ->get();

        return array_values($recados->map(fn (Recado $recado): array => [
            'id' => $recado->id,
            'titulo' => $recado->titulo,
            'corpo' => $recado->corpo,
            'fixado' => $recado->fixado,
            'lido' => (bool) $recado->getAttribute('lido'),
            'inicio_em' => $recado->inicio_em->format('Y-m-d'),
        ])->all());
    }

    public function naoLidos(User $usuario): int
    {
        $recados = Recado::query()
            ->noAr()
            ->paraUsuario($usuario)
            ->whereDoesntHave('leitores', fn ($q) => $q->whereKey($usuario->id))
            ->count();

        return $recados + $usuario->unreadNotifications()->count();
    }

    public function marcarTudoComoLido(User $usuario): void
    {
        $usuario->unreadNotifications->markAsRead();

        $ids = Recado::query()
            ->noAr()
            ->paraUsuario($usuario)
            ->whereDoesntHave('leitores', fn ($q) => $q->whereKey($usuario->id))
            ->pluck('id');

        $usuario->recadosLidos()->syncWithoutDetaching(
            $ids->mapWithKeys(fn (int $id): array => [$id => ['lido_em' => now()]])->all(),
        );
    }
}
