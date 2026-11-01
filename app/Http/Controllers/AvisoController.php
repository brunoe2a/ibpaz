<?php

namespace App\Http\Controllers;

use App\Services\MuralDoUsuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Response;

/** A tela do sino, igual para o painel e para o portal. Abrir marca como lido. */
class AvisoController extends Controller
{
    public function index(Request $request, MuralDoUsuario $mural): Response
    {
        $usuario = $request->user();

        $tela = inertia('Avisos/Index', [
            'recados' => $mural->recados($usuario, 30),
            'avisos' => $usuario->notifications()
                ->latest()
                ->limit(50)
                ->get()
                ->map(fn (DatabaseNotification $aviso): array => [
                    'id' => $aviso->id,
                    'titulo' => $aviso->data['titulo'] ?? '',
                    'texto' => $aviso->data['texto'] ?? '',
                    'url' => $aviso->data['url'] ?? null,
                    'data' => $aviso->created_at?->toIso8601String(),
                    'lido' => $aviso->read_at !== null,
                ])
                ->all(),
        ]);

        $mural->marcarTudoComoLido($usuario);

        return $tela;
    }

    public function limpar(Request $request): RedirectResponse
    {
        $request->user()->notifications()->whereNotNull('read_at')->delete();

        return back();
    }
}
