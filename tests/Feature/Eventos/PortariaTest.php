<?php

namespace Tests\Feature\Eventos;

use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Mail\InscricaoNoEvento;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\EventoPresenca;
use App\Models\Membro;
use App\Models\User;
use App\Services\CredencialDoEvento;
use App\Services\PortariaDoEvento;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class PortariaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private User $porteiro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 15:00:00');
        $this->sede = Congregacao::factory()->sede()->create();
        $this->porteiro = $this->usuarioComPapel(Permissoes::PAPEL_PORTARIA, ['congregacao_id' => $this->sede->id]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function evento(array $atributos = []): Evento
    {
        return Evento::factory()->create([
            'congregacao_id' => $this->sede->id,
            'status' => StatusEvento::EmAndamento,
            'data_inicio' => '2026-11-10',
            'data_fim' => '2026-11-10',
            'valor_inscricao' => 0,
            ...$atributos,
        ]);
    }

    private function inscricao(Evento $evento, StatusInscricao $status = StatusInscricao::Confirmada, string $nome = 'João Visitante'): EventoInscricao
    {
        return $evento->inscricoes()->create([
            'nome_visitante' => $nome,
            'data_inscricao' => '2026-11-01',
            'valor_pago' => 0,
            'status' => $status,
            'token' => bin2hex(random_bytes(24)),
            'email' => 'joao@exemplo.com',
        ]);
    }

    private function ler(Evento $evento, string $codigo): array
    {
        return app(PortariaDoEvento::class)->lerCodigo($evento, $codigo, $this->porteiro);
    }

    private function codigo(EventoInscricao $inscricao): string
    {
        return app(CredencialDoEvento::class)->codigo($inscricao);
    }

    public function test_qr_valido_libera_e_marca_a_presenca_do_dia(): void
    {
        $evento = $this->evento();
        $inscricao = $this->inscricao($evento);

        $resultado = $this->ler($evento, $this->codigo($inscricao));

        $this->assertSame('liberado', $resultado['veredito']);
        $this->assertSame('João Visitante', $resultado['nome']);

        $presenca = EventoPresenca::query()->sole();

        $this->assertTrue($presenca->presente);
        $this->assertSame($inscricao->id, $presenca->evento_inscricao_id);
        $this->assertSame($this->porteiro->id, $presenca->entrada_por);
        $this->assertSame('qr', $presenca->entrada_origem);
    }

    public function test_segunda_leitura_avisa_a_hora_da_primeira_e_nao_duplica(): void
    {
        $evento = $this->evento();
        $codigo = $this->codigo($this->inscricao($evento));

        $this->ler($evento, $codigo);
        $resultado = $this->ler($evento, $codigo);

        $this->assertSame('atencao', $resultado['veredito']);
        $this->assertStringContainsString('11:00', (string) $resultado['detalhe']);
        $this->assertSame(1, EventoPresenca::query()->count());
    }

    public function test_aproveita_a_linha_da_lista_de_presenca_ja_gerada(): void
    {
        $evento = $this->evento();
        $inscricao = $this->inscricao($evento);
        $evento->presencas()->create(['evento_inscricao_id' => $inscricao->id, 'data' => '2026-11-10', 'presente' => false]);

        $this->ler($evento, $this->codigo($inscricao));

        $this->assertTrue(EventoPresenca::query()->sole()->presente);
    }

    public function test_evento_de_varios_dias_aceita_uma_entrada_por_dia(): void
    {
        $evento = $this->evento(['data_fim' => '2026-11-11']);
        $codigo = $this->codigo($this->inscricao($evento));

        $this->ler($evento, $codigo);
        $this->travelTo('2026-11-11 15:00:00');

        $this->assertSame('liberado', $this->ler($evento, $codigo)['veredito']);
        $this->assertSame(2, EventoPresenca::query()->count());
    }

    public function test_a_noite_de_cuiaba_ainda_conta_como_o_dia_do_evento(): void
    {
        $evento = $this->evento();
        $inscricao = $this->inscricao($evento);

        // 01h de 11/11 em UTC são 21h de 10/11 em Cuiabá.
        $this->travelTo('2026-11-11 01:00:00');

        $this->assertSame('liberado', $this->ler($evento, $this->codigo($inscricao))['veredito']);
    }

    public function test_qr_forjado_e_recusado(): void
    {
        $evento = $this->evento();
        $codigo = $this->codigo($this->inscricao($evento));

        // A assinatura é hexadecimal: se já termina em 0, trocar por 0 não forja nada.
        $forjado = substr($codigo, 0, -1).(str_ends_with($codigo, '0') ? '1' : '0');

        $resultado = $this->ler($evento, $forjado);

        $this->assertSame('recusado', $resultado['veredito']);
        $this->assertNull($resultado['nome']);
        $this->assertSame(0, EventoPresenca::query()->count());
    }

    public function test_qr_de_outro_evento_nao_abre_a_porta(): void
    {
        $outro = $this->evento();
        $evento = $this->evento();

        $resultado = $this->ler($evento, $this->codigo($this->inscricao($outro)));

        $this->assertSame('recusado', $resultado['veredito']);
        $this->assertSame('Credencial de outro evento', $resultado['titulo']);
    }

    public function test_inscricao_pendente_ou_cancelada_nao_entra(): void
    {
        $evento = $this->evento();

        $this->assertSame('Inscrição pendente', $this->ler($evento, $this->codigo($this->inscricao($evento, StatusInscricao::Pendente)))['titulo']);
        $this->assertSame('Inscrição cancelada', $this->ler($evento, $this->codigo($this->inscricao($evento, StatusInscricao::Cancelada)))['titulo']);
        $this->assertSame(0, EventoPresenca::query()->count());
    }

    public function test_fora_da_data_ou_com_evento_cancelado_nao_entra(): void
    {
        $futuro = $this->evento(['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-01']);
        $this->assertSame('Fora da data do evento', $this->ler($futuro, $this->codigo($this->inscricao($futuro)))['titulo']);

        $cancelado = $this->evento(['status' => StatusEvento::Cancelado]);
        $this->assertSame('Evento cancelado', $this->ler($cancelado, $this->codigo($this->inscricao($cancelado)))['titulo']);
    }

    public function test_contagem_e_ultimas_entradas(): void
    {
        $evento = $this->evento();
        $this->inscricao($evento, nome: 'Fora');
        $this->ler($evento, $this->codigo($this->inscricao($evento, nome: 'Dentro')));

        $portaria = app(PortariaDoEvento::class);

        $this->assertSame(['confirmados' => 2, 'entraram' => 1, 'faltam' => 1], $portaria->contagem($evento));
        $this->assertSame([['nome' => 'Dentro', 'hora' => '11:00']], $portaria->ultimasEntradas($evento));
    }

    public function test_tela_le_o_codigo_e_a_busca_acha_membro_e_visitante(): void
    {
        $evento = $this->evento();
        $inscricao = $this->inscricao($evento, nome: 'Carlos Visitante');
        $membro = Membro::factory()->create(['congregacao_id' => $this->sede->id, 'nome' => 'Carla Membro']);
        $evento->inscricoes()->create([
            'membro_id' => $membro->id,
            'data_inscricao' => '2026-11-01',
            'valor_pago' => 0,
            'status' => StatusInscricao::Confirmada,
        ]);

        $this->actingAs($this->porteiro)
            ->post(route('portaria.validar', $evento), ['codigo' => $this->codigo($inscricao)])
            ->assertRedirect();

        $this->assertSame(1, EventoPresenca::query()->count());

        $this->actingAs($this->porteiro)
            ->get(route('portaria.show', ['evento' => $evento, 'busca' => 'Car']))
            ->assertInertia(fn ($pagina) => $pagina->has('achados', 2)->where('contagem.entraram', 1));
    }

    public function test_entrada_pela_busca_passa_pelas_mesmas_regras(): void
    {
        $evento = $this->evento();
        $confirmada = $this->inscricao($evento);
        $cancelada = $this->inscricao($evento, StatusInscricao::Cancelada);

        $this->actingAs($this->porteiro)->post(route('portaria.registrar', [$evento, $confirmada]))->assertRedirect();
        $this->actingAs($this->porteiro)->post(route('portaria.registrar', [$evento, $cancelada]))->assertRedirect();

        $this->assertSame('busca', EventoPresenca::query()->sole()->entrada_origem);
        $this->assertSame($confirmada->id, EventoPresenca::query()->sole()->evento_inscricao_id);
    }

    public function test_inscricao_de_outro_evento_na_url_responde_404(): void
    {
        $evento = $this->evento();
        $outra = $this->inscricao($this->evento());

        $this->actingAs($this->porteiro)
            ->post(route('portaria.registrar', [$evento, $outra]))
            ->assertNotFound();
    }

    public function test_usuario_de_outra_congregacao_nao_opera_a_portaria(): void
    {
        $filial = Congregacao::factory()->create();
        $evento = $this->evento(['congregacao_id' => $filial->id]);

        $this->actingAs($this->porteiro)->get(route('portaria.show', $evento))->assertForbidden();
        $this->actingAs($this->porteiro)
            ->post(route('portaria.validar', $evento), ['codigo' => 'x'])
            ->assertForbidden();

        $this->actingAs($this->porteiro)
            ->get(route('portaria.index'))
            ->assertInertia(fn ($pagina) => $pagina->has('eventos', 0));
    }

    public function test_papel_portaria_nao_ve_o_modulo_de_eventos_nem_membros(): void
    {
        $evento = $this->evento();

        $this->actingAs($this->porteiro)->get(route('eventos.show', $evento))->assertForbidden();
        $this->actingAs($this->porteiro)->get(route('membros.index'))->assertForbidden();
    }

    public function test_quem_nao_tem_a_permissao_nao_abre_a_portaria(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['congregacao_id' => $this->sede->id]);

        $this->actingAs($lider)->get(route('portaria.index'))->assertForbidden();
    }

    public function test_camera_so_e_liberada_na_tela_da_portaria(): void
    {
        $evento = $this->evento();

        $tela = $this->actingAs($this->porteiro)->get(route('portaria.show', $evento));
        $this->assertStringContainsString('camera=(self)', (string) $tela->headers->get('Permissions-Policy'));
        $this->assertStringContainsString("worker-src 'self' blob:", (string) $tela->headers->get('Content-Security-Policy'));

        $lista = $this->actingAs($this->porteiro)->get(route('portaria.index'));
        $this->assertStringContainsString('camera=()', (string) $lista->headers->get('Permissions-Policy'));
    }

    public function test_tela_da_inscricao_so_mostra_o_qr_depois_de_confirmada(): void
    {
        $evento = $this->evento();
        $confirmada = $this->inscricao($evento);
        $pendente = $this->inscricao($evento, StatusInscricao::Pendente);

        $this->get("/inscricao/{$confirmada->token}")
            ->assertInertia(fn ($pagina) => $pagina->where('credencial_qr', fn (string $qr) => str_starts_with($qr, 'data:image/svg+xml;base64,')));

        $this->get("/inscricao/{$pendente->token}")
            ->assertInertia(fn ($pagina) => $pagina->where('credencial_qr', null));
    }

    public function test_email_de_confirmacao_leva_o_qr_incorporado(): void
    {
        $evento = $this->evento();

        $confirmado = $this->enviado($this->inscricao($evento));
        // O logo da igreja e o QR Code.
        $this->assertCount(2, $confirmado->getAttachments());
        $this->assertStringContainsString('cid:', (string) $confirmado->getHtmlBody());

        $pendente = $this->enviado($this->inscricao($evento, StatusInscricao::Pendente));
        $this->assertCount(1, $pendente->getAttachments());
    }

    /** Pelo transporte de testes: o `render()` não gera o `cid:` de um envio real. */
    private function enviado(EventoInscricao $inscricao): Email
    {
        $mailer = Mail::mailer('array');
        $mailer->to('joao@exemplo.com')->send(new InscricaoNoEvento($inscricao));

        /** @var ArrayTransport $transporte */
        $transporte = $mailer->getSymfonyTransport();
        $mensagem = $transporte->messages()->last()?->getOriginalMessage();

        $this->assertInstanceOf(Email::class, $mensagem);

        return $mensagem;
    }

    public function test_png_da_credencial_e_uma_imagem_valida(): void
    {
        $png = app(CredencialDoEvento::class)->png($this->inscricao($this->evento()));

        $this->assertStringStartsWith("\x89PNG", $png);
    }

    public function test_ficha_em_pdf_sai_com_a_credencial(): void
    {
        $evento = $this->evento();
        $inscricao = $this->inscricao($evento);
        $administrador = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($administrador)
            ->get(route('eventos.inscricoes.ficha', [$evento, $inscricao]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
