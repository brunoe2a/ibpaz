<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Ebd\EbdController;
use App\Models\Crianca;
use App\Models\EbdAula;
use App\Models\EbdClasse;
use App\Models\EbdClasseProfessor;
use App\Models\EbdMatricula;
use App\Models\EbdPeriodo;
use App\Models\EbdPresenca;
use App\Models\Membro;
use App\Services\ArquivoDoSistema;
use App\Services\Ebd\EscolaDominical;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Professor age pelo vinculo da ficha, sem papel novo. Classe alheia da 404, mesmo com o
 * id certo. Nome, foto e frequencia bastam: a ficha do aluno nao passa por aqui.
 */
class PortalEbdController extends Controller
{
    public function __construct(
        private readonly EscolaDominical $ebd,
        private readonly ArquivoDoSistema $arquivos,
    ) {}

    public function classe(Request $request, EbdClasse $classe): Response
    {
        $periodo = $this->periodoDoProfessor($request, $classe);
        $hoje = now('America/Cuiaba');

        $matriculas = EbdMatricula::query()
            ->where('classe_id', $classe->id)->where('periodo_id', $periodo->id)->where('status', 'ativa')
            ->with(['membro:id,nome,foto,data_nascimento', 'visitante:id,nome', 'crianca:id,nome,alergias,medicamentos,necessidades_especiais,data_nascimento', 'presencas:id,matricula_id,status'])
            ->get()
            ->sortBy(fn (EbdMatricula $m): string => (string) $m->pessoaNome());

        $aula = EbdAula::query()->where('classe_id', $classe->id)->whereDate('data', $hoje->toDateString())->with('presencas')->first();

        return Inertia::render('Portal/EbdClasse', [
            'classe' => $classe->only(['id', 'nome']),
            'hoje' => $hoje->toDateString(),
            'aula' => $aula === null ? null : [
                ...$aula->only(['id', 'licao_numero', 'tema', 'visitantes_qtd', 'biblias_qtd', 'revistas_qtd', 'oferta']),
                'presencas' => $aula->presencas->mapWithKeys(fn (EbdPresenca $p): array => [$p->matricula_id => $p->status])->all(),
            ],
            'alunos' => array_values($matriculas->map(fn (EbdMatricula $m): array => [
                'id' => $m->id,
                'nome' => $m->pessoaNome(),
                'foto_url' => $this->arquivos->url($m->membro?->foto),
                'percentual' => $m->percentual(),
                'orientacao_infantil' => $m->crianca?->alertaDeSaude() !== null,
            ])->all()),
            'aniversariantes' => array_values($matriculas
                ->filter(fn (EbdMatricula $m): bool => $m->pessoa()?->data_nascimento?->month === (int) $hoje->format('n'))
                ->map(fn (EbdMatricula $m): array => ['nome' => $m->pessoaNome(), 'dia' => $m->pessoa()?->data_nascimento?->format('d/m')])
                ->all()),
            'precisam_de_contato' => array_values($this->ebd->precisamDeContato($classe->id, $periodo->id)
                ->map(fn (EbdMatricula $m): ?string => $m->pessoaNome())->all()),
        ]);
    }

    public function chamada(Request $request, EbdClasse $classe): RedirectResponse
    {
        $periodo = $this->periodoDoProfessor($request, $classe);

        $dados = EbdController::validarAula($request);
        $presencas = $request->validate(['presencas' => ['present', 'array'], 'presencas.*' => [Rule::in(EbdPresenca::STATUS)]])['presencas'];

        $aula = EbdController::gravarAula($classe, $periodo, [...$dados, 'professor_id' => $this->fichaDe($request)->id], $request->user());
        $this->ebd->registrarChamada($aula, $presencas);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Chamada enviada.']);

        return back();
    }

    public function matricular(Request $request, EbdClasse $classe): RedirectResponse
    {
        $periodo = $this->periodoDoProfessor($request, $classe);

        $dados = $request->validate(['nome' => ['required', 'string', 'min:3', 'max:255']]);
        $membro = Membro::query()->presentes()->where('congregacao_id', $classe->congregacao_id)->where('nome', $dados['nome'])->first();
        $crianca = $membro === null ? Crianca::query()->where('congregacao_id', $classe->congregacao_id)->where('nome', $dados['nome'])->first() : null;

        if ($membro === null && $crianca === null) {
            return back()->withErrors(['nome' => 'Não encontramos esta pessoa. Peça o cadastro à secretaria.']);
        }

        $this->ebd->matricular($classe, $periodo, $membro !== null ? 'membro' : 'crianca', (int) ($membro->id ?? $crianca?->id), now('America/Cuiaba')->toDateString());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aluno matriculado.']);

        return back();
    }

    /** O periodo ativo em que esta ficha ensina nesta classe. */
    private function periodoDoProfessor(Request $request, EbdClasse $classe): EbdPeriodo
    {
        $vinculo = EbdClasseProfessor::query()
            ->where('classe_id', $classe->id)
            ->where('membro_id', $this->fichaDe($request)->id)
            ->whereHas('periodo', fn ($q) => $q->where('status', 'ativo'))
            ->with('periodo')
            ->first();

        abort_if($vinculo?->periodo === null, 404);

        return $vinculo->periodo;
    }

    private function fichaDe(Request $request): Membro
    {
        /** @var Membro $membro */
        $membro = $request->user()->membro;

        return $membro;
    }
}
