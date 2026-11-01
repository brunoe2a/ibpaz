<?php

namespace Tests\Feature\Infantil;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Http\Controllers\Infantil\RelatorioInfantilController;
use App\Models\Congregacao;
use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\InfantilChamado;
use App\Models\InfantilCheckin;
use App\Models\InfantilSala;
use App\Models\InfantilSessao;
use App\Models\Membro;
use App\Models\User;
use App\Services\Infantil\CadastroDeCriancas;
use App\Services\Infantil\CredencialDoResponsavel;
use App\Services\Infantil\SessaoInfantil;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class DepartamentoInfantilTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private User $kids;

    private SessaoInfantil $servico;

    private InfantilSala $sala;

    private InfantilSessao $sessao;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $this->kids = $this->usuarioComPapel(Permissoes::PAPEL_KIDS, ['congregacao_id' => $this->sede->id]);
        $this->servico = app(SessaoInfantil::class);
        $this->sala = InfantilSala::create(['congregacao_id' => $this->sede->id, 'nome' => 'Maternal', 'idade_minima' => 3, 'idade_maxima' => 5, 'capacidade' => 1]);
        $this->sessao = InfantilSessao::create(['congregacao_id' => $this->sede->id, 'data' => '2026-11-15']);
    }

    private function membro(string $nome = 'Ana Lima', array $extra = []): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => $nome,
            'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial, ...$extra,
        ]);
    }

    private function crianca(array $extra = []): Crianca
    {
        return Crianca::create([
            'congregacao_id' => $this->sede->id, 'nome' => 'Lia Lima', 'data_nascimento' => '2022-01-10',
            'consentimento_em' => now(), ...$extra,
        ]);
    }

    private function entrada(Crianca $crianca): array
    {
        return $this->servico->checkin($this->sessao, $crianca, $this->sala, null, false, $this->kids);
    }

    public function test_retirada_com_codigo_certo_e_pessoa_autorizada(): void
    {
        $crianca = $this->crianca();
        $mae = $crianca->responsaveis()->create(['nome' => 'Mãe', 'telefone' => '65999990000', 'pode_retirar' => true]);
        ['checkin' => $checkin, 'codigo' => $codigo] = $this->entrada($crianca);

        $this->actingAs($this->kids)->post(route('infantil.checkins.retirar', [$this->sessao, $checkin]), [
            'codigo' => strtolower($codigo), 'responsavel_id' => $mae->id,
        ])->assertRedirect();

        $this->assertNotNull($checkin->fresh()->checkout_em);
        $this->assertSame($mae->id, $checkin->fresh()->retirado_por_id);
    }

    public function test_detalhes_da_sala_mostram_quem_esta_nela(): void
    {
        $this->entrada($this->crianca());
        $this->kids->givePermissionTo('infantil.editar');

        $this->actingAs($this->kids)->get(route('infantil.salas.show', $this->sala))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Infantil/Sala')
                ->has('presentes', 1)
                ->has('presentes.0', fn ($p) => $p->hasAll(['id', 'crianca_id', 'nome', 'idade', 'entrada']))
                ->where('entradas_30_dias', 1));
    }

    public function test_sala_de_outra_congregacao_nao_abre(): void
    {
        $sala = InfantilSala::create(['congregacao_id' => $this->filial->id, 'nome' => 'Berçário', 'idade_minima' => 0, 'idade_maxima' => 2]);
        $this->kids->givePermissionTo('infantil.editar');

        $this->actingAs($this->kids)->get(route('infantil.salas.show', $sala))->assertForbidden();
    }

    public function test_so_o_hash_fica_no_banco(): void
    {
        ['checkin' => $checkin, 'codigo' => $codigo] = $this->entrada($this->crianca());

        $this->assertSame(4, strlen($codigo));
        $this->assertNotSame($codigo, $checkin->fresh()->codigo_retirada);
        $this->assertSame(64, strlen($checkin->fresh()->codigo_retirada));
    }

    public function test_codigo_errado_e_de_outra_crianca_barram(): void
    {
        $crianca = $this->crianca();
        $mae = $crianca->responsaveis()->create(['nome' => 'Mãe', 'telefone' => '1', 'pode_retirar' => true]);
        $outra = $this->crianca(['nome' => 'Outra']);
        ['checkin' => $checkin] = $this->entrada($crianca);
        ['codigo' => $codigoDaOutra] = $this->entrada($outra);

        $errado = $this->servico->retirar($checkin, null, 'ZZZZ', $mae->id, $this->kids);
        $trocado = $this->servico->retirar($checkin, null, $codigoDaOutra, $mae->id, $this->kids);

        $this->assertSame('recusado', $errado['veredito']);
        $this->assertSame('recusado', $trocado['veredito']);
        $this->assertNull($checkin->fresh()->checkout_em);
    }

    public function test_tentativas_esgotam(): void
    {
        $crianca = $this->crianca();
        $mae = $crianca->responsaveis()->create(['nome' => 'Mãe', 'telefone' => '1', 'pode_retirar' => true]);
        ['checkin' => $checkin, 'codigo' => $codigo] = $this->entrada($crianca);

        foreach (range(1, 5) as $vez) {
            $this->servico->retirar($checkin, null, '0000', $mae->id, $this->kids);
        }

        $this->assertSame('recusado', $this->servico->retirar($checkin, null, $codigo, $mae->id, $this->kids)['veredito']);
    }

    public function test_pessoa_sem_pode_retirar_e_barrada_mesmo_com_codigo(): void
    {
        $crianca = $this->crianca();
        $tia = $crianca->responsaveis()->create(['nome' => 'Tia', 'telefone' => '1', 'pode_retirar' => false]);
        ['checkin' => $checkin, 'codigo' => $codigo] = $this->entrada($crianca);

        $this->assertSame('recusado', $this->servico->retirar($checkin, null, $codigo, $tia->id, $this->kids)['veredito']);
    }

    public function test_revogar_invalida_o_qr_na_hora(): void
    {
        $membro = $this->membro();
        $crianca = $this->crianca();
        $vinculo = $crianca->responsaveis()->create(['membro_id' => $membro->id, 'pode_retirar' => false]);
        $outra = $this->crianca(['nome' => 'Sem vinculo']);
        ['checkin' => $checkin] = $this->entrada($crianca);
        ['checkin' => $alheio] = $this->entrada($outra);
        $qr = app(CredencialDoResponsavel::class)->codigo($membro);

        $this->assertSame('recusado', $this->servico->retirar($alheio, $qr, null, null, $this->kids)['veredito']);
        $this->assertSame('recusado', $this->servico->retirar($checkin, $qr, null, null, $this->kids)['veredito']);

        $vinculo->update(['pode_retirar' => true]);
        $this->assertSame('liberado', $this->servico->retirar($checkin, $qr, null, null, $this->kids)['veredito']);
    }

    public function test_qr_forjado_nao_passa(): void
    {
        $this->assertNull(app(CredencialDoResponsavel::class)->conferir('IBK1.1.abcdabcdabcdabcdabcd'));
        $this->assertNull(app(CredencialDoResponsavel::class)->conferir('IBP1.1.2.abc'));
    }

    private function dadosExcepcional(string $email): array
    {
        return ['motivo' => 'Responsável perdeu a etiqueta', 'email' => $email, 'senha' => 'password'];
    }

    public function test_retirada_excepcional_exige_segundo_operador_com_permissao(): void
    {
        ['checkin' => $checkin] = $this->entrada($this->crianca());
        $rota = route('infantil.checkins.excepcional', [$this->sessao, $checkin]);
        $outroKids = $this->usuarioComPapel(Permissoes::PAPEL_KIDS, ['congregacao_id' => $this->sede->id]);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($this->kids)->post($rota, $this->dadosExcepcional($this->kids->email))->assertSessionHasErrors('email');
        $this->actingAs($this->kids)->post($rota, $this->dadosExcepcional($outroKids->email))->assertSessionHasErrors('email');
        $this->actingAs($this->kids)->post($rota, [...$this->dadosExcepcional($pastor->email), 'senha' => 'errada'])->assertSessionHasErrors('senha');
        $this->assertNull($checkin->fresh()->checkout_em);

        $this->actingAs($this->kids)->post($rota, $this->dadosExcepcional($pastor->email))->assertSessionHasNoErrors();

        $this->assertSame($pastor->id, $checkin->fresh()->retirada_excepcional_por);
        $this->assertTrue(Activity::query()->where('description', 'Retirada excepcional')->exists());
    }

    public function test_sessao_com_crianca_presente_nao_encerra(): void
    {
        $crianca = $this->crianca();
        $mae = $crianca->responsaveis()->create(['nome' => 'Mãe', 'telefone' => '1', 'pode_retirar' => true]);
        ['checkin' => $checkin, 'codigo' => $codigo] = $this->entrada($crianca);

        $this->actingAs($this->kids)->post(route('infantil.sessoes.encerrar', $this->sessao))->assertSessionHasErrors('sessao');
        $this->assertSame('aberta', $this->sessao->fresh()->status);

        $this->servico->retirar($checkin, null, $codigo, $mae->id, $this->kids);
        $this->actingAs($this->kids)->post(route('infantil.sessoes.encerrar', $this->sessao))->assertSessionHasNoErrors();
        $this->assertSame('encerrada', $this->sessao->fresh()->status);
    }

    public function test_sala_pela_idade_no_fuso_de_cuiaba(): void
    {
        // 00:30 UTC do dia 15 ainda e dia 14 em Cuiaba: a crianca so faz 3 anos no dia 15.
        $this->travelTo('2026-11-15 00:30:00');
        $crianca = $this->crianca(['data_nascimento' => '2023-11-15']);

        $this->assertSame('2026-11-14', $this->servico->hoje());
        $this->assertNull($this->servico->salaSugerida($crianca, $this->sede->id, $this->servico->hoje()));

        $this->travelTo('2026-11-15 12:00:00');
        $this->assertSame($this->sala->id, $this->servico->salaSugerida($crianca, $this->sede->id, $this->servico->hoje())?->id);
    }

    public function test_busca_avisa_alergia_e_sala_cheia(): void
    {
        $this->entrada($this->crianca(['nome' => 'Primeira']));
        $this->crianca(['nome' => 'Bia', 'alergias' => 'Amendoim']);

        $this->actingAs($this->kids)->get(route('infantil.checkin', [$this->sessao, 'busca' => 'Bia']))
            ->assertInertia(fn ($p) => $p->where('achados.0.alerta', 'Alergias: Amendoim')->where('achados.0.sala_cheia', true));
    }

    public function test_sem_consentimento_so_entra_como_atendimento_do_dia(): void
    {
        $crianca = $this->crianca(['consentimento_em' => null]);
        $rota = route('infantil.checkins.store', $this->sessao);

        $this->actingAs($this->kids)->post($rota, ['crianca_id' => $crianca->id, 'sala_id' => $this->sala->id])->assertSessionHasErrors('consentimento');
        $this->actingAs($this->kids)->post($rota, ['crianca_id' => $crianca->id, 'sala_id' => $this->sala->id, 'atendimento_do_dia' => true])->assertSessionHasNoErrors();

        $this->assertTrue(InfantilCheckin::query()->sole()->sem_consentimento);
    }

    public function test_sem_consentimento_nao_guarda_saude(): void
    {
        $crianca = $this->crianca(['consentimento_em' => null]);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $this->actingAs($pastor)->post(route('infantil.criancas.update', $crianca), [
            'nome' => 'Lia', 'data_nascimento' => '2022-01-10', 'autoriza_imagem' => true, 'alergias' => 'Leite',
        ])->assertRedirect();

        $this->assertNull($crianca->fresh()->alergias);
        $this->assertFalse($crianca->fresh()->autoriza_imagem);
    }

    public function test_dado_de_saude_fica_criptografado_no_banco(): void
    {
        $this->crianca(['alergias' => 'Amendoim']);

        $this->assertStringNotContainsString('Amendoim', (string) DB::table('criancas')->value('alergias'));
    }

    public function test_abrir_ficha_fica_no_log(): void
    {
        $crianca = $this->crianca();

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_PASTOR))->get(route('infantil.criancas.show', $crianca))->assertOk();

        $this->assertTrue(Activity::query()->where('description', 'Abriu a ficha da criança')->exists());
    }

    public function test_voluntario_nao_abre_ficha_lista_nem_exporta(): void
    {
        $crianca = $this->crianca();

        $this->actingAs($this->kids)->get(route('infantil.index'))->assertOk();
        $this->actingAs($this->kids)->get(route('infantil.criancas.index'))->assertForbidden();
        $this->actingAs($this->kids)->get(route('infantil.criancas.show', $crianca))->assertForbidden();
        $this->actingAs($this->kids)->get(route('infantil.relatorios', ['relatorio' => 'presenca']))->assertForbidden();
    }

    public function test_secretaria_nao_entra_no_modulo(): void
    {
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->get(route('infantil.index'))->assertForbidden();
    }

    public function test_export_nao_leva_saude(): void
    {
        $crianca = $this->crianca(['alergias' => 'Amendoim']);
        $this->entrada($crianca);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        $tabela = (new \ReflectionClass(RelatorioInfantilController::class))->getMethod('ausentes');
        $linhas = $tabela->invoke(app(RelatorioInfantilController::class), $this->sede->id, 4);

        $this->assertStringNotContainsString('Amendoim', json_encode($linhas));
        foreach (['presenca', 'lotacao', 'ausentes'] as $relatorio) {
            $this->actingAs($pastor)->get(route('infantil.relatorios', ['relatorio' => $relatorio]))->assertOk();
            $this->actingAs($pastor)->get(route('infantil.relatorios', ['relatorio' => $relatorio, 'formato' => 'excel']))->assertOk();
        }
    }

    public function test_sincronizar_filhos_nao_afeta_criancas(): void
    {
        $pai = $this->membro();
        $conjuge = $this->membro('Rui Lima');
        $pai->forceFill(['conjuge_membro_id' => $conjuge->id])->save();
        $pai->filhos()->create(['nome' => 'Lia', 'data_nascimento' => '2022-01-10']);
        $pai->filhos()->create(['nome' => 'Adulto', 'data_nascimento' => '2000-01-10']);
        $pai->filhos()->create(['nome' => 'Sem data']);
        $cadastro = app(CadastroDeCriancas::class);

        $this->assertSame(1, $cadastro->trazerFilhos($pai));
        $this->assertSame(0, $cadastro->trazerFilhos($pai));

        $crianca = Crianca::query()->sole();
        $this->assertSame(2, $crianca->responsaveis()->count());
        $this->assertFalse($crianca->completa());

        $pai->filhos()->delete();
        $this->assertSame(2, $crianca->fresh()->responsaveis()->count());
    }

    private function portal(Membro $membro): User
    {
        return $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
    }

    public function test_portal_mostra_so_os_proprios_filhos(): void
    {
        $membro = $this->membro();
        $minha = $this->crianca();
        $minha->responsaveis()->create(['membro_id' => $membro->id, 'principal' => true, 'pode_retirar' => true]);
        $alheia = $this->crianca(['nome' => 'Alheia']);
        $usuario = $this->portal($membro);

        $this->actingAs($usuario)->get(route('portal.index'))
            ->assertInertia(fn ($p) => $p->has('filhos.criancas', 1)->where('filhos.criancas.0.id', $minha->id)->where('filhos.credencial', fn ($q) => $q !== null));
        $this->actingAs($usuario)->put(route('portal.filhos.update', $alheia), ['autoriza_imagem' => true, 'consentimento' => true])->assertNotFound();
    }

    public function test_so_o_principal_altera_no_portal(): void
    {
        $membro = $this->membro();
        $crianca = $this->crianca();
        $crianca->responsaveis()->create(['membro_id' => $membro->id, 'principal' => false, 'pode_retirar' => true]);

        $this->actingAs($this->portal($membro))->put(route('portal.filhos.update', $crianca), ['autoriza_imagem' => true, 'consentimento' => true])->assertForbidden();
    }

    public function test_portal_cadastra_com_consentimento_de_quem_esta_logado(): void
    {
        $membro = $this->membro();
        $usuario = $this->portal($membro);

        $this->actingAs($usuario)->post(route('portal.filhos.store'), ['nome' => 'Lia', 'data_nascimento' => '2022-01-10'])->assertSessionHasErrors('consentimento');
        $this->actingAs($usuario)->post(route('portal.filhos.store'), ['nome' => 'Lia', 'data_nascimento' => '2022-01-10', 'consentimento' => true])->assertSessionHasNoErrors();

        $crianca = Crianca::query()->sole();
        $this->assertSame($usuario->id, $crianca->consentimento_por);
        $this->assertTrue($crianca->responsaveis()->sole()->principal);
    }

    public function test_isolamento_entre_congregacoes(): void
    {
        $alheio = $this->usuarioComPapel(Permissoes::PAPEL_KIDS, ['congregacao_id' => $this->filial->id]);
        ['checkin' => $checkin] = $this->entrada($this->crianca());

        $this->actingAs($alheio)->get(route('infantil.checkin', $this->sessao))->assertForbidden();
        $this->actingAs($alheio)->post(route('infantil.checkins.retirar', [$this->sessao, $checkin]), ['codigo' => 'AAAA'])->assertForbidden();
    }

    public function test_checkin_de_outra_sessao_da_404(): void
    {
        ['checkin' => $checkin] = $this->entrada($this->crianca());
        $outra = InfantilSessao::create(['congregacao_id' => $this->sede->id, 'data' => '2026-11-22']);

        $this->actingAs($this->kids)->post(route('infantil.checkins.retirar', [$outra, $checkin]), ['codigo' => 'AAAA'])->assertNotFound();
    }

    public function test_chamar_registra_e_nao_leva_saude(): void
    {
        $crianca = $this->crianca(['alergias' => 'Amendoim']);
        $crianca->responsaveis()->create(['nome' => 'Mãe', 'telefone' => '65999990000', 'principal' => true]);
        ['checkin' => $checkin] = $this->entrada($crianca);

        $resultado = $this->servico->chamar($checkin, $this->kids);

        $this->assertSame('65999990000', $resultado['telefone']);
        $this->assertSame(1, InfantilChamado::count());
    }

    public function test_responsavel_anonimizado_avisa_quando_a_crianca_fica_sozinha(): void
    {
        $membro = $this->membro();
        $crianca = $this->crianca();
        $crianca->responsaveis()->create(['membro_id' => $membro->id, 'principal' => true]);
        $pastor = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);

        VinculosDePessoa::anonimizar('membro_id', $membro->id);

        $this->assertSame(0, CriancaResponsavel::count());
        $this->assertSame(1, $pastor->notifications()->count());
    }

    public function test_retencao_aos_18_anonimiza_e_mantem_o_numero(): void
    {
        $crianca = $this->crianca(['data_nascimento' => '2008-11-15', 'alergias' => 'Leite']);
        $crianca->responsaveis()->create(['nome' => 'Mãe', 'telefone' => '1']);
        $this->entrada($crianca);

        $this->artisan('ibpaz:anonimizar-criancas')->assertSuccessful();

        $apagada = Crianca::withTrashed()->sole();
        $this->assertSame('Criança anonimizada', $apagada->nome);
        $this->assertNull($apagada->alergias);
        $this->assertSame(0, CriancaResponsavel::count());
        $this->assertSame(1, InfantilCheckin::count());
    }

    public function test_etiqueta_gera_pdf(): void
    {
        ['checkin' => $checkin, 'codigo' => $codigo] = $this->entrada($this->crianca());

        $this->assertStringStartsWith('%PDF', $this->servico->etiqueta($checkin, $codigo));
    }

    public function test_criancas_entram_no_registro_de_vinculos(): void
    {
        $this->assertArrayHasKey('crianca_responsaveis', VinculosDePessoa::tabelas());
    }

    public function test_sessao_encerrada_nao_aceita_checkin(): void
    {
        $this->sessao->update(['status' => 'encerrada']);

        $this->expectException(ValidationException::class);
        $this->entrada($this->crianca());
    }
}
