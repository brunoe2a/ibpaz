<?php

namespace App\Http\Controllers\Site\Concerns;

use App\Models\Congregacao;
use App\Rules\CongregacaoPermitida;
use App\Services\ImagemDoSite;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * O que as tres telas do site (configuracao, banners, lideranca) repetem:
 * qual congregacao esta aberta, quais o usuario alcanca e a troca de imagem.
 */
trait GestaoDoSite
{
    /**
     * Congregacao da tela: `?congregacao=` (validada pelo alcance do usuario)
     * ou, sem ele, a do usuario ou a sede.
     */
    protected function congregacaoDaGestao(Request $request): Congregacao
    {
        $usuario = $request->user();
        $informada = $request->query('congregacao');

        $id = is_string($informada) && ctype_digit($informada)
            ? (int) $informada
            : ($usuario->congregacao_id ?? Congregacao::sede()?->id);

        abort_if($id === null, 404, 'Nenhuma congregação cadastrada.');

        (new CongregacaoPermitida($usuario))->validate('congregacao', $id, fn () => abort(403));

        return Congregacao::query()->findOrFail($id);
    }

    /**
     * Congregacoes que o usuario pode escolher na tela.
     *
     * @return Collection<int, Congregacao>
     */
    protected function congregacoesDaGestao(Request $request): Collection
    {
        $usuario = $request->user();

        return Congregacao::query()
            ->ativas()
            ->when(! $usuario?->veTodasCongregacoes(), fn ($consulta) => $consulta->whereKey($usuario?->congregacao_id))
            ->orderByRaw("tipo = 'sede' desc")
            ->orderBy('nome')
            ->get(['id', 'nome', 'tipo']);
    }

    protected function garantirAlcance(Request $request, int $congregacaoId): void
    {
        abort_unless($request->user()?->alcancaCongregacao($congregacaoId), 403);
    }

    /**
     * Grava a imagem nova e so entao apaga a anterior. Arquivo que nao vira
     * imagem legivel e erro de formulario, nao troca silenciosa.
     */
    protected function trocarImagem(UploadedFile $nova, ?string $anterior, string $campo, int $ladoMaximo = 1920): string
    {
        $servico = app(ImagemDoSite::class);
        $uuid = $servico->guardar($nova, $ladoMaximo);

        if ($uuid === null) {
            throw ValidationException::withMessages([
                $campo => 'Não foi possível processar a imagem. Envie um arquivo JPG ou PNG válido.',
            ]);
        }

        $servico->apagar($anterior);

        return $uuid;
    }
}
