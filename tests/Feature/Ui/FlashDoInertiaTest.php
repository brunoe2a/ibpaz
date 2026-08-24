<?php

namespace Tests\Feature\Ui;

use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

/**
 * O contrato de flash do Inertia v3.
 *
 * `Inertia::flash('chave', ...)` grava em `SessionKey::FLASH_DATA` e e a UNICA
 * coisa que vira `page.flash` no cliente — o que `router.on('flash', ...)`
 * escuta em `resources/js/lib/flashToast.ts` e nas telas que leem
 * `flash.senha_temporaria` / `flash.conflitos`. O `RedirectResponse::with()`
 * do Laravel grava a chave literal na sessao, num lugar que o Inertia nunca
 * le de volta: o toast simplesmente nao aparece, e nada quebra — nem o
 * controller, nem o teste que so olha a sessao.
 *
 * Foi exatamente assim que 81 chamadas em 11 controllers passaram meses
 * mudas (achado da revisao final do branch `feature/pre-cadastro-membros`).
 * Este arquivo fecha as duas pontas: o guarda estatico impede a volta do
 * padrao antigo, e os testes de HTTP provam que o mecanismo novo chega mesmo
 * ao `page.flash`.
 */
class FlashDoInertiaTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    /**
     * Chaves que o frontend le de `page.flash` — nenhuma delas pode voltar a
     * ser flasheada pelo `->with()` do Laravel.
     */
    private const CHAVES_DE_FLASH = ['toast', 'senha_temporaria', 'conflitos', 'conflitoCpf'];

    public function test_nenhum_controller_usa_o_with_do_laravel_para_flash_de_ui(): void
    {
        $achados = [];

        foreach ($this->arquivosDeControllers() as $caminho) {
            $codigo = $this->semComentarios((string) file_get_contents($caminho));

            foreach (self::CHAVES_DE_FLASH as $chave) {
                if (str_contains($codigo, "->with('{$chave}'")) {
                    $achados[] = basename($caminho).": ->with('{$chave}', ...)";
                }
            }
        }

        $this->assertSame([], $achados, implode("\n", [
            'Flash de UI pelo `->with()` do Laravel — o Inertia nunca publica isso em `page.flash`,',
            'entao a mensagem nunca chega na tela. Trocar por `Inertia::flash(\'chave\', [...])`',
            'antes do `return`. Ocorrencias:',
            ...$achados,
        ]));
    }

    public function test_toast_de_sucesso_chega_no_flash_do_inertia(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        Congregacao::create([
            'nome' => 'IBPaz Sede',
            'tipo' => TipoCongregacao::Sede,
            'ativa' => true,
        ]);

        $this->actingAs($admin)->post(route('congregacoes.store'), [
            'nome' => 'IBPaz Filial Coxipó',
            'tipo' => TipoCongregacao::Filial->value,
            'ativa' => true,
        ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'success');
    }

    public function test_toast_de_erro_chega_no_flash_do_inertia(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);

        $sede = Congregacao::create([
            'nome' => 'IBPaz Sede',
            'tipo' => TipoCongregacao::Sede,
            'ativa' => true,
        ]);

        // A sede nao pode ser excluida — o controller responde com um toast de
        // erro em vez de um erro de validacao, entao e o unico retorno visual
        // que o operador tem.
        $this->actingAs($admin)
            ->delete(route('congregacoes.destroy', $sede))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'error');
    }

    /**
     * @return list<string>
     */
    private function arquivosDeControllers(): array
    {
        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(app_path('Http/Controllers'))
        );

        $arquivos = [];

        foreach ($iterador as $arquivo) {
            if ($arquivo->getExtension() === 'php') {
                $arquivos[] = $arquivo->getPathname();
            }
        }

        sort($arquivos);

        return $arquivos;
    }

    /**
     * Comentario que *cita* o padrao antigo (e existe um, explicando por que
     * ele nao funciona) nao pode reprovar o guarda.
     */
    private function semComentarios(string $codigo): string
    {
        $limpo = '';

        foreach (token_get_all($codigo) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $limpo .= is_array($token) ? $token[1] : $token;
        }

        return $limpo;
    }
}
