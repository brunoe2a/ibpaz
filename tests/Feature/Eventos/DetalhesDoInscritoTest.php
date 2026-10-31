<?php

namespace Tests\Feature\Eventos;

use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Mail\InscricaoNoEvento;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Models\User;
use App\Services\PortariaDoEvento;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DetalhesDoInscritoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private User $secretaria;

    private Evento $evento;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->sede = Congregacao::factory()->sede()->create();
        $this->secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->sede->id]);
        $this->evento = Evento::factory()->create([
            'congregacao_id' => $this->sede->id,
            'status' => StatusEvento::EmAndamento,
            'data_inicio' => now('America/Cuiaba')->toDateString(),
            'data_fim' => now('America/Cuiaba')->toDateString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function inscricao(array $atributos = []): EventoInscricao
    {
        return $this->evento->inscricoes()->create([
            'nome_visitante' => 'João Visitante',
            'data_inscricao' => now()->toDateString(),
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada,
            'token' => str_repeat('a', 48),
            'email' => 'joao@exemplo.com',
            ...$atributos,
        ]);
    }

    private function reenviar(EventoInscricao $inscricao, ?string $email = 'novo@exemplo.com'): TestResponse
    {
        return $this->actingAs($this->secretaria)
            ->post(route('eventos.inscricoes.reenviar-credencial', [$this->evento, $inscricao]), ['email' => $email]);
    }

    public function test_reenvia_para_o_email_corrigido_e_salva(): void
    {
        $inscricao = $this->inscricao();

        $this->reenviar($inscricao)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('novo@exemplo.com', $inscricao->fresh()?->email);
        Mail::assertQueued(InscricaoNoEvento::class, fn (InscricaoNoEvento $mail): bool => $mail->hasTo('novo@exemplo.com'));

        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $inscricao->id,
            'description' => 'Credencial reenviada por e-mail',
        ]);
    }

    public function test_inscricao_da_secretaria_ganha_link_no_reenvio(): void
    {
        $inscricao = $this->inscricao(['token' => null, 'email' => null]);

        $this->reenviar($inscricao)->assertSessionHasNoErrors();

        $this->assertSame(48, strlen((string) $inscricao->fresh()?->token));
    }

    public function test_reenviar_mantem_o_link_que_ja_existia(): void
    {
        $inscricao = $this->inscricao();

        $this->reenviar($inscricao);

        $this->assertSame(str_repeat('a', 48), $inscricao->fresh()?->token);
    }

    public function test_inscricao_pendente_nao_tem_credencial_para_reenviar(): void
    {
        $inscricao = $this->inscricao(['status' => StatusInscricao::Pendente]);

        $this->reenviar($inscricao)->assertSessionHasErrors('email');

        $this->assertSame('joao@exemplo.com', $inscricao->fresh()?->email);
        Mail::assertNothingQueued();
    }

    public function test_email_invalido_nao_envia(): void
    {
        $this->reenviar($this->inscricao(), 'sem-arroba')->assertSessionHasErrors('email');

        Mail::assertNothingQueued();
    }

    public function test_inscricao_de_outro_evento_na_url_responde_404(): void
    {
        $outro = Evento::factory()->create(['congregacao_id' => $this->sede->id]);
        $inscricao = $this->inscricao();
        $inscricao->update(['evento_id' => $outro->id]);

        $this->actingAs($this->secretaria)
            ->post(route('eventos.inscricoes.reenviar-credencial', [$this->evento, $inscricao]), ['email' => 'a@exemplo.com'])
            ->assertNotFound();
    }

    public function test_outra_congregacao_e_papel_portaria_nao_reenviam(): void
    {
        $filial = Congregacao::factory()->create();
        $inscricao = $this->inscricao();
        $rota = route('eventos.inscricoes.reenviar-credencial', [$this->evento, $inscricao]);

        $deOutra = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $filial->id]);
        $this->actingAs($deOutra)->post($rota, ['email' => 'a@exemplo.com'])->assertForbidden();

        $porteiro = $this->usuarioComPapel(Permissoes::PAPEL_PORTARIA, ['congregacao_id' => $this->sede->id]);
        $this->actingAs($porteiro)->post($rota, ['email' => 'a@exemplo.com'])->assertForbidden();

        Mail::assertNothingQueued();
    }

    public function test_tela_traz_email_do_membro_e_entradas_na_portaria(): void
    {
        $membro = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'email' => 'membro@exemplo.com']);
        $inscricao = $this->inscricao(['membro_id' => $membro->id, 'nome_visitante' => null, 'email' => null, 'token' => null]);

        app(PortariaDoEvento::class)->registrarEntrada($this->evento, $inscricao, $this->secretaria, 'busca');

        $this->actingAs($this->secretaria)
            ->get(route('eventos.show', $this->evento))
            ->assertInertia(fn ($pagina) => $pagina
                ->where('inscricoes.0.email', 'membro@exemplo.com')
                ->has('inscricoes.0.entradas', 1)
                ->where('pode_reenviar', true));
    }
}
