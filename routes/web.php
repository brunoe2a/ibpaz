<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// A raiz do sistema continua sempre redirecionando — quem chega aqui vai para
// onde pode ir. O nome `home` fica porque o layout de auth referencia `home()`.
// A unica excecao publica do sistema e o link de pre-cadastro, em
// `routes/publico.php` (Task 12) — nao esta pendurado na raiz.
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['noindex', 'auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/publico.php';
require __DIR__.'/ibpaz.php';
