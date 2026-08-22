<?php

namespace App\Http\Controllers;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\OrigemPreCadastro;
use App\Enums\Sexo;
use App\Enums\StatusPreCadastro;
use App\Http\Requests\IdentificacaoPublicaRequest;
use App\Http\Requests\PreCadastroPublicoRequest;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Services\FotoDePreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * O link publico de pre-cadastro.
 *
 * E o **primeiro endpoint publico** de um sistema construido para ser fechado
 * — a rota `/` sempre redireciona e o autocadastro do Fortify foi desligado de
 * proposito em 2026-08-18. Nada aqui cria usuario com login: cria ficha de
 * membro, que vai para aprovacao humana.
 *
 * A regra que atravessa a classe inteira: **CPF que nao confere e CPF que nao
 * existe produzem exatamente a mesma resposta.** Ver `identificar()`.
 */
class PreCadastroPublicoController extends Controller
{
    public function inicio(): Response
    {
        return inertia('Publico/PreCadastro/Identificacao');
    }

    public function identificar(IdentificacaoPublicaRequest $request): RedirectResponse
    {
        /** @var string $cpf */
        $cpf = $request->validated('cpf');
        /** @var string $nascimento */
        $nascimento = $request->validated('data_nascimento');

        // As duas consultas rodam **sempre**, incondicionalmente, para os tres
        // desfechos possiveis — nunca so quando o CPF "parece" existir. E a
        // defesa contra timing: se o caminho "CPF inexistente" pulasse a busca
        // em `Membro`, uma medicao de latencia distinguiria os dois casos mesmo
        // com o mesmo status e o mesmo redirect.
        //
        // `withTrashed()` inclui membro com soft delete (ex.: saida por
        // transferencia) porque a pessoa continua sabendo o proprio CPF e data
        // de nascimento independente do status atual — recusar a identificacao
        // so por causa do soft delete seria uma segunda forma de vazar "voce
        // nao e (mais) membro" para quem so queria reenviar a ficha.
        $membro = Membro::withTrashed()->firstWhere('cpf', $cpf);
        $proposta = PreCadastro::query()->pendentes()->firstWhere('cpf', $cpf);

        // A conferencia. Os tres desfechos convergem para o mesmo `redirect` —
        // o que muda e so o que fica na sessao, e a sessao e do proprio
        // visitante.
        $identidade = match (true) {
            $membro !== null && $membro->data_nascimento?->toDateString() === $nascimento => IdentidadePublica::nova($cpf, $nascimento, $membro->getKey(), null),

            $proposta !== null && $proposta->data_nascimento?->toDateString() === $nascimento => IdentidadePublica::nova($cpf, $nascimento, null, $proposta->getKey()),

            // CPF inexistente **ou** data que nao bate: identidade sem vinculo.
            // A pessoa segue para a ficha em branco, e quem estiver testando
            // CPFs alheios nao aprende nada com a resposta.
            default => IdentidadePublica::nova($cpf, $nascimento, null, null),
        };

        $identidade->guardar($request);

        return redirect()->route('pre-cadastro.ficha');
    }

