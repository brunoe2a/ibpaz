<?php

namespace App\Http\Controllers;

use App\Enums\CargoEclesiastico;
use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\OrigemPreCadastro;
use App\Enums\Sexo;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Exceptions\FalhaAoAprovarProposta;
use App\Http\Requests\AprovarEmLoteRequest;
use App\Http\Requests\AprovarPreCadastroRequest;
use App\Http\Requests\RecusarPreCadastroRequest;
use App\Models\Congregacao;
use App\Models\PreCadastro;
use App\Services\AprovarPreCadastro;
use App\Services\FotoDePreCadastro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PreCadastroController extends Controller
{
    public function __construct(private readonly AprovarPreCadastro $aprovacao) {}

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'origem' => (string) $request->query('origem', ''),
            'status' => (string) $request->query('status', StatusPreCadastro::Pendente->value),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
        ];

        $propostas = $this->consulta($request, $filtros)
            ->with(['congregacao:id,nome', 'membro:id,nome'])
            ->latest('created_at')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (PreCadastro $proposta): array => [
                'id' => $proposta->id,
                'nome' => $proposta->nome,
                // Ao contrario de `MembroController::index()` (que omite o
                // CPF da listagem por padrao de exposicao de dado), aqui o
                // CPF completo e o motivo da tela existir: e o que a
                // secretaria compara pra achar duplicata antes de aprovar.
                // A rota ja e permission-gated (`pre-cadastros.visualizar`)
                // e recortada por congregacao, como o resto do modulo.
                'cpf' => $proposta->cpf,
                'celular' => $proposta->celular,
                'email' => $proposta->email,
                'idade' => $proposta->data_nascimento?->age,
                'congregacao_nome' => $proposta->congregacao?->nome,
                'origem_rotulo' => $proposta->origem->rotulo(),
                'origem_tom' => $proposta->origem->tom(),
                'status' => $proposta->status->value,
                'status_rotulo' => $proposta->status->rotulo(),
                'status_tom' => $proposta->status->tom(),
                'eh_atualizacao' => $proposta->ehAtualizacao(),
                'membro_nome' => $proposta->membro?->nome,
                'criado_em' => $proposta->created_at?->format('d/m/Y'),
            ]);

        return inertia('PreCadastros/Index', [
            'propostas' => $propostas,
            'filtros' => $filtros,
            'congregacoes' => $this->congregacoesParaSelect($request),
            'opcoes' => [
                'status' => StatusPreCadastro::paraSelect(),
                'origens' => OrigemPreCadastro::paraSelect(),
            ],
            'estatisticas' => [
                'pendentes' => $this->consultaBase($request)->pendentes()->count(),
                // Sem esta contagem, uma proposta em quarentena (colisao de
                // CPF nao confirmada no link publico — ver
                // `PreCadastroPublicoController::enviar()`) fica invisivel
                // por padrao: o filtro de status abre em "Pendente" (:37) e
                // a fila nunca avisa que ela existe. A opcao de filtro ja
                // vem de graca via `StatusPreCadastro::paraSelect()` —
                // isto e so o que falta pra secretaria saber que precisa
                // procurar.
                'em_quarentena' => $this->consultaBase($request)->where('status', StatusPreCadastro::Quarentena)->count(),
                'aprovados' => $this->consultaBase($request)->where('status', StatusPreCadastro::Aprovado)->count(),
                'recusados' => $this->consultaBase($request)->where('status', StatusPreCadastro::Recusado)->count(),
            ],
        ]);
    }

    public function show(Request $request, PreCadastro $preCadastro): Response
    {
        $this->garantirAcesso($request, $preCadastro);

        $preCadastro->load(['congregacao:id,nome', 'membro', 'filhos', 'revisadoPor:id,name']);

        // `pre_cadastros` guarda CPF, endereco e foto capturados por um
        // formulario publico sem autenticacao — abrir a ficha completa fica
        // registrado, no mesmo padrao de MembroController::show(). O log
        // automatico do model (Task 4) foi propositalmente restrito aos
        // campos de controle para nao duplicar o payload pessoal dentro do
        // activity_log; este log manual fecha a outra metade da decisao —
        // saber quem acessou.
        activity('pre-cadastro')
            ->performedOn($preCadastro)
            ->causedBy($request->user())
            ->log('Ficha completa visualizada');

        return inertia('PreCadastros/Show', [
            'proposta' => $this->paraTela($preCadastro),
            'comparativo' => $this->comparativo($preCadastro),
            'opcoes' => [
                'sexos' => Sexo::paraSelect(),
                // Os quatro campos que a tela precisa traduzir de valor
                // salvo para rótulo: `estado_civil`, `escolaridade` e
                // `conjuge_escolaridade` (mesma lista de `escolaridades`) e
                // `cargo`. É exatamente aqui que o revisor decide — mostrar
                // o backing value (`diacono`, `1grau`) em vez do rótulo
                // (`Diácono`, `1º Grau`) atrapalha a decisão, não só o
                // visual.
                'estados_civis' => EstadoCivil::paraSelect(),
                'escolaridades' => Escolaridade::paraSelect(),
                'cargos' => CargoEclesiastico::paraSelect(),
            ],
        ]);
    }

    /**
     * A foto do pre-cadastro, so para quem pode ver a fila.
     *
     * O arquivo mora no disco privado, fora de `public/` e sem link simbolico
     * — nao existe URL que o alcance sem passar por aqui. Vai como **anexo**,
     * nao inline: mesmo re-encodificado, arquivo vindo de fora nao e
     * interpretado pelo navegador dentro da origem do sistema.
     */
    public function foto(Request $request, PreCadastro $preCadastro): StreamedResponse
    {
        $this->garantirAcesso($request, $preCadastro);

        $disco = Storage::disk(AprovarPreCadastro::DISCO_PRIVADO);

        // `foto` e mass-assignable e nao ha nada hoje que force o valor a
        // vir de `FotoDePreCadastro::guardar()` — a coluna guarda so um
        // caminho de texto. O adapter local do Flysystem ja bloqueia `..`,
        // entao nao ha travessia de diretorio possivel agora, mas se algum
        // escritor futuro deixar o cliente influenciar essa coluna, esta
        // rota nao pode virar uma leitura livre do disco privado inteiro
        // (inclusive `membros/*.jpg`, promovido na aprovacao). Confinar ao
        // prefixo que este servico realmente usa fecha essa porta de
        // antemao, mesmo sem um caminho de exploracao hoje.
        $dentroDaPasta = $preCadastro->foto !== null
            && str_starts_with($preCadastro->foto, FotoDePreCadastro::PASTA.'/');

        if (! $dentroDaPasta || ! $disco->exists($preCadastro->foto)) {
            throw new NotFoundHttpException;
        }

        return $disco->download($preCadastro->foto, 'foto.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function aprovar(AprovarPreCadastroRequest $request, PreCadastro $preCadastro): RedirectResponse
    {
        $this->garantirAcesso($request, $preCadastro);
        $this->garantirPodeAprovar($preCadastro);

        try {
            $membro = $this->aprovacao->aprovar($preCadastro, $request->user(), $request->ajustes());
        } catch (FalhaAoAprovarProposta $falha) {
            // Uma unica captura da base `FalhaAoAprovarProposta`, nunca um
            // catch por subtipo: foi exatamente uma enumeracao assim que
            // deixou uma quarta excecao escapar durante a Task 8. So o
            // conflito de CPF aponta para um campo do formulario (o revisor
            // sabe o que corrigir); ficha-alvo indisponivel e falha ao mover
            // a foto viram aviso geral — nao existe campo para apontar.
            $campo = $falha instanceof ConflitoDeCpf ? 'cpf' : 'aprovacao';

            if ($falha instanceof ConflitoDeCpf) {
                // A promessa da spec (linhas 150 e 362-364) e "vincular em vez
                // de duplicar" — `PreCadastros/Show.vue` usa isto pra
                // renderizar um link pra ficha existente ao lado do erro, em
                // vez de so nomear o conflito e deixar a secretaria caçar o
                // `#id` na listagem de membros.
                Inertia::flash('conflitoCpf', [
                    'membro_id' => $falha->membroExistenteId,
                    'membro_nome' => $falha->membroExistenteNome,
                ]);
            }

            return back()->withErrors([$campo => $falha->getMessage()]);
        }

        // `Inertia::flash()`, nao `->with()`: o `RedirectResponse::with()` do
        // Laravel flasha pra sessao sob a chave literal, mas o Inertia so
        // publica em `page.flash` (o que `router.on('flash', ...)` escuta no
        // cliente) o que passou por `Inertia::flash()`/`SessionKey::FLASH_DATA`
        // — as duas coisas nunca se misturam. Achado da revisao final: os
        // `->with('toast', ...)` deste controller (e o `->with('conflitos', ...)`
        // do `lote()`, achado do Finding 2) nunca chegavam no navegador — a
        // prova e um teste que aprova uma proposta e confere `flash.toast` na
        // resposta seguinte, nao so a sessao.
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha aprovada e membro cadastrado.']);

        return redirect()->route('membros.show', $membro);
    }

    public function recusar(RecusarPreCadastroRequest $request, PreCadastro $preCadastro): RedirectResponse
    {
        $this->garantirAcesso($request, $preCadastro);
        $this->garantirPodeRecusar($preCadastro);

        $this->aprovacao->recusar(
            $preCadastro,
            $request->user(),
            (string) $request->validated('motivo_recusa'),
        );

        // Ver o comentario em `aprovar()`: `Inertia::flash()`, nao `->with()`.
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha recusada.']);

        return redirect()->route('pre-cadastros.index');
    }

    public function lote(AprovarEmLoteRequest $request): RedirectResponse
    {
        /** @var list<int> $ids */
        $ids = $request->validated('ids');

        $propostas = $this->consultaBase($request)
            ->pendentes()
            ->whereKey($ids)
            ->with('filhos')
            ->get();

        // `AprovarEmLoteRequest` so garante que os ids existem em
        // `pre_cadastros` (validacao global) — nao que estejam na
        // congregacao do usuario nem que ainda estejam pendentes. Quem cai
        // fora aqui nunca chega ao service, entao nunca vira "conflito": sem
        // contar a diferenca, "48 de 50" soa como se so 48 tivessem sido
        // selecionados, escondendo os dois que o recorte barrou.
        $foraDoRecorte = count($ids) - $propostas->count();

        $resultado = $this->aprovacao->aprovarEmLote($propostas, $request->user());

        // Nada some em silencio: aprovar 48 de 50 e dizer "50 aprovados" e
        // perder fichas sem avisar ninguem. O motivo por tras de cada
        // conflito (CPF colidido, ficha-alvo indisponivel, foto que nao
        // copiou — as tres causas que `FalhaAoAprovarProposta` cobre) vai em
        // `conflitos`; ids fora do recorte nao tem uma proposta pra apontar,
        // entao só entram na contagem do aviso.
        $avisos = array_filter([
            $resultado->conflitos !== [] ? count($resultado->conflitos).' ficaram na fila sem aprovar.' : null,
            $foraDoRecorte > 0 ? "{$foraDoRecorte} ficha(s) fora do alcance (outra congregação ou já resolvida)." : null,
        ]);

        if ($avisos !== []) {
            // `Inertia::flash()`, nao `->with()` — ver o comentario em
            // `aprovar()`. Era exatamente por isto que a tela so mostrava a
            // contagem no toast (achado Important da revisao final,
            // "conflitos nunca renderizados"): o array inteiro de conflitos
            // chegava a flashar pra sessao, mas nunca saia de la rumo ao
            // `page.flash` que `PreCadastros/Index.vue` passou a ler.
            Inertia::flash([
                'toast' => [
                    'type' => 'warning',
                    'message' => "{$resultado->aprovados} ficha(s) aprovada(s). ".implode(' ', $avisos),
                ],
                'conflitos' => $resultado->conflitos,
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$resultado->aprovados} ficha(s) aprovada(s).",
        ]);

        return back();
    }

    /**
     * Recorte por congregacao, igual ao do modulo de Membros.
     *
     * @return Builder<PreCadastro>
     */
    private function consultaBase(Request $request): Builder
    {
        $usuario = $request->user();
        $consulta = PreCadastro::query();

        if ($usuario !== null && ! $usuario->veTodasCongregacoes()) {
            $consulta->where('congregacao_id', $usuario->congregacao_id);
        }

        return $consulta;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<PreCadastro>
     */
    private function consulta(Request $request, array $filtros): Builder
    {
        return $this->consultaBase($request)
            ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when($filtros['origem'] !== '', fn (Builder $q) => $q->where('origem', $filtros['origem']))
            ->when(
                $filtros['congregacao_id'] !== '' && $request->user()?->veTodasCongregacoes(),
                fn (Builder $q) => $q->where('congregacao_id', (int) $filtros['congregacao_id']),
            )
            ->when($filtros['busca'] !== '', function (Builder $consulta) use ($filtros): void {
                // Escapa `%`/`_` digitados na busca antes de virarem curinga
                // de LIKE — sem isto um `_` bate com qualquer caractere numa
                // posicao, e "Ana_Paula" tambem acharia "AnaXPaula". O
                // caractere de escape e `!`, nao `\`: MySQL assume `\` como
                // escape padrao do LIKE, mas o SQLite (usado nos testes) nao
                // — sem uma clausula `ESCAPE` explicita e igual nos dois
                // bancos, a busca fica quebrada num deles.
                $termo = '%'.$this->escaparCuringasLike($filtros['busca']).'%';
                // O CPF e guardado so com digitos; buscar por "004.743.301-92"
                // sem limpar a mascara nunca acharia nada.
                $digitos = preg_replace('/\D/', '', $filtros['busca']) ?? '';

                $consulta->where(function (Builder $q) use ($termo, $digitos): void {
                    $q->whereRaw('nome LIKE ? ESCAPE \'!\'', [$termo])
                        ->orWhereRaw('email LIKE ? ESCAPE \'!\'', [$termo]);

                    if ($digitos !== '') {
                        $q->orWhere('cpf', 'like', "%{$digitos}%")
                            ->orWhere('celular', 'like', "%{$digitos}%");
                    }
                });
            });
    }

    /**
     * Escapa `%`, `_` e o proprio `!` com `!` — o caractere de escape que a
     * clausula `LIKE ... ESCAPE '!'` em `consulta()` declara.
     *
     * A ordem importa: escapar o `!` primeiro evita que um `!` literal na
     * busca, seguido por um `%`/`_` que acabou de ser escapado, seja lido
     * como uma sequencia de escape por acidente (`!!%` tem que ler "! literal"
     * + "% literal", nunca "escape do escape").
     */
    private function escaparCuringasLike(string $valor): string
    {
        $valor = str_replace('!', '!!', $valor);
        $valor = str_replace('%', '!%', $valor);

        return str_replace('_', '!_', $valor);
    }

    /**
     * Só o que mudou.
     *
     * Mostrar os 40 campos lado a lado obrigaria o revisor a caçar a diferenca
     * com o olho — que e exatamente o trabalho que a tela deveria poupar.
     *
     * @return list<array{campo: string, rotulo: string, atual: string|null, proposto: string|null}>
     */
    private function comparativo(PreCadastro $proposta): array
    {
        $membro = $proposta->membro;

        if ($membro === null) {
            return [];
        }

        $linhas = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $proposto = $proposta->{$campo};

            if ($proposto === null) {
                continue;
            }

            $atual = $membro->{$campo};

            if ($this->comoTexto($atual) === $this->comoTexto($proposto)) {
                continue;
            }

            $linhas[] = [
                'campo' => $campo,
                'rotulo' => str_replace('_', ' ', $campo),
                'atual' => $this->comoTexto($atual),
                'proposto' => $this->comoTexto($proposto),
            ];
        }

        return $linhas;
    }

    private function comoTexto(mixed $valor): ?string
    {
        return match (true) {
            $valor === null => null,
            $valor instanceof \BackedEnum => (string) $valor->value,
            $valor instanceof \DateTimeInterface => $valor->format('Y-m-d'),
            is_bool($valor) => $valor ? '1' : '0',
            default => (string) $valor,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function paraTela(PreCadastro $proposta): array
    {
        $ficha = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $ficha[$campo] = $this->comoTexto($proposta->{$campo});
        }

        return [
            ...$ficha,
            'id' => $proposta->id,
            'status' => $proposta->status->value,
            'status_rotulo' => $proposta->status->rotulo(),
            'status_tom' => $proposta->status->tom(),
            'origem_rotulo' => $proposta->origem->rotulo(),
            'origem_referencia' => $proposta->origem_referencia,
            'congregacao_nome' => $proposta->congregacao?->nome,
            'eh_atualizacao' => $proposta->ehAtualizacao(),
            'membro_id' => $proposta->membro_id,
            'membro_nome' => $proposta->membro?->nome,
            'tem_foto' => $proposta->foto !== null,
            'motivo_recusa' => $proposta->motivo_recusa,
            'revisado_por' => $proposta->revisadoPor?->name,
            'revisado_em' => $proposta->revisado_em?->setTimezone('America/Cuiaba')->format('d/m/Y H:i'),
            'criado_em' => $proposta->created_at?->setTimezone('America/Cuiaba')->format('d/m/Y H:i'),
            'filhos' => $proposta->filhos->map(fn ($filho): array => [
                'nome' => $filho->nome,
                'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
            ])->all(),
        ];
    }

    /**
     * Mesmo motivo do `array<int, ...>` em `Membro::opcoesDeSelect()`: o
     * PHPStan nao consegue garantir que `Collection::map()->all()` devolve
     * chaves sequenciais a partir de zero, entao `list<...>` nao fecha aqui.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function congregacoesParaSelect(Request $request): array
    {
        return Congregacao::query()
            ->when(
                ! ($request->user()?->veTodasCongregacoes() ?? false),
                fn (Builder $q) => $q->whereKey($request->user()?->congregacao_id),
            )
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(fn (Congregacao $c): array => ['value' => (string) $c->id, 'label' => $c->nome])
            ->all();
    }

    /**
     * Anti-IDOR: id na URL nao autoriza nada por si.
     *
     * 403, nao 404 — mesma resposta de `MembroController::garantirAcesso()`
     * (`:449-452`) para a checagem identica numa ficha mais sensivel. Duas
     * respostas diferentes pra a mesma pergunta, entre dois modulos, e ilegivel
     * pra quem vier depois. `$request->user()` nunca e null aqui: a rota fica
     * atras do middleware `auth`, o mesmo motivo de `MembroController` nao
     * checar.
     */
    private function garantirAcesso(Request $request, PreCadastro $proposta): void
    {
        $usuario = $request->user();

        abort_if(
            ! $usuario->veTodasCongregacoes() && $proposta->congregacao_id !== $usuario->congregacao_id,
            403,
        );
    }

    /**
     * So proposta pendente vira membro.
     *
     * Proposta ja resolvida nao volta a ser decidida — acontece de verdade:
     * duas pessoas com a fila aberta, uma aprova, a outra clica em seguida na
     * tela desatualizada. `Quarentena` fica de fora de proposito: aprovar
     * uma colisao de CPF nao confirmada promoveria uma segunda ficha (ou
     * um segundo `Membro`) para o mesmo CPF da proposta pendente que causou
     * a quarentena — `AprovarPreCadastro::garantirCpfLivre()` so confere
     * unicidade contra `membros`, nunca contra outra linha de
     * `pre_cadastros`, entao esse conflito passaria batido pelo service. O
     * fluxo certo e a secretaria comparar as duas e recusar uma.
     */
    private function garantirPodeAprovar(PreCadastro $proposta): void
    {
        if ($proposta->status !== StatusPreCadastro::Pendente) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Pendente ou em quarentena pode ser recusada.
     *
     * Diferente de `garantirPodeAprovar()`: recusar so marca a proposta como
     * resolvida (`status`, `motivo_recusa`, `revisado_por`/`revisado_em`) —
     * nao promove nada a `Membro`, entao o conflito de CPF entre uma
     * quarentena e a pendente que a causou nunca chega a existir. E assim
     * que uma proposta em quarentena sai de limbo: a secretaria abre as duas,
     * decide qual e a de verdade, e recusa a outra com o motivo.
     */
    private function garantirPodeRecusar(PreCadastro $proposta): void
    {
        if (! in_array($proposta->status, [StatusPreCadastro::Pendente, StatusPreCadastro::Quarentena], true)) {
            throw new NotFoundHttpException;
        }
    }
}
