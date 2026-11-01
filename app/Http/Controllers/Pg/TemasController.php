<?php

namespace App\Http\Controllers\Pg;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pg\Concerns\RecorteDoPg;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Rules\CongregacaoPermitida;
use App\Services\ArquivoDoSistema;
use App\Services\Pg\AcessoAoPg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TemasController extends Controller
{
    use RecorteDoPg;

    /** Campo do formulario => coluna. O material da semana e o PRE e o POS da reuniao. */
    private const MATERIAIS = ['material' => 'material_pdf', 'material_antes' => 'material_antes', 'material_depois' => 'material_depois'];

    private const REGRA_DO_ARQUIVO = ['nullable', 'file', 'mimes:pdf', 'max:20480'];

    public function __construct(
        private readonly AcessoAoPg $acesso,
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    public function index(Request $request): Response
    {
        $this->garantirRecorte($request);
        $congregacao = $this->congregacaoDaTela($request);

        return inertia('Pg/Temas', [
            'congregacao_id' => $congregacao,
            'temas' => PgTema::query()->where('congregacao_id', $congregacao)->latest('data')->limit(100)->get()
                ->map(fn (PgTema $t): array => [
                    'id' => $t->id,
                    'data' => $t->data->toDateString(),
                    'titulo' => $t->titulo,
                    'material_url' => $this->arquivos->url($t->material_pdf),
                    'material_antes_url' => $this->arquivos->url($t->material_antes),
                    'material_depois_url' => $this->arquivos->url($t->material_depois),
                    'em_uso' => PgReuniao::query()->where('tema_id', $t->id)->exists(),
                ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->garantirRecorte($request);

        $dados = $request->validate([
            'congregacao_id' => ['required', 'integer', new CongregacaoPermitida($request->user())],
            ...$this->regras(),
        ]);

        $tema = new PgTema([
            'congregacao_id' => $dados['congregacao_id'],
            'data' => $dados['data_tema'],
            'titulo' => $dados['titulo'],
        ]);
        $this->guardarMateriais($request, $tema);
        $tema->save();

        return back();
    }

    /** A congregacao nao muda aqui: o tema pode ja estar em relatorios dela. */
    public function update(Request $request, PgTema $tema): RedirectResponse
    {
        $this->garantirTema($request, $tema);

        $dados = $request->validate($this->regras());

        $tema->fill(['data' => $dados['data_tema'], 'titulo' => $dados['titulo']]);
        $this->guardarMateriais($request, $tema);
        $tema->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tema atualizado.']);

        return back();
    }

    /**
     * Tema usado em reuniao nao sai. A chave do relatorio e `nullOnDelete`: apagar o
     * tema deixaria o historico sem o titulo. Para consertar, edita-se o tema.
     */
    public function destroy(Request $request, PgTema $tema): RedirectResponse
    {
        $this->garantirTema($request, $tema);

        if (PgReuniao::query()->where('tema_id', $tema->id)->exists()) {
            throw ValidationException::withMessages(['tema' => 'Este tema já está em relatórios. Edite o tema em vez de excluir.']);
        }

        $tema->delete();

        foreach (self::MATERIAIS as $coluna) {
            $this->arquivos->apagar($tema->getAttribute($coluna));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tema excluído.']);

        return back();
    }

    /** @return array<string, list<string>> */
    private function regras(): array
    {
        return [
            'data_tema' => ['required', 'date'],
            'titulo' => ['required', 'string', 'max:255'],
            ...array_fill_keys(array_keys(self::MATERIAIS), self::REGRA_DO_ARQUIVO),
        ];
    }

    private function guardarMateriais(Request $request, PgTema $tema): void
    {
        foreach (self::MATERIAIS as $campo => $coluna) {
            $tema->setAttribute($coluna, $this->arquivos->substituir($request->file($campo), $tema->getAttribute($coluna), 'pg-temas'));
        }
    }

    private function garantirTema(Request $request, PgTema $tema): void
    {
        $this->garantirRecorte($request);
        $usuario = $request->user();
        abort_unless($usuario->veTodasCongregacoes() || $tema->congregacao_id === $usuario->congregacao_id, 403);
    }
}
