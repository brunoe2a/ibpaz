<?php

namespace Tests\Feature\Ebd;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use App\Models\ContaFinanceira;
use App\Models\ContagemCulto;
use App\Models\Crianca;
use App\Models\Departamento;
use App\Models\EbdAula;
use App\Models\EbdClasse;
use App\Models\EbdClasseProfessor;
use App\Models\EbdMatricula;
use App\Models\EbdPeriodo;
use App\Models\EbdPresenca;
use App\Models\Lancamento;
use App\Models\Membro;
use App\Models\User;
use App\Models\Visitante;
use App\Services\Ebd\EscolaDominical;
use App\Services\Ebd\EstatisticasDaEbd;
use App\Services\PublicoDaComunicacao;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Database\Seeders\FinanceiroSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class EscolaDominicalTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private Congregacao $sede;

    private Congregacao $filial;

    private EbdPeriodo $periodo;

    private EbdClasse $jovens;

    private EbdClasse $adultos;

    private EscolaDominical $ebd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-15 12:00:00');
        $this->semearPermissoes();
        $this->sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $this->filial = Congregacao::create(['nome' => 'Filial', 'tipo' => TipoCongregacao::Filial, 'ativa' => true]);
        $this->periodo = EbdPeriodo::create(['congregacao_id' => $this->sede->id, 'nome' => '4º tri', 'inicio' => '2026-10-01', 'fim' => '2026-12-31', 'status' => 'ativo']);
        $this->jovens = EbdClasse::create(['congregacao_id' => $this->sede->id, 'nome' => 'Jovens', 'idade_minima' => 15, 'idade_maxima' => 29, 'ordem' => 1]);
        $this->adultos = EbdClasse::create(['congregacao_id' => $this->sede->id, 'nome' => 'Adultos', 'idade_minima' => 30, 'idade_maxima' => 120, 'ordem' => 2]);
        $this->ebd = app(EscolaDominical::class);
    }

    private function membro(string $nome = 'Ana', array $extra = []): Membro
    {
        return Membro::create([
            'congregacao_id' => $this->sede->id, 'nome' => $nome, 'status' => StatusMembro::Ativo,
            'forma_entrada' => FormaEntrada::CadastroInicial, ...$extra,
        ]);
    }

    private function matricula(?Membro $membro = null, string $data = '2026-10-01', ?EbdClasse $classe = null): EbdMatricula
    {
        return $this->ebd->matricular($classe ?? $this->jovens, $this->periodo, 'membro', ($membro ?? $this->membro())->id, $data);
    }

    private function aula(string $data, array $extra = []): EbdAula
    {
        return EbdAula::create(['classe_id' => $this->jovens->id, 'periodo_id' => $this->periodo->id, 'data' => $data, ...$extra]);
    }

    public function test_chamada_e_idempotente(): void
    {
        $matricula = $this->matricula();
        $aula = $this->aula('2026-10-04');

        $this->ebd->registrarChamada($aula, [$matricula->id => 'presente']);
        $this->ebd->registrarChamada($aula, [$matricula->id => 'falta']);

        $this->assertSame('falta', EbdPresenca::query()->sole()->status);
    }

    public function test_percentual_null_sem_aula_e_justificada_fora_da_conta(): void
    {
        $matricula = $this->matricula();

        $this->assertNull($matricula->fresh()->percentual());
        $this->assertNull(app(EstatisticasDaEbd::class)->frequenciaDoPeriodo($this->periodo));

        foreach ([['2026-10-04', 'presente'], ['2026-10-11', 'justificada'], ['2026-10-18', 'falta']] as [$data, $status]) {
            $this->ebd->registrarChamada($this->aula($data), [$matricula->id => $status]);
        }

        $this->assertSame(50.0, $matricula->fresh()->load('presencas')->percentual());
    }

    public function test_matriculado_no_meio_so_conta_dali_em_diante(): void
    {
        $velha = $this->aula('2026-10-04');
        $nova = $this->aula('2026-10-18');
        $matricula = $this->matricula(data: '2026-10-11');

        $this->ebd->registrarChamada($velha, []);
        $this->ebd->registrarChamada($nova, [$matricula->id => 'presente']);

        $this->assertSame(1, $matricula->presencas()->count());
    }

    public function test_transferencia_preserva_historico(): void
    {
        $matricula = $this->matricula();
        $this->ebd->registrarChamada($this->aula('2026-10-04'), [$matricula->id => 'presente']);

        $nova = $this->ebd->transferir($matricula, $this->adultos, '2026-10-20');

        $this->assertSame('transferida', $matricula->fresh()->status);
        $this->assertNull($matricula->fresh()->chave_ativa);
        $this->assertSame(1, $matricula->presencas()->count());
        $this->assertSame($this->adultos->id, $nova->classe_id);
    }

    public function test_matricula_ativa_e_unica_por_periodo_e_pessoa(): void
    {
        $membro = $this->membro();
        $primeira = $this->matricula($membro);
        $segunda = $this->matricula($membro, classe: $this->adultos);

        $this->assertSame($primeira->id, $segunda->id);
    }

    private function promocao(): array
    {
        $novo = EbdPeriodo::create(['congregacao_id' => $this->sede->id, 'nome' => '1º tri', 'inicio' => '2027-01-01', 'fim' => '2027-03-31']);
        $moca = $this->matricula($this->membro('Moça', ['data_nascimento' => '2000-01-01']));
        $adulta = $this->matricula($this->membro('Adulta', ['data_nascimento' => '1980-01-01']));

        return [$novo, $moca, $adulta];
    }

    public function test_previa_sugere_e_nao_grava(): void
    {
        [$novo, , $adulta] = $this->promocao();

        $previa = $this->ebd->previaDaPromocao($novo, $this->periodo);

        $this->assertSame($this->adultos->id, collect($previa)->firstWhere('matricula_id', $adulta->id)['classe_sugerida_id']);
        $this->assertSame(2, EbdMatricula::count());
    }

    public function test_promocao_com_ajuste_e_reexecucao_nao_duplica(): void
    {
        [$novo, $moca, $adulta] = $this->promocao();
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $corpo = ['anterior_id' => $this->periodo->id, 'destinos' => [$moca->id => $this->adultos->id, $adulta->id => null]];

        $this->actingAs($secretaria)->post(route('ebd.periodos.promover', $novo), $corpo)->assertRedirect();
        $this->actingAs($secretaria)->post(route('ebd.periodos.promover', $novo), $corpo)->assertRedirect();

        $this->assertSame(1, EbdMatricula::query()->where('periodo_id', $novo->id)->count());
        $this->assertSame($this->adultos->id, EbdMatricula::query()->where('periodo_id', $novo->id)->sole()->classe_id);
    }

    public function test_so_um_periodo_ativo(): void
    {
        $outro = EbdPeriodo::create(['congregacao_id' => $this->sede->id, 'nome' => 'x', 'inicio' => '2027-01-01', 'fim' => '2027-02-01']);

        $this->expectException(ValidationException::class);
        $this->ebd->ativar($outro);
    }

    public function test_periodo_encerrado_e_leitura_menos_para_admin(): void
    {
        $this->periodo->update(['status' => 'encerrado']);
        $aula = $this->aula('2026-10-04');
        $rota = route('ebd.aulas.chamada', [$this->jovens, $aula]);

        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA))->post($rota, ['presencas' => []])->assertSessionHasErrors('periodo');
        $this->actingAs($this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR))->post($rota, ['presencas' => []])->assertSessionHasNoErrors();
    }

    public function test_oferta_vai_para_contagem_aberta_uma_vez(): void
    {
        $this->seed(FinanceiroSeeder::class);
        ContaFinanceira::create(['congregacao_id' => $this->sede->id, 'nome' => 'Caixa', 'tipo' => 'caixa', 'data_saldo_inicial' => '2026-01-01']);
        $this->aula('2026-11-15', ['oferta' => 10.10]);
        EbdAula::create(['classe_id' => $this->adultos->id, 'periodo_id' => $this->periodo->id, 'data' => '2026-11-15', 'oferta' => 20.20]);
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $contagem = $this->ebd->enviarOferta($this->sede->id, '2026-11-15', $usuario);
        $this->assertNull($this->ebd->enviarOferta($this->sede->id, '2026-11-15', $usuario));

        $this->assertSame(ContagemCulto::ABERTA, $contagem?->status);
        $this->assertSame('30.30', $contagem?->itens()->sole()->valor);
        $this->assertSame(0, Lancamento::count());
    }

    public function test_faltas_seguidas_aparecem_em_contato(): void
    {
        $matricula = $this->matricula();

        foreach (['2026-10-04', '2026-10-11', '2026-10-18'] as $data) {
            $this->ebd->registrarChamada($this->aula($data), [$matricula->id => 'falta']);
        }

        $this->assertCount(1, $this->ebd->precisamDeContato($this->jovens->id, $this->periodo->id));

        $this->ebd->registrarChamada($this->aula('2026-10-25'), [$matricula->id => 'presente']);
        $this->assertCount(0, $this->ebd->precisamDeContato($this->jovens->id, $this->periodo->id));
    }

    private function professor(?EbdClasse $classe = null): User
    {
        $membro = $this->membro('Professora');
        EbdClasseProfessor::create(['classe_id' => ($classe ?? $this->jovens)->id, 'periodo_id' => $this->periodo->id, 'membro_id' => $membro->id, 'papel' => 'titular']);

        return $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id]);
    }

    public function test_professor_ve_a_propria_classe_e_nao_a_alheia(): void
    {
        $professora = $this->professor();

        $this->actingAs($professora)->get(route('portal.ebd.classe', $this->jovens))->assertOk();
        $this->actingAs($professora)->get(route('portal.ebd.classe', $this->adultos))->assertNotFound();
        $this->actingAs($professora)->post(route('portal.ebd.chamada', $this->adultos), ['data_aula' => '2026-11-15', 'presencas' => []])->assertNotFound();
        $this->actingAs($professora)->get(route('ebd.index'))->assertForbidden();
    }

    public function test_chamada_pelo_portal_grava_aula_e_presenca(): void
    {
        $professora = $this->professor();
        $matricula = $this->matricula();

        $this->actingAs($professora)->post(route('portal.ebd.chamada', $this->jovens), [
            'data_aula' => '2026-11-15', 'tema' => 'Graça', 'presencas' => [$matricula->id => 'presente'],
        ])->assertRedirect();

        $this->assertSame('Graça', EbdAula::query()->sole()->tema);
        $this->assertSame(1, EbdPresenca::count());
    }

    public function test_crianca_com_alergia_so_leva_o_aviso(): void
    {
        $professora = $this->professor();
        $crianca = Crianca::create(['congregacao_id' => $this->sede->id, 'nome' => 'Lia', 'data_nascimento' => '2020-01-01', 'alergias' => 'Amendoim']);
        $this->ebd->matricular($this->jovens, $this->periodo, 'crianca', $crianca->id, '2026-10-01');

        $resposta = $this->actingAs($professora)->get(route('portal.ebd.classe', $this->jovens));

        $resposta->assertInertia(fn ($p) => $p->where('alunos.0.orientacao_infantil', true)->where('alunos.0.nome', 'Lia'));
        $this->assertStringNotContainsString('Amendoim', (string) $resposta->getContent());
    }

    public function test_isolamento_entre_congregacoes(): void
    {
        $alheia = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA, ['congregacao_id' => $this->filial->id]);

        $this->actingAs($alheia)->get(route('ebd.classes.show', $this->jovens))->assertForbidden();
        $this->actingAs($alheia)->post(route('ebd.periodos.status', $this->periodo), ['status' => 'encerrado'])->assertForbidden();

        $classe = EbdClasse::create(['congregacao_id' => $this->filial->id, 'nome' => 'F']);
        $this->actingAs($alheia)->post(route('ebd.matriculas.store', $classe), [
            'periodo_id' => $this->periodo->id, 'tipo' => 'membro', 'pessoa_id' => $this->membro()->id,
        ])->assertNotFound();
    }

    public function test_matricula_nao_aceita_pessoa_de_outra_congregacao(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $alheio = Visitante::create(['congregacao_id' => $this->filial->id, 'nome' => 'Rita']);

        $this->actingAs($secretaria)->post(route('ebd.matriculas.store', $this->jovens), [
            'periodo_id' => $this->periodo->id, 'tipo' => 'visitante', 'pessoa_id' => $alheio->id,
        ])->assertNotFound();
    }

    public function test_lider_entra_so_se_for_do_departamento_ebd(): void
    {
        $membro = $this->membro('Breno');
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO, ['membro_id' => $membro->id]);

        $this->actingAs($lider)->get(route('ebd.index'))->assertForbidden();

        $departamento = Departamento::create(['congregacao_id' => $this->sede->id, 'nome' => 'EBD']);
        $departamento->lideres()->create(['membro_id' => $membro->id]);

        $this->actingAs($lider)->get(route('ebd.index'))->assertOk();
    }

    public function test_publico_filtra_por_classe_e_professores(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $aluna = $this->membro('Aluna');
        $this->membro('Fora');
        $this->matricula($aluna);
        $professora = $this->professor();
        $publico = app(PublicoDaComunicacao::class);

        $this->assertSame([$aluna->id], $publico->resolver(['ebd_classe_id' => $this->jovens->id], $usuario)->pluck('id')->all());
        $this->assertSame([$professora->membro_id], $publico->resolver(['ebd_professores' => true], $usuario)->pluck('id')->all());
    }

    public function test_conversao_de_visitante_atualiza_a_chave(): void
    {
        $visitante = Visitante::create(['congregacao_id' => $this->sede->id, 'nome' => 'Rita']);
        $matricula = $this->ebd->matricular($this->jovens, $this->periodo, 'visitante', $visitante->id, '2026-10-01');
        $membro = $this->membro('Rita');

        VinculosDePessoa::repassar($visitante->id, $membro->id);

        $this->assertSame($this->periodo->id.':m'.$membro->id, $matricula->fresh()->chave_ativa);
    }

    public function test_paginas_e_documentos_abrem(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $this->matricula();
        $this->aula('2026-11-15');

        foreach ([route('ebd.index'), route('ebd.periodos.index'), route('ebd.classes.show', $this->jovens), route('ebd.classes.chamada', $this->jovens),
            route('ebd.classes.caderneta', $this->jovens), route('ebd.classes.excel', $this->jovens), route('ebd.quadro'),
            route('ebd.periodos.relatorio', $this->periodo), route('ebd.periodos.promocao', $this->periodo)] as $url) {
            $this->actingAs($secretaria)->get($url)->assertOk();
        }
    }

    public function test_edicao_da_classe_muda_os_dados_e_inativa(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->put(route('ebd.classes.update', $this->jovens), [
            'congregacao_id' => $this->sede->id, 'nome' => 'Jovens e adolescentes', 'idade_minima' => 12, 'idade_maxima' => 29, 'ordem' => 3, 'ativa' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->jovens->refresh();
        $this->assertSame('Jovens e adolescentes', $this->jovens->nome);
        $this->assertSame(12, $this->jovens->idade_minima);
        $this->assertFalse($this->jovens->ativa);
    }

    public function test_ficha_da_classe_entrega_os_campos_de_edicao(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($admin)->get(route('ebd.classes.show', $this->jovens))->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->where('classe.idade_minima', 15)->where('classe.ativa', true)->where('classe.ordem', 1));
    }
}
