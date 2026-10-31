<?php

namespace Tests\Feature\Ui;

use App\Enums\PublicoDoEvento;
use App\Enums\StatusEvento;
use App\Models\Congregacao;
use App\Models\Evento;
use App\Support\IdentidadeDoInscrito;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TraducaoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function arquivos(): array
    {
        return [
            'validation' => ['validation'],
            'auth' => ['auth'],
            'passwords' => ['passwords'],
            'pagination' => ['pagination'],
        ];
    }

    /** Atualizar o Laravel pode trazer mensagem nova: aqui ela não passa em inglês. */
    #[DataProvider('arquivos')]
    public function test_nenhuma_mensagem_do_laravel_fica_sem_traducao(string $arquivo): void
    {
        $original = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$arquivo}.php");
        $traduzido = require lang_path("pt_BR/{$arquivo}.php");

        unset($original['custom'], $original['attributes'], $traduzido['custom'], $traduzido['attributes']);

        $this->assertSame([], array_values(array_diff(array_keys(Arr::dot($original)), array_keys(Arr::dot($traduzido)))));
    }

    public function test_mensagem_padrao_sai_em_portugues(): void
    {
        app()->setLocale('pt_BR');

        $erros = Validator::make(['email' => ''], ['email' => 'required'])->errors();

        $this->assertSame('O campo e-mail é obrigatório.', $erros->first('email'));
    }

    public function test_formulario_de_inscricao_mostra_os_erros_em_portugues(): void
    {
        $evento = Evento::factory()->create([
            'congregacao_id' => Congregacao::factory()->sede()->create()->id,
            'status' => StatusEvento::InscricoesAbertas,
            'data_inicio' => now()->addDays(10),
            'data_fim' => now()->addDays(10),
            'valor_inscricao' => 0,
            'inscricao_publica' => true,
            'publico_inscricao' => PublicoDoEvento::Todos,
        ]);

        $identidade = IdentidadeDoInscrito::nova('00474330192', '1991-01-01', null);

        $this->withSession([IdentidadeDoInscrito::chave($evento) => [
            'documento_hash' => $identidade->documentoHash,
            'membro_id' => null,
            'expira_em' => $identidade->expiraEm,
        ]])->post("/inscricoes/{$evento->slug}/dados", ['nome' => 'Maria'])->assertSessionHasErrors([
            'telefone' => 'O campo telefone é obrigatório.',
            'email' => 'O campo e-mail é obrigatório.',
        ]);
    }
}
