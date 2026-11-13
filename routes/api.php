<?php

use App\Http\Controllers\Site\Api\CongregacoesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API publica de leitura do site institucional
|--------------------------------------------------------------------------
|
| Prefixo `api` vem do bootstrap. Sem sessao, sem CSRF, sem Inertia: so JSON
| autenticado por token (header Bearer). As proximas rotas do site entram
| neste grupo.
|
*/

Route::prefix('site/v1')
    ->name('api.site.')
    ->middleware(['site.resposta', 'throttle:site-api', 'site.token'])
    ->group(function (): void {
        Route::get('congregacoes', [CongregacoesController::class, 'index'])->name('congregacoes');
    });
