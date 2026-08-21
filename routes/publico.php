<?php

use App\Http\Controllers\PreCadastroPublicoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas publicas
|--------------------------------------------------------------------------
|
| **Este e o unico arquivo de rotas do IBPaz que roda sem autenticacao.** Tudo
| aqui e alcancavel por qualquer pessoa na internet — pensar duas vezes antes
| de acrescentar rota neste arquivo, e nunca mover rota existente para ca sem
| revisar o que ela expoe.
|
| Continua valendo o grupo `web` (sessao, CSRF e os cabecalhos de seguranca do
| `CabecalhosDeSeguranca`), porque este arquivo e incluido pelo `web.php`.
|
| Os limitadores estao em FortifyServiceProvider::configureRateLimiting().
|
*/

Route::prefix('pre-cadastro')->name('pre-cadastro.')->group(function (): void {
    Route::get('/', [PreCadastroPublicoController::class, 'inicio'])->name('inicio');

    Route::post('identificar', [PreCadastroPublicoController::class, 'identificar'])
        ->middleware('throttle:pre-cadastro-identificacao')
        ->name('identificar');

    Route::get('ficha', [PreCadastroPublicoController::class, 'ficha'])->name('ficha');
});
