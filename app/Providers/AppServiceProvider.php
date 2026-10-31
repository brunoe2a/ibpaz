<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureEmailsDeAcesso();
    }

    /**
     * Textos em português dos e-mails que o Laravel envia sozinho.
     *
     * Sem isto, redefinição de senha e verificação de e-mail saem com o texto
     * em inglês do framework. O visual (logo, cores, rodapé) vem do tema em
     * `resources/views/vendor/mail` e `vendor/notifications`.
     */
    protected function configureEmailsDeAcesso(): void
    {
        ResetPassword::toMailUsing(function (User $notifiable, string $token): MailMessage {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $minutos = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('Redefinir sua senha no sistema da IBPaz')
                ->greeting(self::saudacao($notifiable))
                ->line('Recebemos um pedido para trocar a senha da sua conta no sistema da Igreja Batista da Paz. Para escolher uma nova, use o botão abaixo.')
                ->action('Redefinir senha', $url)
                ->line("O link vale por {$minutos} minutos. Depois disso, é só pedir outro na tela de login.")
                ->line('Se você não pediu a troca, pode ignorar este e-mail. Sua senha continua a mesma.');
        });

        VerifyEmail::toMailUsing(function (object $notifiable, string $url): MailMessage {
            $minutos = config('auth.verification.expire', 60);

            return (new MailMessage)
                ->subject('Confirme seu e-mail no sistema da IBPaz')
                ->greeting(self::saudacao($notifiable))
                ->line('Falta só confirmar que este e-mail é seu. Use o botão abaixo para concluir.')
                ->action('Confirmar e-mail', $url)
                ->line("O link vale por {$minutos} minutos.")
                ->line('Se você não reconhece este cadastro, ignore esta mensagem ou procure a secretaria da igreja.');
        });
    }

    /** "Olá, Maria." com o primeiro nome; "Olá!" quando a conta não tem nome. */
    private static function saudacao(object $notifiable): string
    {
        $nome = Str::of((string) ($notifiable->name ?? ''))->trim()->before(' ')->toString();

        return $nome === '' ? 'Olá!' : "Olá, {$nome}.";
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
