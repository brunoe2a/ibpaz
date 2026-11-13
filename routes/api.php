<?php

use App\Http\Controllers\Site\Api\CongregacoesController;
use App\Http\Controllers\Site\Api\ImagemController;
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

        // Fora do token e do envelope JSON: `<img src>` nao manda header. O
        // throttle `site-api` do grupo continua valendo.
        Route::get('imagens/{uuid}', ImagemController::class)
            ->whereUuid('uuid')
            ->withoutMiddleware(['site.resposta', 'site.token'])
            ->name('imagem');
    });
