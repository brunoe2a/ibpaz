<?php

namespace App\Http\Middleware;

use App\Enums\TipoCongregacao;
use App\Models\Congregacao;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descobre de qual congregacao o site esta pedindo dados.
 *
 * Sem `?congregacao=` vale a sede. Com ele, so vale um inteiro positivo de
 * congregacao ativa: qualquer outra coisa e 404, nunca a sede "por engano"
 * (o site mostraria os horarios da sede como se fossem da filial).
 */
class ResolverCongregacaoDoSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $valor = $request->query('congregacao');

        if ($valor === null || $valor === '') {
            $congregacao = Congregacao::query()->ativas()->where('tipo', TipoCongregacao::Sede)->first();
        } else {
            $congregacao = is_string($valor) && ctype_digit($valor)
                ? Congregacao::query()->ativas()->find((int) $valor)
                : null;
        }

        if ($congregacao === null) {
            abort(404, 'Congregação não encontrada.');
        }

        $request->attributes->set('congregacao', $congregacao);

        return $next($request);
    }

    /** Congregacao ja resolvida pelo middleware `site.congregacao`. */
    public static function da(Request $request): Congregacao
    {
        $congregacao = $request->attributes->get('congregacao');

        if (! $congregacao instanceof Congregacao) {
            abort(404, 'Congregação não encontrada.');
        }

        return $congregacao;
    }
}
