<?php

namespace App\Http\Controllers;

use App\Enums\OrigemVisitante;
use App\Http\Controllers\Pg\PgController;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\PgParticipante;
use App\Models\PgRegiao;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Models\Visitante;
use App\Services\ArquivoDoSistema;
use App\Services\Pg\AcessoAoPg;
use App\Services\Pg\PequenosGrupos;
use App\Services\Pg\RelatoriosDePg;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Lider e supervisor agem pelo vinculo da ficha. PG alheio da 404, mesmo com o id certo. */
class PortalPgController extends Controller
{
    public function __construct(
        private readonly AcessoAoPg $acesso,
        private readonly PequenosGrupos $pgs,
        private readonly RelatoriosDePg $relatorios,
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    public function grupo(Request $request, PequenoGrupo $grupo): Response
    {
        $usuario = $request->user();
        abort_unless($this->acesso->lideraOuSupervisiona($usuario, $grupo), 404);

        $hoje = now('America/Cuiaba')->toDateString();
        $veOracao = $this->acesso->vePedidosDeOracao($usuario, $grupo);

        $participantes = $grupo->participantes()->whereNull('saida')
            ->with(['membro:id,nome,batismo_data,data_nascimento', 'visitante:id,nome,data_nascimento'])
            ->get()
            ->sortBy(fn (PgParticipante $p): string => (string) $p->pessoaNome());

        return Inertia::render('Portal/PgGrupo', [
            'grupo' => $grupo->only(['id', 'nome']),
            'pode_lancar' => $this->acesso->podeLancar($usuario, $grupo),
            'hoje' => $hoje,
            'sugestao_de_data' => $this->pgs->ultimaData($grupo) ?? $hoje,
            'participantes' => array_values($participantes->map(fn (PgParticipante $p): array => [
                'id' => $p->id,
                'nome' => $p->pessoaNome(),
                'batizado' => $p->batizado(),
                'menor_12' => $p->menorDe12($hoje),
            ])->all()),
            'temas' => PgTema::query()->where('congregacao_id', $grupo->congregacao_id)->latest('data')->limit(12)->get()
                ->map(fn (PgTema $t): array => [
                    'value' => (string) $t->id,
                    'label' => $t->titulo,
                    'material_url' => $this->arquivos->url($t->material_pdf),
                ])->all(),
            'reunioes' => $grupo->reunioes()->with('tema:id,titulo')->latest('data')->limit(20)->get()
                ->map(fn (PgReuniao $r): array => [
                    'id' => $r->id,
                    'data' => $r->data->toDateString(),
                    'realizada' => $r->realizada,
                    'total' => $r->total,
                    'tema' => $r->tema->titulo ?? $r->tema_livre,
                    'pedidos_oracao' => $veOracao ? $r->pedidos_oracao : null,
                ])->all(),
        ]);
    }

    public function lancar(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        abort_unless($this->acesso->podeLancar($request->user(), $grupo), 404);

        $this->pgs->lancar($grupo, PgController::validarReuniao($request), array_map('intval', (array) $request->input('presentes', [])), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Relatório enviado.']);

        return back();
    }

    public function guardarVisitante(Request $request, PequenoGrupo $grupo): RedirectResponse
    {
        abort_unless($this->acesso->podeLancar($request->user(), $grupo), 404);

        $dados = $request->validate(['nome' => ['required', 'string', 'max:255'], 'celular' => ['nullable', 'string', 'max:20']]);

        $visitante = Visitante::create([
            ...$dados,
            'congregacao_id' => $grupo->congregacao_id,
            'origem' => OrigemVisitante::Pg,
            'primeira_visita_em' => now('America/Cuiaba')->toDateString(),
        ]);

        $this->pgs->adicionarParticipante($grupo, 'visitante', $visitante->id, true);

        return back();
    }

    public function registrarSaida(Request $request, PequenoGrupo $grupo, PgParticipante $participante): RedirectResponse
    {
        abort_unless($this->acesso->podeLancar($request->user(), $grupo), 404);
        abort_if($participante->pequeno_grupo_id !== $grupo->id, 404);

        $participante->update(['saida' => now('America/Cuiaba')->toDateString()]);

        return back();
    }

    public function relatorioPdf(Request $request, PequenoGrupo $grupo, PgReuniao $reuniao): HttpResponse
    {
        abort_unless($this->acesso->lideraOuSupervisiona($request->user(), $grupo), 404);
        abort_if($reuniao->pequeno_grupo_id !== $grupo->id, 404);

        return PgController::pdfDaReuniao($reuniao, $grupo, $this->acesso->vePedidosDeOracao($request->user(), $grupo));
    }

    /** So leitura. Supervisor ve as proprias regioes; coordenador, a rede. */
    public function supervisao(Request $request, PgRegiao $regiao): Response
    {
        $membroId = $this->fichaDe($request)->id;
        abort_unless($regiao->supervisor_membro_id === $membroId || $regiao->rede?->coordenador_membro_id === $membroId, 404);

        $hoje = now('America/Cuiaba');

        return Inertia::render('Portal/PgSupervisao', [
            'regiao' => $regiao->only(['id', 'nome']),
            'grupos' => array_values($regiao->grupos()->emAtividade()->with('lideres.membro:id,nome')->orderBy('nome')->get()
                ->map(fn (PequenoGrupo $g): array => ['id' => $g->id, 'nome' => $g->nome, 'lider' => $g->liderTitular()?->membro?->nome])->all()),
            'pendentes' => $this->relatorios->pendentes(null, $regiao->id),
            'consolidado' => $this->relatorios->consolidado(null, $hoje->copy()->subDays(60)->toDateString(), $hoje->toDateString(), $regiao->id),
        ]);
    }

    private function fichaDe(Request $request): Membro
    {
        /** @var Membro $membro */
        $membro = $request->user()->membro;

        return $membro;
    }
}
