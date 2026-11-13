<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\ContribuicaoPagamento;
use App\Models\SiteToken;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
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
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        /* @chisel-email-verification */
        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));
        /* @end-chisel-email-verification */

        /* @chisel-2fa */
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));
        /* @end-chisel-2fa */

        /* @chisel-password-confirmation */
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
        /* @end-chisel-password-confirmation */
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        /* @chisel-2fa */
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
        /* @end-chisel-2fa */

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // Escrita dos modulos do IBPaz. O teto e alto de proposito: a secretaria
        // cadastrando uma turma de batismo inteira dispara muitos POSTs
        // seguidos e nao pode esbarrar no limite. Serve contra script, nao
        // contra gente trabalhando.
        RateLimiter::for('escrita', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Galeria: uma tela de album pede dezenas de fotos de uma vez, e a fila de
        // envio faz dois POSTs por foto. Segura script, nao quem esta navegando.
        RateLimiter::for('galeria', function (Request $request) {
            return Limit::perMinute(1200)->by($request->user()?->id ?: $request->ip());
        });

        // Relatorios e PDFs sao as rotas mais caras do sistema — cada uma monta
        // o documento inteiro na memoria. Um F5 preso aqui derruba o container.
        RateLimiter::for('relatorios', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        // API de leitura do site. No modo proxy recomendado, toda visita chega do IP do
        // servidor do site: com token ativo, o teto e do token (pelo hash, para o texto
        // nao virar chave de cache). Token ausente, inventado ou revogado cai no teto
        // por IP: sem a conferencia, trocar o token a cada requisicao daria um balde
        // novo por tentativa e escaparia do limite.
        RateLimiter::for('site-api', function (Request $request) {
            $token = $request->bearerToken();
            $hash = $token !== null && $token !== '' ? hash('sha256', $token) : null;

            return $hash !== null && SiteToken::query()->ativos()->where('token_hash', $hash)->exists()
                ? Limit::perMinute(600)->by('site-token:'.$hash)
                : Limit::perMinute(60)->by('site-ip:'.$request->ip());
        });

        // Imagens do site: `<img src>` nao manda token, e uma pagina pede varias de uma
        // vez. Teto proprio por IP, separado do da API.
        RateLimiter::for('site-imagens', function (Request $request) {
            return Limit::perMinute(1200)->by('site-imagem:'.$request->ip());
        });

        /* @chisel-passkeys */
        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
        /* @end-chisel-passkeys */

        // Link publico de pre-cadastro. Dois tetos ao mesmo tempo: por CPF e
        // por IP.
        //
        // O teto por CPF e o que encarece a enumeracao — descobrir se alguem e
        // membro exige acertar a data de nascimento, e cinco palpites por hora
        // tornam a busca inviavel. O teto por IP cobre quem varre uma lista de
        // CPFs em vez de insistir num so.
        RateLimiter::for('pre-cadastro-identificacao', function (Request $request) {
            $cpf = preg_replace('/\D/', '', (string) $request->input('cpf')) ?: 'sem-cpf';

            return [
                Limit::perHour(5)->by('cpf:'.$cpf),
                Limit::perHour(10)->by('ip:'.$request->ip()),
            ];
        });

        // Link de inscrição em evento. O teto por CPF encarece adivinhar a data
        // de nascimento; o de IP é mais folgado que o do pré-cadastro porque
        // famílias inteiras se inscrevem pelo mesmo Wi-Fi da igreja.
        RateLimiter::for('webhooks-whatsapp', function (Request $request) {
            return Limit::perMinute(600)->by('ip:'.$request->ip());
        });

        RateLimiter::for('descadastro', function (Request $request) {
            return Limit::perMinute(20)->by('ip:'.$request->ip());
        });

        // Folgado de proposito: no domingo a recepcao inteira sai pelo mesmo Wi-Fi.
        RateLimiter::for('visitante-envio', function (Request $request) {
            return Limit::perHour(40)->by('ip:'.$request->ip());
        });

        RateLimiter::for('evento-identificacao', function (Request $request) {
            $cpf = preg_replace('/\D/', '', (string) $request->input('cpf')) ?: 'sem-cpf';

            return [
                Limit::perHour(5)->by('cpf:'.$cpf),
                Limit::perHour(60)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('evento-inscricao', function (Request $request) {
            return Limit::perHour(30)->by($request->ip());
        });

        RateLimiter::for('evento-pagamento', function (Request $request) {
            return [
                Limit::perHour(10)->by('inscricao:'.$request->route('token')),
                Limit::perHour(30)->by('ip:'.$request->ip()),
            ];
        });

        // Quatro caracteres se adivinham com paciencia: o teto e por crianca e por operador.
        RateLimiter::for('infantil-retirada', function (Request $request) {
            return Limit::perMinute(20)->by('operador:'.$request->user()?->id);
        });

        RateLimiter::for('contribuicao-inicio', function (Request $request) {
            return [Limit::perMinute(10)->by('min:'.$request->ip()), Limit::perHour(60)->by('hora:'.$request->ip())];
        });

        // Sem produto a entregar, nada segura robo testando cartao roubado. Pix passa.
        RateLimiter::for('contribuicao-pagamento', function (Request $request) {
            $metodo = ContribuicaoPagamento::query()->where('token', (string) $request->route('token'))->value('metodo');

            if ($metodo !== 'cartao') {
                return Limit::perMinute(30)->by('pix:'.$request->ip());
            }

            $sessao = $request->hasSession() ? $request->session()->getId() : 'sem-sessao';

            return [
                Limit::perMinutes(10, 3)->by('ip:'.$request->ip()),
                Limit::perMinutes(10, 3)->by('sessao:'.$sessao),
                Limit::perDay(10)->by('ip-dia:'.$request->ip()),
                Limit::perDay(10)->by('sessao-dia:'.$sessao),
            ];
        });

        RateLimiter::for('evento-acompanhamento', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        // Envio da ficha: mais apertado ainda, porque cada envio pode carregar
        // uma foto e ocupar disco.
        RateLimiter::for('pre-cadastro-envio', function (Request $request) {
            return Limit::perHour(3)->by($request->ip());
        });
    }
}
