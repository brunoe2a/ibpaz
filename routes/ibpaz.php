<?php

use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas dos modulos do IBPaz
|--------------------------------------------------------------------------
|
| Cada modulo fica em um grupo com o middleware de permissao correspondente.
| A regra e sempre a mesma: `permission:{modulo}.{acao}` na rota, nunca so na
| tela — o `auth.can` do Inertia esconde botoes, ele nao protege nada.
|
*/

Route::middleware(['auth', 'verified', 'usuario.ativo'])->group(function (): void {
    // ----------------------------------------------------------------- Usuarios
    Route::prefix('usuarios')->name('usuarios.')->group(function (): void {
        Route::get('/', [UsuarioController::class, 'index'])
            ->middleware('permission:usuarios.visualizar')
            ->name('index');

        Route::post('/', [UsuarioController::class, 'store'])
            ->middleware('permission:usuarios.cadastrar')
            ->name('store');

        Route::put('{usuario}', [UsuarioController::class, 'update'])
            ->middleware('permission:usuarios.editar')
            ->name('update');

        Route::post('{usuario}/status', [UsuarioController::class, 'alternarStatus'])
            ->middleware('permission:usuarios.editar')
            ->name('status');

        Route::post('{usuario}/redefinir-senha', [UsuarioController::class, 'redefinirSenha'])
            ->middleware('permission:usuarios.editar')
            ->name('redefinir-senha');

        Route::delete('{usuario}', [UsuarioController::class, 'destroy'])
            ->middleware('permission:usuarios.deletar')
            ->name('destroy');
    });
});
