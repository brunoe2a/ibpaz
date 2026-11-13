<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\Concerns\GestaoDoSite;
use App\Http\Requests\Site\ConfiguracaoRequest;
use App\Models\SiteConfiguracao;
use App\Models\SiteToken;
use App\Services\ImagemDoSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Textos e dados de contato do site, por congregacao, e os tokens da API que
 * o site usa para ler tudo isso.
 */
class ConfiguracaoController extends Controller
{
    use GestaoDoSite;

    public function edit(Request $request, ImagemDoSite $imagens): Response
    {
        $congregacao = $this->congregacaoDaGestao($request);
        $podeGerenciarTokens = (bool) $request->user()?->veTodasCongregacoes();
        $configuracao = SiteConfiguracao::query()->where('congregacao_id', $congregacao->id)->first();

        return Inertia::render('Site/Configuracao', [
            'congregacao_id' => $congregacao->id,
            'congregacoes' => $this->congregacoesDaGestao($request),
            'configuracao' => [
                'apresentacao' => $configuracao?->apresentacao,
                'missao' => $configuracao?->missao,
                'visao' => $configuracao?->visao,
                'valores' => $configuracao->valores ?? [],
                'notas' => $configuracao->notas ?? [],
                'whatsapp' => $configuracao?->whatsapp,
                'instagram_url' => $configuracao?->instagram_url,
                'facebook_url' => $configuracao?->facebook_url,
                'youtube_url' => $configuracao?->youtube_url,
                'grupo_whatsapp_url' => $configuracao?->grupo_whatsapp_url,
                'mapa_url' => $configuracao?->mapa_url,
                'latitude' => $configuracao?->latitude,
                'longitude' => $configuracao?->longitude,
                'pix_tipo' => $configuracao?->pix_tipo,
                'pix_chave' => $configuracao?->pix_chave,
                'pix_recebedor' => $configuracao?->pix_recebedor,
                'cnpj' => $configuracao?->cnpj,
                'pix_qr_url' => $imagens->url($configuracao?->pix_qr_imagem),
                'pg_coordenacao_nome' => $configuracao?->pg_coordenacao_nome,
                'pg_coordenacao_whatsapp' => $configuracao?->pg_coordenacao_whatsapp,
                'pg_texto' => $configuracao?->pg_texto,
            ],
            'podeGerenciarTokens' => $podeGerenciarTokens,
            // Tokens valem para todas as congregacoes: so quem ve todas os lista.
            // Nunca `token_hash`: so o que a tela precisa para listar e revogar.
            'tokens' => ! $podeGerenciarTokens ? null : SiteToken::query()
                ->orderByDesc('id')
                ->get(['id', 'nome', 'created_at', 'ultimo_uso_em', 'revogado_em'])
                ->map(fn (SiteToken $token): array => [
                    'id' => $token->id,
                    'nome' => $token->nome,
                    'created_at' => $token->created_at?->toIso8601String(),
                    'ultimo_uso_em' => $token->ultimo_uso_em?->toIso8601String(),
                    'revogado_em' => $token->revogado_em?->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    public function update(ConfiguracaoRequest $request): RedirectResponse
    {
        $congregacaoId = $request->integer('congregacao_id');
        $configuracao = SiteConfiguracao::query()->firstOrNew(['congregacao_id' => $congregacaoId]);

        $configuracao->fill($request->dadosDaConfiguracao());

        $qr = $request->file('pix_qr_imagem');

        if ($qr !== null) {
            $configuracao->pix_qr_imagem = $this->trocarImagem($qr, $configuracao->pix_qr_imagem, 'pix_qr_imagem', 800);
        }

        $configuracao->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração do site salva.']);

        return back();
    }
}
