<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Sistema interno: nao existe pagina publica. Quem chega na raiz vai para onde
// pode ir. O nome `home` fica porque o layout de auth referencia `home()`.
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/publico.php';
require __DIR__.'/ibpaz.php';
