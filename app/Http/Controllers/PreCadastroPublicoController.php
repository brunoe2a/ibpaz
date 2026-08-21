<?php

namespace App\Http\Controllers;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Http\Requests\IdentificacaoPublicaRequest;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
