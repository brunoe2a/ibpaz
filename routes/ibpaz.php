<?php

use App\Http\Controllers\CongregacaoController;
use App\Http\Controllers\MembroController;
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

    // ------------------------------------------------------------ Congregacoes
    Route::prefix('congregacoes')->name('congregacoes.')->group(function (): void {
        Route::get('/', [CongregacaoController::class, 'index'])
            ->middleware('permission:congregacoes.visualizar')
            ->name('index');

        Route::post('/', [CongregacaoController::class, 'store'])
            ->middleware('permission:congregacoes.cadastrar')
            ->name('store');

        Route::put('{congregacao}', [CongregacaoController::class, 'update'])
            ->middleware('permission:congregacoes.editar')
            ->name('update');

        Route::delete('{congregacao}', [CongregacaoController::class, 'destroy'])
            ->middleware('permission:congregacoes.deletar')
            ->name('destroy');
    });

    // ----------------------------------------------------------------- Membros
    Route::prefix('membros')->name('membros.')->group(function (): void {
        Route::get('/', [MembroController::class, 'index'])
            ->middleware('permission:membros.visualizar')
            ->name('index');

        Route::get('exportar', [MembroController::class, 'exportarExcel'])
            ->middleware('permission:membros.visualizar')
            ->name('exportar');

        Route::get('novo', [MembroController::class, 'create'])
            ->middleware('permission:membros.cadastrar')
            ->name('create');

        Route::post('/', [MembroController::class, 'store'])
            ->middleware('permission:membros.cadastrar')
            ->name('store');

        Route::get('{membro}', [MembroController::class, 'show'])
            ->middleware('permission:membros.visualizar')
            ->name('show');

        Route::get('{membro}/ficha', [MembroController::class, 'fichaPdf'])
            ->middleware('permission:membros.visualizar')
            ->name('ficha');

        Route::get('{membro}/editar', [MembroController::class, 'edit'])
            ->middleware('permission:membros.editar')
            ->name('edit');

        Route::put('{membro}', [MembroController::class, 'update'])
            ->middleware('permission:membros.editar')
            ->name('update');

        Route::post('{membro}/status', [MembroController::class, 'alterarStatus'])
            ->middleware('permission:membros.editar')
            ->name('status');

        Route::delete('{membro}', [MembroController::class, 'destroy'])
            ->middleware('permission:membros.deletar')
            ->name('destroy');
    });
});
