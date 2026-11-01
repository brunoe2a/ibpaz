<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('ibpaz:expirar-inscricoes')->hourly()->withoutOverlapping();
Schedule::command('ibpaz:estender-agenda')->monthlyOn(1, '03:30')->timezone('America/Cuiaba')->withoutOverlapping();
Schedule::command('ibpaz:verificar-whatsapp')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('ibpaz:disparar-lembretes')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('ibpaz:parabenizar-aniversariantes')->dailyAt('08:00')->timezone('America/Cuiaba')->withoutOverlapping();
Schedule::command('ibpaz:anonimizar-criancas')->dailyAt('04:15')->timezone('America/Cuiaba')->withoutOverlapping();
Schedule::command('ibpaz:limpar-observacoes-de-pg')->monthlyOn(2, '04:30')->timezone('America/Cuiaba')->withoutOverlapping();
Schedule::command('ibpaz:anonimizar-visitantes')->dailyAt('04:00')->timezone('America/Cuiaba')->withoutOverlapping();

// O servidor roda em UTC. Sem o fuso, o dump das 3h sairia a meia-noite em Cuiaba.
Schedule::timezone('America/Cuiaba')
    ->when(fn (): bool => (bool) config('ibpaz.backup.ativo'))
    ->withoutOverlapping()
    ->group(function (): void {
        Schedule::command('backup:clean')->dailyAt('02:30');
        Schedule::command('backup:run --only-db')->dailyAt('03:00');
        Schedule::command('backup:monitor')->dailyAt('09:00');
    });
