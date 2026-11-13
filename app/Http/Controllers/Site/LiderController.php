<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\Concerns\GestaoDoSite;
use App\Http\Requests\Site\LiderRequest;
use App\Models\Membro;
use App\Models\SiteLider;
use App\Services\ImagemDoSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LiderController extends Controller
{
    use GestaoDoSite;

    public function index(Request $request, ImagemDoSite $imagens): Response
    {
        $congregacao = $this->congregacaoDaGestao($request);

        return Inertia::render('Site/Lideranca', [
            'congregacao_id' => $congregacao->id,
            'congregacoes' => $this->congregacoesDaGestao($request),
            'lideres' => SiteLider::query()
                ->where('congregacao_id', $congregacao->id)
                ->orderBy('ordem')
                ->orderBy('id')
                ->get()
                ->map(fn (SiteLider $lider): array => [
                    'id' => $lider->id,
                    'membro_id' => $lider->membro_id,
                    'nome' => $lider->nome,
                    'cargo' => $lider->cargo,
                    'descricao' => $lider->descricao,
                    'foto_url' => $imagens->url($lider->foto),
                    'instagram' => $lider->instagram,
                    'ordem' => $lider->ordem,
                    'ativo' => $lider->ativo,
                ])
                ->all(),
            // Para puxar o nome de um membro; o vinculo nunca sai na API.
            'membros' => Membro::opcoesDeSelect(
                Membro::query()->where('congregacao_id', $congregacao->id)->presentes(),
            ),
        ]);
    }

    public function store(LiderRequest $request): RedirectResponse
    {
        $dados = $request->dadosDoLider();
        $foto = $request->file('foto');

        if ($foto !== null) {
            $dados['foto'] = $this->trocarImagem($foto, null, 'foto', 800);
        }

        SiteLider::query()->create($dados);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Líder cadastrado.']);

        return back();
    }

    public function update(LiderRequest $request, SiteLider $lider): RedirectResponse
    {
        $lider->fill($request->dadosDoLider());

        $foto = $request->file('foto');

        if ($foto !== null) {
            $lider->foto = $this->trocarImagem($foto, $lider->foto, 'foto', 800);
        }

        $lider->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Líder atualizado.']);

        return back();
    }

    public function destroy(Request $request, SiteLider $lider, ImagemDoSite $imagens): RedirectResponse
    {
        $this->garantirAlcance($request, $lider->congregacao_id);

        $imagens->apagar($lider->foto);
        $lider->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Líder removido.']);

        return back();
    }
}
