<?php

namespace App\Http\Controllers;

use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Services\PortariaDoEvento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A portaria mostra só o necessário para deixar entrar: nome, membro ou
 * visitante e situação. Quem opera aqui não precisa ver ficha nem financeiro.
 */
class PortariaController extends Controller
{
    public function __construct(
        private readonly PortariaDoEvento $portaria,
    ) {}

    public function index(Request $request): Response
    {
        $eventos = Evento::query()
            ->visiveisPara($request->user())
            ->whereNotIn('status', [StatusEvento::Cancelado->value, StatusEvento::Concluido->value])
            ->whereDate('data_fim', '>=', $this->portaria->hoje())
            ->with('congregacao:id,nome')
            ->orderBy('data_inicio')
            ->get();

        $lista = [];

        foreach ($eventos as $evento) {
            $lista[] = [
                'id' => $evento->id,
                'nome' => $evento->nome,
                'local' => $evento->local,
                'congregacao_nome' => $evento->congregacao?->nome,
                'data_inicio' => $evento->data_inicio->format('Y-m-d'),
                'data_fim' => $evento->data_fim->format('Y-m-d'),
            ];
        }

        return Inertia::render('Portaria/Index', ['eventos' => $lista]);
    }

    public function show(Request $request, Evento $evento): Response
    {
        $this->garantirAcesso($request, $evento);

        $busca = trim((string) $request->query('busca', ''));

        return Inertia::render('Portaria/Show', [
            'evento' => [
                'id' => $evento->id,
                'nome' => $evento->nome,
                'local' => $evento->local,
                'data_inicio' => $evento->data_inicio->format('Y-m-d'),
                'data_fim' => $evento->data_fim->format('Y-m-d'),
            ],
            'contagem' => $this->portaria->contagem($evento),
            'ultimas' => $this->portaria->ultimasEntradas($evento),
            'achados' => mb_strlen($busca) >= 3 ? $this->buscar($evento, $busca) : [],
            'pode_registrar' => $request->user()->can('portaria.cadastrar'),
        ]);
    }

    public function validar(Request $request, Evento $evento): RedirectResponse
    {
        $this->garantirAcesso($request, $evento);

        $dados = $request->validate(['codigo' => ['required', 'string', 'max:200']]);

        Inertia::flash('portaria', $this->portaria->lerCodigo($evento, $dados['codigo'], $request->user()));

        return back();
    }

    public function registrar(Request $request, Evento $evento, EventoInscricao $inscricao): RedirectResponse
    {
        $this->garantirAcesso($request, $evento);
        abort_if($inscricao->evento_id !== $evento->id, 404);

        Inertia::flash('portaria', $this->portaria->registrarEntrada($evento, $inscricao, $request->user(), 'busca'));

        return back();
    }

    /**
     * @return list<array{id: int, nome: string, tipo: string, status_rotulo: string, status_tom: string, confirmada: bool}>
     */
    private function buscar(Evento $evento, string $busca): array
    {
        $termo = '%'.addcslashes($busca, '%_\\').'%';

        $inscricoes = $evento->inscricoes()
            ->with('membro:id,nome')
            ->where(function (Builder $consulta) use ($termo): void {
                $consulta->where('nome_visitante', 'like', $termo)
                    ->orWhereHas('membro', fn (Builder $membro) => $membro->where('nome', 'like', $termo));
            })
            ->limit(10)
            ->get();

        $lista = [];

        foreach ($inscricoes as $inscricao) {
            $lista[] = [
                'id' => $inscricao->id,
                'nome' => $inscricao->nome(),
                'tipo' => $inscricao->membro_id === null ? 'Visitante' : 'Membro',
                'status_rotulo' => $inscricao->status->rotulo(),
                'status_tom' => $inscricao->status->tom(),
                'confirmada' => $inscricao->status === StatusInscricao::Confirmada,
            ];
        }

        return $lista;
    }

    private function garantirAcesso(Request $request, Evento $evento): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $evento->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }
}
