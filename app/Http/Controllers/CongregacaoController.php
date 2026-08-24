<?php

namespace App\Http\Controllers;

use App\Enums\TipoCongregacao;
use App\Http\Requests\CongregacaoRequest;
use App\Models\Congregacao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CongregacaoController extends Controller
{
    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'tipo' => (string) $request->query('tipo', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $congregacoes = Congregacao::query()
            ->withCount(['usuarios', 'membros'])
            ->when($filtros['busca'] !== '', function ($query) use ($filtros): void {
                $termo = '%'.$filtros['busca'].'%';
                $query->where(function ($q) use ($termo): void {
                    $q->where('nome', 'like', $termo)
                        ->orWhere('cidade', 'like', $termo)
                        ->orWhere('pastor_responsavel', 'like', $termo);
                });
            })
            ->when($filtros['tipo'] !== '', fn ($query) => $query->where('tipo', $filtros['tipo']))
            ->when($filtros['status'] !== '', fn ($query) => $query->where('ativa', $filtros['status'] === 'ativa'))
            // Sede primeiro: e a congregacao com que a secretaria trabalha todo dia.
            // `CASE WHEN` e não `FIELD()`: o `FIELD` só existe no MySQL.
            ->orderByRaw("CASE tipo WHEN 'sede' THEN 1 ELSE 2 END")
            ->orderBy('nome')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Congregacao $congregacao): array => $this->paraTabela($congregacao));

        return inertia('Congregacoes/Index', [
            'congregacoes' => $congregacoes,
            'filtros' => $filtros,
            'tipos' => TipoCongregacao::paraSelect(),
            'estatisticas' => [
                'total' => Congregacao::count(),
                'filiais' => Congregacao::where('tipo', TipoCongregacao::Filial)->count(),
                'ativas' => Congregacao::where('ativa', true)->count(),
                'tem_sede' => Congregacao::sede() !== null,
            ],
        ]);
    }

    public function store(CongregacaoRequest $request): RedirectResponse
    {
        Congregacao::create($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Congregação cadastrada com sucesso.',
        ]);

        return back();
    }

    public function update(CongregacaoRequest $request, Congregacao $congregacao): RedirectResponse
    {
        $congregacao->update($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Congregação atualizada com sucesso.',
        ]);

        return back();
    }

    /**
     * "Excluir" uma congregacao com vinculos e, na verdade, inativar.
     *
     * Apagar levaria junto o historico de quem passou por ali — membros,
     * escalas, chamados. Congregacao sem nenhum vinculo pode sair de vez.
     */
    public function destroy(Request $request, Congregacao $congregacao): RedirectResponse
    {
        abort_unless($request->user()->can('congregacoes.deletar'), 403);

        if ($congregacao->ehSede()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'A sede não pode ser excluída — ela é a congregação padrão do sistema.',
            ]);

            return back();
        }

        if ($congregacao->temVinculos()) {
            $congregacao->update(['ativa' => false]);

            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'A congregação tem registros vinculados e foi inativada em vez de excluída.',
            ]);

            return back();
        }

        $congregacao->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Congregação removida.',
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function paraTabela(Congregacao $congregacao): array
    {
        return [
            'id' => $congregacao->id,
            'nome' => $congregacao->nome,
            'tipo' => $congregacao->tipo->value,
            'tipo_rotulo' => $congregacao->tipo->rotulo(),
            'tipo_tom' => $congregacao->tipo->tom(),
            'endereco' => $congregacao->endereco,
            'bairro' => $congregacao->bairro,
            'cidade' => $congregacao->cidade,
            'estado' => $congregacao->estado,
            'cep' => $congregacao->cep,
            'telefone' => $congregacao->telefone,
            'email' => $congregacao->email,
            'pastor_responsavel' => $congregacao->pastor_responsavel,
            'data_fundacao' => $congregacao->data_fundacao?->format('Y-m-d'),
            'ativa' => $congregacao->ativa,
            'usuarios_count' => $congregacao->usuarios_count ?? 0,
            'membros_count' => $congregacao->membros_count ?? 0,
        ];
    }
}
