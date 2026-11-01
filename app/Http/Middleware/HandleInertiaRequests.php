<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\MuralDoUsuario;
use App\Support\Permissoes;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'versao' => config('app.versao'),
            'auth' => [
                'user' => $user,
                // Mapa `modulo.acao => bool` consumido pelo `usePermissoes()`. Ele
                // decide quais itens de menu e botoes aparecem — a autorizacao de
                // verdade continua nas rotas e policies; isto e so a fachada.
                'can' => $user === null ? (object) [] : $this->permissoes($user),
                'papel' => $user?->papel(),
                'tem_portal' => $user?->membro_id !== null,
                'congregacao_id' => $user?->congregacao_id,
                've_todas_congregacoes' => $user?->veTodasCongregacoes() ?? false,
            ],
            // Conta a cada navegacao. Sem Reverb, e o que basta para o sino.
            'avisos_nao_lidos' => fn (): int => $user === null ? 0 : app(MuralDoUsuario::class)->naoLidos($user),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function permissoes(User $user): array
    {
        $mapa = [];

        foreach (Permissoes::todas() as $permissao) {
            $mapa[$permissao] = $user->can($permissao);
        }

        return $mapa;
    }
}
