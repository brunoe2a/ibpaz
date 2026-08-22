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

    // A ordem escrita aqui e so estetica — quem garante que
    // `sem-cabecalhos-limite` envolve o `throttle:*` e a prioridade fixada em
    // `bootstrap/app.php` (`prependToPriorityList`). Ver o comentario de
    // `EsconderCabecalhosDeLimite` para o motivo.
    Route::post('identificar', [PreCadastroPublicoController::class, 'identificar'])
        ->middleware(['sem-cabecalhos-limite', 'throttle:pre-cadastro-identificacao'])
        ->name('identificar');

    Route::get('ficha', [PreCadastroPublicoController::class, 'ficha'])->name('ficha');

    Route::post('ficha', [PreCadastroPublicoController::class, 'enviar'])
        ->middleware('throttle:pre-cadastro-envio')
        ->name('enviar');

    Route::get('recibo', [PreCadastroPublicoController::class, 'recibo'])->name('recibo');
});
