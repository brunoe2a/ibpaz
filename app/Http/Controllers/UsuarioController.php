<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUsuarioRequest;
use App\Http\Requests\UpdateUsuarioRequest;
use App\Models\Congregacao;
use App\Models\User;
use App\Services\ArquivoDoSistema;
use App\Support\Permissoes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioController extends Controller
{
    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'papel' => (string) $request->query('papel', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $usuarios = User::query()
            ->with(['roles:id,name', 'congregacao:id,nome'])
            ->when($filtros['busca'] !== '', function ($query) use ($filtros): void {
                $termo = '%'.$filtros['busca'].'%';
                $query->where(function ($q) use ($termo): void {
                    $q->where('name', 'like', $termo)->orWhere('email', 'like', $termo);
                });
            })
            ->when($filtros['papel'] !== '', fn ($query) => $query->whereHas(
                'roles',
                fn ($q) => $q->where('name', $filtros['papel'])
            ))
            ->when($filtros['status'] !== '', fn ($query) => $query->where('ativo', $filtros['status'] === 'ativo'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $usuario): array => [
                'id' => $usuario->id,
                'name' => $usuario->name,
                'email' => $usuario->email,
                'ativo' => $usuario->ativo,
                'foto_url' => $this->arquivos->url($usuario->foto),
                'papel' => $usuario->papel(),
                'papel_rotulo' => Permissoes::ROTULOS_PAPEIS[$usuario->papel()] ?? '—',
                'congregacao_id' => $usuario->congregacao_id,
                'congregacao_nome' => $usuario->congregacao?->nome,
                'criado_em' => $usuario->created_at?->format('d/m/Y'),
            ]);

        return inertia('Usuarios/Index', [
            'usuarios' => $usuarios,
            'filtros' => $filtros,
            'papeis' => $this->papeisParaSelect(),
            'congregacoes' => Congregacao::query()
                ->orderBy('nome')
                ->get(['id', 'nome', 'tipo', 'ativa']),
            'estatisticas' => [
                'total' => User::count(),
                'ativos' => User::where('ativo', true)->count(),
                'inativos' => User::where('ativo', false)->count(),
                'administradores' => User::role(Permissoes::PAPEL_ADMINISTRADOR)->count(),
            ],
        ]);
    }

    public function store(StoreUsuarioRequest $request): RedirectResponse
    {
        $dados = $request->validated();

        $usuario = new User;
        $usuario->name = $dados['name'];
        $usuario->email = $dados['email'];
        $usuario->password = Hash::make($dados['password']);
        $usuario->congregacao_id = $dados['congregacao_id'] ?? null;
        $usuario->ativo = (bool) ($dados['ativo'] ?? true);
        $usuario->email_verified_at = now();

        if ($request->hasFile('foto')) {
            $usuario->foto = $this->guardarFoto($request);
        }

        $usuario->save();
        $usuario->syncRoles([$dados['papel']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuário cadastrado com sucesso.',
        ]);

        return back();
    }

    public function update(UpdateUsuarioRequest $request, User $usuario): RedirectResponse
    {
        $dados = $request->validated();

        // Um administrador sozinho na base nao pode se rebaixar: se isso passar,
        // ninguem mais consegue administrar o sistema.
        if ($usuario->ehAdministrador()
            && $dados['papel'] !== Permissoes::PAPEL_ADMINISTRADOR
            && $this->ehUltimoAdministrador($usuario)) {
            return back()->withErrors([
                'papel' => 'Este é o último administrador do sistema. Promova outro usuário antes de alterar o perfil deste.',
            ]);
        }

        $usuario->name = $dados['name'];
        $usuario->email = $dados['email'];
        $usuario->congregacao_id = $dados['congregacao_id'] ?? null;
        $usuario->ativo = (bool) ($dados['ativo'] ?? true);

        if (! empty($dados['password'])) {
            $usuario->password = Hash::make($dados['password']);
        }

        if ($request->boolean('remover_foto') && $usuario->foto !== null) {
            Storage::disk(config('filesystems.default'))->delete($usuario->foto);
            $usuario->foto = null;
        }

        if ($request->hasFile('foto')) {
            if ($usuario->foto !== null) {
                Storage::disk(config('filesystems.default'))->delete($usuario->foto);
            }

            $usuario->foto = $this->guardarFoto($request);
        }

        $usuario->save();
        $usuario->syncRoles([$dados['papel']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuário atualizado com sucesso.',
        ]);

        return back();
    }

    /** Liga/desliga o acesso sem apagar o historico do usuario. */
    public function alternarStatus(Request $request, User $usuario): RedirectResponse
    {
        abort_unless($request->user()->can('usuarios.editar'), 403);

        if ($usuario->is($request->user()) && $usuario->ativo) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Você não pode desativar a sua própria conta.',
            ]);

            return back();
        }

        if ($usuario->ativo && $this->ehUltimoAdministrador($usuario)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Este é o último administrador ativo. Promova outro usuário antes de desativá-lo.',
            ]);

            return back();
        }

        $usuario->ativo = ! $usuario->ativo;
        $usuario->save();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $usuario->ativo ? 'Usuário ativado.' : 'Usuário desativado.',
        ]);

        return back();
    }

    /**
     * Gera uma senha temporaria e a devolve uma unica vez para a secretaria
     * repassar ao usuario. Nao guardamos a senha em claro em lugar nenhum.
     */
    public function redefinirSenha(Request $request, User $usuario): RedirectResponse
    {
        abort_unless($request->user()->can('usuarios.editar'), 403);

        $senha = Str::password(12);
        $usuario->password = Hash::make($senha);
        $usuario->save();

        activity('usuario')
            ->performedOn($usuario)
            ->causedBy($request->user())
            ->log('Senha redefinida');

        Inertia::flash('senha_temporaria', [
            'usuario' => $usuario->name,
            'senha' => $senha,
        ]);

        return back();
    }

    public function destroy(Request $request, User $usuario): RedirectResponse
    {
        abort_unless($request->user()->can('usuarios.deletar'), 403);

        if ($usuario->is($request->user())) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Você não pode excluir a sua própria conta.',
            ]);

            return back();
        }

        if ($this->ehUltimoAdministrador($usuario)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Este é o último administrador do sistema e não pode ser excluído.',
            ]);

            return back();
        }

        $usuario->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Usuário removido.',
        ]);

        return back();
    }

    /** O usuario informado e o unico administrador restante? */
    private function ehUltimoAdministrador(User $usuario): bool
    {
        if (! $usuario->ehAdministrador()) {
            return false;
        }

        return User::role(Permissoes::PAPEL_ADMINISTRADOR)
            ->whereKeyNot($usuario->getKey())
            ->exists() === false;
    }

    /** @return string|null caminho no disco, ou null se o upload falhar */
    private function guardarFoto(Request $request): ?string
    {
        // Nome aleatorio: o nome original do arquivo do usuario nunca vai para o
        // disco (evita colisao e path traversal disfarcado de nome de arquivo).
        $caminho = $request->file('foto')->store(
            config('ibpaz.storage.prefixo').'/usuarios',
            config('filesystems.default'),
        );

        return $caminho === false ? null : $caminho;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function papeisParaSelect(): array
    {
        return array_map(
            fn (string $papel): array => [
                'value' => $papel,
                'label' => Permissoes::ROTULOS_PAPEIS[$papel],
            ],
            Permissoes::PAPEIS,
        );
    }
}
