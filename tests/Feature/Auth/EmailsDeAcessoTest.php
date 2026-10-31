<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Os e-mails que o Laravel envia sozinho (redefinição de senha e verificação)
 * saem em português, com o logo e a cor da marca, e sem sobra do texto em
 * inglês do tema padrão.
 */
class EmailsDeAcessoTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_de_redefinicao_de_senha_sai_em_portugues_com_a_marca(): void
    {
        $user = User::factory()->create(['name' => 'Maria Souza']);

        $mail = (new ResetPassword('token-de-teste'))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Redefinir sua senha no sistema da IBPaz', $mail->subject);
        $this->assertStringContainsString('Olá, Maria.', $html);
        $this->assertStringContainsString('Redefinir senha', $html);
        $this->assertStringContainsString('marca/logo-colorida.png', $html);
        $this->assertStringContainsString('#1d79a6', $html);
        $this->assertStringContainsString('token-de-teste', $mail->actionUrl);
        $this->assertStringContainsString(urlencode($user->email), $mail->actionUrl);

        foreach (['Reset Password', 'Regards', 'Hello', 'All rights reserved', 'trouble clicking'] as $ingles) {
            $this->assertStringNotContainsString($ingles, $html);
        }
    }

    public function test_email_de_verificacao_sai_em_portugues_com_a_marca(): void
    {
        $user = new class extends User implements MustVerifyEmail
        {
            use MustVerifyEmailTrait;
        };
        $user->forceFill(['id' => 1, 'name' => 'Ana Lima', 'email' => 'ana@example.com']);

        $mail = (new VerifyEmail)->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Confirme seu e-mail no sistema da IBPaz', $mail->subject);
        $this->assertStringContainsString('Olá, Ana.', $html);
        $this->assertStringContainsString('Confirmar e-mail', $html);
        $this->assertStringContainsString('marca/logo-colorida.png', $html);

        foreach (['Verify Email', 'Regards', 'Hello', 'All rights reserved'] as $ingles) {
            $this->assertStringNotContainsString($ingles, $html);
        }
    }
}
