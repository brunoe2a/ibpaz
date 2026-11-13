<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\Concerns\GestaoDoSite;
use App\Http\Requests\Site\BannerRequest;
use App\Models\SiteBanner;
use App\Services\ImagemDoSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BannerController extends Controller
{
    use GestaoDoSite;

    public function index(Request $request, ImagemDoSite $imagens): Response
    {
        $congregacao = $this->congregacaoDaGestao($request);

        return Inertia::render('Site/Banners', [
            'congregacao_id' => $congregacao->id,
            'congregacoes' => $this->congregacoesDaGestao($request),
            'banners' => SiteBanner::query()
                ->where('congregacao_id', $congregacao->id)
                ->orderBy('ordem')
                ->orderBy('id')
                ->get()
                ->map(fn (SiteBanner $banner): array => [
                    'id' => $banner->id,
                    'rotulo' => $banner->rotulo,
                    'titulo' => $banner->titulo,
                    'texto' => $banner->texto,
                    'botao_texto' => $banner->botao_texto,
                    'botao_url' => $banner->botao_url,
                    'imagem_url' => $imagens->url($banner->imagem),
                    'ordem' => $banner->ordem,
                    'ativo' => $banner->ativo,
                    'inicio_em' => $banner->inicio_em?->toDateString(),
                    'fim_em' => $banner->fim_em?->toDateString(),
                ])
                ->all(),
        ]);
    }

    public function store(BannerRequest $request): RedirectResponse
    {
        $imagem = $this->trocarImagem($request->file('imagem'), null, 'imagem');

        SiteBanner::query()->create([...$request->dadosDoBanner(), 'imagem' => $imagem]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Banner cadastrado.']);

        return back();
    }

    public function update(BannerRequest $request, SiteBanner $banner): RedirectResponse
    {
        $banner->fill($request->dadosDoBanner());

        $nova = $request->file('imagem');

        if ($nova !== null) {
            $banner->imagem = $this->trocarImagem($nova, $banner->imagem, 'imagem');
        }

        $banner->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Banner atualizado.']);

        return back();
    }

    public function destroy(Request $request, SiteBanner $banner, ImagemDoSite $imagens): RedirectResponse
    {
        $this->garantirAlcance($request, $banner->congregacao_id);

        $imagens->apagar($banner->imagem);
        $banner->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Banner removido.']);

        return back();
    }
}
