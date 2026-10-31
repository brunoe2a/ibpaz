<?php

namespace Tests\Feature\Seguranca;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Tests\TestCase;

/**
 * O backup real foi exercitado contra MySQL 8 e S3, com restauracao, como conta o
 * `docs/deploy.md`. Aqui fica o que nao pode mudar sem alguem perceber.
 */
class BackupTest extends TestCase
{
    /** @return list<Event> */
    private function agendados(): array
    {
        return array_values(array_filter(
            app(Schedule::class)->events(),
            fn (Event $evento): bool => str_contains((string) $evento->command, 'backup:'),
        ));
    }

    private function agendado(string $comando): Event
    {
        foreach ($this->agendados() as $evento) {
            if (str_contains((string) $evento->command, $comando)) {
                return $evento;
            }
        }

        $this->fail("Comando {$comando} fora do agendamento.");
    }

    public function test_dump_diario_as_tres_de_cuiaba(): void
    {
        $evento = $this->agendado('backup:run');

        $this->assertStringContainsString('--only-db', (string) $evento->command);
        $this->assertSame('0 3 * * *', $evento->expression);
        $this->assertSame('America/Cuiaba', (string) $evento->timezone);
    }

    public function test_limpeza_e_monitor_tambem_estao_agendados(): void
    {
        $this->assertSame('America/Cuiaba', (string) $this->agendado('backup:clean')->timezone);
        $this->assertSame('America/Cuiaba', (string) $this->agendado('backup:monitor')->timezone);
    }

    public function test_agendamento_so_roda_com_o_backup_ligado(): void
    {
        $eventos = $this->agendados();

        $this->assertCount(3, $eventos);

        config(['ibpaz.backup.ativo' => false]);

        foreach ($eventos as $evento) {
            $this->assertFalse($evento->filtersPass($this->app), (string) $evento->command);
        }

        config(['ibpaz.backup.ativo' => true]);

        foreach ($eventos as $evento) {
            $this->assertTrue($evento->filtersPass($this->app), (string) $evento->command);
        }
    }

    public function test_backup_leva_so_o_banco_e_fica_fora_da_vps(): void
    {
        $this->assertSame([], config('backup.backup.source.files.include'));
        $this->assertSame(['mysql'], config('backup.backup.source.databases'));
        $this->assertSame(['backups'], config('backup.backup.destination.disks'));
        $this->assertSame('s3', config('filesystems.disks.backups.driver'));
        $this->assertSame('backups', config('filesystems.disks.backups.root'));
    }

    public function test_dump_usa_a_ca_informada_sem_dispensar_a_conferencia(): void
    {
        $_ENV['BACKUP_MYSQL_SSL_CA'] = $_SERVER['BACKUP_MYSQL_SSL_CA'] = '/etc/ibpaz/mysql-ca.pem';

        try {
            $comCa = (require config_path('database.php'))['connections']['mysql']['dump']['add_extra_option'];
        } finally {
            unset($_ENV['BACKUP_MYSQL_SSL_CA'], $_SERVER['BACKUP_MYSQL_SSL_CA']);
        }

        $semCa = (require config_path('database.php'))['connections']['mysql']['dump']['add_extra_option'];

        $this->assertSame("--no-tablespaces --ssl-ca='/etc/ibpaz/mysql-ca.pem'", $comCa);
        $this->assertSame('--no-tablespaces', $semCa);
        $this->assertStringNotContainsString('skip-ssl', $comCa);
    }

    public function test_retencao_e_de_trinta_dias(): void
    {
        $estrategia = config('backup.cleanup.default_strategy');

        $this->assertSame(30, $estrategia['keep_all_backups_for_days']);
        $this->assertSame(0, $estrategia['keep_daily_backups_for_days']);
        $this->assertSame(0, $estrategia['keep_weekly_backups_for_weeks']);
        $this->assertSame(0, $estrategia['keep_monthly_backups_for_months']);
        $this->assertSame(0, $estrategia['keep_yearly_backups_for_years']);
    }

    public function test_so_a_falha_manda_e_mail(): void
    {
        $avisos = config('backup.notifications.notifications');

        $this->assertSame(['mail'], $avisos[BackupHasFailedNotification::class]);
        $this->assertSame([], $avisos[BackupWasSuccessfulNotification::class]);
    }
}
