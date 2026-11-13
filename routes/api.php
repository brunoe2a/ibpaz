<?php

use App\Http\Controllers\Site\Api\AgendaController;
use App\Http\Controllers\Site\Api\BannersController;
use App\Http\Controllers\Site\Api\CongregacoesController;
use App\Http\Controllers\Site\Api\ImagemController;
use App\Http\Controllers\Site\Api\InstitucionalController;
use App\Http\Controllers\Site\Api\LiderancaController;
use App\Http\Controllers\Site\Api\MinisteriosController;
use App\Http\Controllers\Site\Api\PequenosGruposController;
use App\Http\Controllers\Site\Api\ProgramacaoSemanalController;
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

        // Tudo daqui ate o fim e por congregacao (`?congregacao=`, padrao a sede).
        Route::middleware('site.congregacao')->group(function (): void {
            Route::get('institucional', InstitucionalController::class)->name('institucional');
            Route::get('banners', BannersController::class)->name('banners');
            Route::get('lideranca', LiderancaController::class)->name('lideranca');
            Route::get('ministerios', MinisteriosController::class)->name('ministerios');
            Route::get('pequenos-grupos', PequenosGruposController::class)->name('pequenos-grupos');
            Route::get('programacao-semanal', ProgramacaoSemanalController::class)->name('programacao-semanal');
            Route::get('agenda', [AgendaController::class, 'index'])->name('agenda');
            Route::get('agenda/{programacao}', [AgendaController::class, 'show'])->where('programacao', '[0-9]{1,18}')->name('agenda.show');
        });

        // Fora do token e do envelope JSON: `<img src>` nao manda header. O
        // throttle `site-api` do grupo continua valendo.
        Route::get('imagens/{uuid}', ImagemController::class)
            ->whereUuid('uuid')
            ->withoutMiddleware(['site.resposta', 'site.token'])
            ->name('imagem');
    });
