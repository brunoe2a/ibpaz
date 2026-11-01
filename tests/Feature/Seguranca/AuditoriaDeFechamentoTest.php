<?php

namespace Tests\Feature\Seguranca;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\TipoCongregacao;
use App\Http\Controllers\WebhookWhatsAppController;
use App\Models\Congregacao;
use App\Models\Inventario;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\Visitante;
use App\Models\WhatsAppConexao;
use App\Notifications\AvisoDoSistema;
use App\Support\Permissoes;
use App\Support\VinculosDePessoa;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/** Olha o sistema inteiro: quem cria tabela, rota ou item de menu cai aqui se esquecer. */
class AuditoriaDeFechamentoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_toda_coluna_de_pessoa_esta_no_registro(): void
    {
        $conhecidas = [...array_keys(VinculosDePessoa::tabelas()), ...VinculosDePessoa::SO_REFERENCIA, ...VinculosDePessoa::TRATADAS_A_PARTE];

        $fora = collect(Schema::getTableListing(schemaQualified: false))
            ->filter(fn (string $tabela): bool => collect(Schema::getColumnListing($tabela))
                ->contains(fn (string $coluna): bool => preg_match('/(membro|visitante)(_[a-z]+)?_id$/', $coluna) === 1))
            ->diff($conhecidas)
            ->values()
            ->all();

        $this->assertSame([], $fora);
    }

    public function test_anonimizar_nao_deixa_o_nome_em_tabela_nenhuma(): void
    {
        $sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $base = ['congregacao_id' => $sede->id, 'status' => StatusMembro::Ativo, 'forma_entrada' => FormaEntrada::CadastroInicial];
        $membro = Membro::create([...$base, 'nome' => 'Zuleika Quintanilha', 'email' => 'zuleika@exemplo.com', 'celular' => '65999990000']);
        Membro::create([...$base, 'nome' => 'Rui', 'conjuge_membro_id' => $membro->id, 'conjuge_nome' => 'Zuleika Quintanilha']);
        $conta = $this->usuarioComPapel(Permissoes::PAPEL_MEMBRO, ['membro_id' => $membro->id, 'name' => 'Zuleika Quintanilha', 'email' => 'zuleika.conta@exemplo.com']);
        $conta->notify(new AvisoDoSistema('Zuleika Quintanilha', 'texto'));
        Visitante::create(['congregacao_id' => $sede->id, 'nome' => 'Zuleika Quintanilha', 'membro_id' => $membro->id, 'categoria' => 'visitante', 'situacao' => 'novo']);
        PequenoGrupo::create(['congregacao_id' => $sede->id, 'nome' => 'PG', 'inicio_em' => '2026-01-01', 'anfitriao_membro_id' => $membro->id, 'endereco' => 'Casa da Zuleika Quintanilha']);
        $membro->update(['observacoes' => 'Zuleika Quintanilha editada']);

        $this->artisan('ibpaz:anonimizar-membro', ['membro' => $membro->id, '--force' => true])->assertSuccessful();

        $sobrou = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $tabela) {
            foreach (DB::table($tabela)->get() as $linha) {
                $texto = (string) json_encode($linha, JSON_UNESCAPED_UNICODE);

                if (str_contains($texto, 'Zuleika') || str_contains($texto, 'zuleika') || str_contains($texto, '65999990000')) {
                    $sobrou[] = $tabela;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($sobrou)));
    }

    /** @return array<string, array{string}> */
    public static function papeis(): array
    {
        return collect(Permissoes::PAPEIS)->mapWithKeys(fn (string $papel): array => [$papel => [$papel]])->all();
    }

    #[DataProvider('papeis')]
    public function test_url_direta_respeita_a_permissao_de_cada_papel(string $papel): void
    {
        $usuario = $this->usuarioComPapel($papel, ['congregacao_id' => Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true])->id]);
        $falhas = [];

        foreach (Route::getRoutes() as $rota) {
            if (! in_array('GET', $rota->methods(), true) || str_contains($rota->uri(), '{')) {
                continue;
            }

            $exigidas = collect($rota->gatherMiddleware())
                ->filter(fn ($m): bool => is_string($m) && str_starts_with($m, 'permission:'))
                ->map(fn (string $m): string => substr($m, 11));

            foreach ($exigidas as $exigida) {
                if (! $usuario->canAny(explode('|', $exigida))) {
                    $status = $this->actingAs($usuario)->get('/'.$rota->uri())->status();

                    if ($status !== 403) {
                        $falhas[] = "{$rota->uri()} deu {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $falhas);
    }

    public function test_webhook_recusa_conexao_sem_token_configurado(): void
    {
        WhatsAppConexao::create(['congregacao_id' => Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true])->id, 'nome' => 'Igreja', 'instancia' => 'ibpaz', 'base_url' => 'https://exemplo.test', 'api_key' => 'teste']);

        $this->postJson('/webhooks/whatsapp/ibpaz', ['event' => 'connection.update'], ['X-Webhook-Token' => WebhookWhatsAppController::class])->assertUnauthorized();
    }

    public function test_menu_nao_aponta_para_permissao_que_nao_existe(): void
    {
        preg_match_all("/permission: '([^']+)'/", (string) file_get_contents(resource_path('js/components/AppSidebar.vue')), $achadas);

        $this->assertNotEmpty($achadas[1]);
        $this->assertSame([], array_values(array_diff(array_unique($achadas[1]), Permissoes::todas())));
    }

    public function test_rota_autenticada_e_pdf_levam_noindex(): void
    {
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $this->actingAs($usuario)->get(route('dashboard'))->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->actingAs($usuario)->get(route('membros.index'))->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_conferencia_libera_camera_e_worker_do_leitor(): void
    {
        $this->seed(PermissionSeeder::class);
        $usuario = $this->usuarioComPapel(Permissoes::PAPEL_PASTOR);
        $sede = Congregacao::create(['nome' => 'Sede', 'tipo' => TipoCongregacao::Sede, 'ativa' => true]);
        $inventario = Inventario::create(['congregacao_id' => $sede->id, 'nome' => 'A', 'inicio' => '2026-11-01']);

        $resposta = $this->actingAs($usuario)->get(route('patrimonio.inventarios.conferencia', $inventario));

        $this->assertStringContainsString("worker-src 'self' blob:", (string) $resposta->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=(self)', (string) $resposta->headers->get('Permissions-Policy'));
    }
}