    public function ficha(Request $request): Response|RedirectResponse
    {
        $identidade = IdentidadePublica::daSessao($request);

        if ($identidade === null) {
            return redirect()->route('pre-cadastro.inicio');
        }

        // A identificação expira em 30 minutos de propósito, por causa de
        // computador compartilhado (recepção, secretaria) — sem isto, a
        // ficha preenchida (CPF, endereço, família) continuaria acessível no
        // histórico do navegador para quem apertasse "Voltar" na mesma
        // máquina depois. Só esta tela: é a única com dado sensível.
        Inertia::encryptHistory();

        return inertia('Publico/PreCadastro/Ficha', [
            'identificado' => $identidade->conferida(),
            'ficha' => $this->fichaInicial($identidade),
            'congregacoes' => Congregacao::query()
                ->where('ativa', true)
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn (Congregacao $c): array => ['value' => (string) $c->id, 'label' => $c->nome])
                ->all(),
            'congregacao_padrao' => (string) (Congregacao::sede()->id ?? ''),
            'opcoes' => [
                'sexos' => Sexo::paraSelect(),
                'estados_civis' => EstadoCivil::paraSelect(),
                'escolaridades' => Escolaridade::paraSelect(),
            ],
        ]);
    }

    /** Chave de sessao do protocolo, lida uma vez pela tela de recibo. */
    private const PROTOCOLO = 'pre_cadastro.protocolo';

    public function enviar(PreCadastroPublicoRequest $request, FotoDePreCadastro $fotos): RedirectResponse
    {
        $identidade = IdentidadePublica::daSessao($request);

        if ($identidade === null) {
            return redirect()->route('pre-cadastro.inicio');
        }

        $dados = $request->validated();
        /** @var list<array{nome: string, data_nascimento: string|null}> $filhos */
        $filhos = $dados['filhos'] ?? [];
        unset($dados['filhos'], $dados['foto'], $dados['consentimento']);

        // Processada uma unica vez, fora de qualquer transacao: decodificar e
        // reencodificar (Task 13) e caro, e o custo precisa ser o mesmo em
        // toda submissao com foto — inclusive a que cai em quarentena
        // abaixo. Repetir isso por tentativa, ou so em alguns ramos,
        // reabriria exatamente o canal de tempo que este metodo existe para
        // fechar. `null` quando nao ha foto nova ou o upload falhou.
        $novaFoto = $request->hasFile('foto') ? $fotos->guardar($request->file('foto')) : null;

        // Fora de qualquer transacao de proposito: e o que deixa o `catch`
        // mais abaixo diferenciar "ninguem tinha proposta pendente quando eu
        // olhei" (a corrida genuina de duas abas) do resto — ver o comentario
        // la.
        $existente = PreCadastro::query()->pendentes()->firstWhere('cpf', $identidade->cpf);

        // Identidade **nao confirmada** colidindo com proposta pendente de
        // outra pessoa: quem so digitou um CPF (sem acertar a data de
        // nascimento) nunca pode assumir a ficha de quem esse CPF pertence
        // de verdade. Isto NAO significa descartar a ficha em silencio (isso
        // apagaria para sempre o envio de um visitante honesto que so errou
        // a propria data, e da a quem esta testando CPFs um oraculo de
        // tempo E de sequencia de protocolo) — grava numa proposta separada,
        // em quarentena, visivel na fila para a secretaria decidir. Ver o
        // enum `StatusPreCadastro::Quarentena`.
        $colisaoNaoConfirmada = $existente !== null && ! $identidade->conferida();

        try {
            $proposta = DB::transaction(function () use ($request, $dados, $filhos, $identidade, $fotos, $existente, $novaFoto, $colisaoNaoConfirmada): PreCadastro {
                // So reaproveita a proposta pendente encontrada acima quando a
                // identidade e confirmada: reenviar corrige a propria ficha em
                // vez de empilhar uma segunda na fila do mesmo CPF, sem nunca
                // sobrescrever a proposta de outra pessoa.
                $proposta = ($identidade->conferida() && $existente !== null) ? $existente : new PreCadastro;
                $status = $colisaoNaoConfirmada ? StatusPreCadastro::Quarentena : StatusPreCadastro::Pendente;

                return $this->gravarProposta($proposta, $request, $dados, $filhos, $identidade, $fotos, $novaFoto, $status);
            });
        } catch (QueryException $erro) {
            if (! $this->ehColisaoDeCpfPendente($erro)) {
                $fotos->apagar($novaFoto);

                throw $erro;
            }

            // Duas abas ou duplo clique: as duas leram "sem proposta
            // pendente" antes de qualquer uma escrever, e as duas tentaram
            // gravar. Quem perde a corrida esbarra aqui no unique de
            // `cpf_pendente`.
            $vencedora = PreCadastro::query()->pendentes()->firstWhere('cpf', $identidade->cpf);

            if ($vencedora === null) {
                $fotos->apagar($novaFoto);

                throw $erro;
            }

            if ($identidade->conferida()) {
                // O CPF e comprovadamente da mesma pessoa que esta enviando
                // — a ficha dela nao pode ser descartada so porque a outra
                // aba venceu a corrida. Reaplica os dados dela sobre a
                // proposta vencedora, numa transacao nova (a anterior ja
                // reverteu por inteiro).
                $proposta = DB::transaction(fn (): PreCadastro => $this->gravarProposta(
                    $vencedora, $request, $dados, $filhos, $identidade, $fotos, $novaFoto, StatusPreCadastro::Pendente,
                ));

                return $this->receberRecibo($request, $proposta);
            }

            // Identidade nao confirmada perdendo a corrida contra uma
            // proposta que ja existia: mesmo raciocinio da colisao
            // sequencial (ver `$colisaoNaoConfirmada` acima) — nunca
            // sobrescreve a proposta alheia, e a propria ficha nao pode ser
            // descartada so por ter chegado um instante depois da outra
            // aba. Descartar aqui reabriria os dois canais que a quarentena
            // sequencial fecha, so que pela porta da corrida: tempo (nao
            // gravar e mais barato que gravar) e sequencia do protocolo (as
            // duas abas mostrariam o MESMO protocolo quando o CPF estava
            // livre, e protocolos DIFERENTES quando ja havia pendente — a
            // propria diferenca seria o oraculo). Grava numa quarentena
            // nova, nunca em `$vencedora`, com o proprio protocolo — nunca
            // falha por aqui, porque quarentena nunca ocupa `cpf_pendente`.
            $proposta = DB::transaction(fn (): PreCadastro => $this->gravarProposta(
                new PreCadastro, $request, $dados, $filhos, $identidade, $fotos, $novaFoto, StatusPreCadastro::Quarentena,
            ));

            return $this->receberRecibo($request, $proposta);
        }

        return $this->receberRecibo($request, $proposta);
    }

    /**
     * Aplica os dados validados (mais CPF, vinculo e controle) numa proposta
     * e grava — usada tanto no caminho normal quanto no retry de M4 contra a
     * proposta vencedora, para as duas gravarem exatamente da mesma forma.
     *
     * @param  array<string, mixed>  $dados
     * @param  list<array{nome: string, data_nascimento: string|null}>  $filhos
     */
    private function gravarProposta(
        PreCadastro $proposta,
        Request $request,
        array $dados,
        array $filhos,
        IdentidadePublica $identidade,
        FotoDePreCadastro $fotos,
        ?string $novaFoto,
        StatusPreCadastro $status,
    ): PreCadastro {
        $proposta->fill($dados);

        // O CPF **sempre** vem da sessao. O campo do formulario e so
        // exibicao: aceitar o do request deixaria qualquer pessoa cadastrar
        // ficha em nome de outra.
        $proposta->cpf = $identidade->cpf;

        // `?? $proposta->membro_id` — nunca sobrescreve com null: a unica
        // forma de a identidade confirmada trazer `membroId` nulo e
        // reaproveitar uma proposta que ja nasceu sem vinculo com `Membro`,
        // nunca uma que ja apontava para um real.
        $proposta->membro_id = $identidade->membroId ?? $proposta->membro_id;
        $proposta->origem = OrigemPreCadastro::LinkPublico;
        $proposta->status = $status;
        $proposta->consentimento_em = now();
        $proposta->consentimento_ip = $request->ip();

        if ($novaFoto !== null) {
            $fotoAnterior = $proposta->foto;
            $proposta->foto = $novaFoto;

            if ($fotoAnterior !== null) {
                // So depois do commit: apagar aqui dentro deixaria um
                // ponteiro para um arquivo que sumiu se algo depois lancar e
                // a transacao reverter `foto` de volta (mesmo raciocinio de
                // `AprovarPreCadastro::aprovar()`).
                DB::afterCommit(fn () => $fotos->apagar($fotoAnterior));
            }
        }

        $proposta->save();

        // A lista de filhos e substituida, nao somada: quem tirou um filho
        // da lista esta corrigindo a ficha, nao pedindo para manter os dois.
        $proposta->filhos()->delete();

        foreach ($filhos as $filho) {
            $proposta->filhos()->create($filho);
        }

        return $proposta;
    }

    public function recibo(Request $request): Response|RedirectResponse
    {
        $protocolo = $request->session()->pull(self::PROTOCOLO);

        if (! is_string($protocolo)) {
            return redirect()->route('pre-cadastro.inicio');
        }

        return inertia('Publico/PreCadastro/Recibo', ['protocolo' => $protocolo]);
    }

    /**
     * Encerra a identidade da sessao e manda para o recibo da proposta dada.
     *
     * Chamado depois que a proposta ja foi gravada — a normal, a quarentena
     * (colisao sequencial ou colisao perdendo a corrida de envio simultaneo)
     * ou a vencedora de uma corrida com identidade confirmada. Todo caminho
     * de `enviar()` termina aqui exatamente da mesma forma, sem nenhum sinal
     * observavel de qual foi tomado — nenhum deles chega a este ponto sem
     * ter gravado algo primeiro.
     */
    private function receberRecibo(Request $request, PreCadastro $proposta): RedirectResponse
    {
        // A identificacao morre aqui: a ficha nao continua editavel num
        // computador compartilhado depois de enviada.
        $request->session()->forget(IdentidadePublica::CHAVE);
        $request->session()->put(self::PROTOCOLO, $this->protocolo($proposta));

        return redirect()->route('pre-cadastro.recibo');
    }

    /**
     * Numero para a pessoa citar ao procurar a secretaria.
     *
     * Nao e segredo nem chave de acesso — a ficha so abre por rota autenticada.
     * E so um jeito de a secretaria achar a linha certa na fila.
     */
    private function protocolo(PreCadastro $proposta): string
    {
        return 'PC-'.now()->format('Y').'-'.str_pad((string) $proposta->getKey(), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Confere se a `QueryException` e o unique de `cpf_pendente` colidindo,
     * e nao outro erro de integridade que precisa continuar subindo.
     */
    private function ehColisaoDeCpfPendente(QueryException $erro): bool
    {
        // `errorInfo[0]` e o SQLSTATE que o driver PDO devolveu de verdade —
        // mais confiavel que `getCode()`, que alguns drivers deixam vazio ou
        // preenchem com outra coisa.
        return ($erro->errorInfo[0] ?? null) === '23000' && str_contains($erro->getMessage(), 'cpf_pendente');
    }

    /**
     * O que a ficha ja vem preenchida.
     *
     * Quando a conferencia **nao** bateu, sai daqui um formulario com apenas o
     * CPF e a data que a propria pessoa digitou — nada que ela ja nao tenha
     * escrito. E o que torna a resposta indistinguivel de um CPF novo.
     *
     * @return array<string, mixed>
     */
    private function fichaInicial(IdentidadePublica $identidade): array
    {
        $vazia = array_fill_keys(PreCadastro::camposDaProposta(), null);
        $vazia['cpf'] = $identidade->cpf;
        $vazia['data_nascimento'] = $identidade->dataNascimento;
        $vazia['filhos'] = [];
        // Mesma chave presente nos dois formatos de `ficha` (vazia e
        // preenchida) — sem isto o shape do prop mudava conforme
        // `identificado`, o que o frontend da Task 15 herdaria como
        // instabilidade (a chave simplesmente nao existiria no caso vazio).
        $vazia['congregacao_id'] = null;

        if (! $identidade->conferida()) {
            return $vazia;
        }

        $origem = $identidade->membroId !== null
            ? Membro::withTrashed()->with('filhos')->find($identidade->membroId)
            : PreCadastro::with('filhos')->find($identidade->preCadastroId);

        if ($origem === null) {
            return $vazia;
        }

        $ficha = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $valor = $origem->{$campo};

            $ficha[$campo] = match (true) {
                $valor === null => null,
                $valor instanceof \BackedEnum => $valor->value,
                $valor instanceof \DateTimeInterface => $valor->format('Y-m-d'),
                is_bool($valor) => $valor,
                default => (string) $valor,
            };
        }

        $ficha['congregacao_id'] = (string) $origem->congregacao_id;
        $ficha['filhos'] = $origem->filhos->map(fn ($filho): array => [
            'nome' => $filho->nome,
            'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
        ])->all();

        return $ficha;
    }
}
