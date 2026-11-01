<?php

namespace App\Services\Ebd;

use App\Models\ContaFinanceira;
use App\Models\ContagemCulto;
use App\Models\ContribuicaoTipo;
use App\Models\EbdAula;
use App\Models\EbdClasse;
use App\Models\EbdMatricula;
use App\Models\EbdPeriodo;
use App\Models\EbdPresenca;
use App\Models\FinanceiroConfiguracao;
use App\Models\User;
use App\Support\Permissoes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EscolaDominical
{
    public const FALTAS_SEGUIDAS = 3;

    private const COLUNAS = ['membro' => 'membro_id', 'visitante' => 'visitante_id', 'crianca' => 'crianca_id'];

    /** Encerrado e so leitura, menos para o administrador. */
    public function garantirEscrita(EbdPeriodo $periodo, User $usuario): void
    {
        if ($periodo->status === 'encerrado' && ! $usuario->hasRole(Permissoes::PAPEL_ADMINISTRADOR)) {
            throw ValidationException::withMessages(['periodo' => 'Este período está encerrado.']);
        }
    }

    public function ativar(EbdPeriodo $periodo): void
    {
        $outro = EbdPeriodo::query()
            ->where('congregacao_id', $periodo->congregacao_id)
            ->where('status', 'ativo')
            ->whereKeyNot($periodo->id)
            ->exists();

        if ($outro) {
            throw ValidationException::withMessages(['periodo' => 'Encerre o período ativo antes de ativar outro.']);
        }

        $periodo->update(['status' => 'ativo']);
    }

    public function matricular(EbdClasse $classe, EbdPeriodo $periodo, string $tipo, int $id, string $data): EbdMatricula
    {
        return DB::transaction(function () use ($classe, $periodo, $tipo, $id, $data): EbdMatricula {
            $matricula = new EbdMatricula([
                'classe_id' => $classe->id,
                'periodo_id' => $periodo->id,
                self::COLUNAS[$tipo] => $id,
                'data' => $data,
                'status' => 'ativa',
            ]);
            $chave = $matricula->chave();

            $existente = EbdMatricula::query()->where('chave_ativa', $chave)->first();

            if ($existente !== null) {
                return $existente;
            }

            $matricula->chave_ativa = $chave;
            $matricula->save();

            return $matricula;
        });
    }

    /** Fecha uma, abre outra: o historico da classe anterior fica onde esta. */
    public function transferir(EbdMatricula $matricula, EbdClasse $destino, string $data): EbdMatricula
    {
        return DB::transaction(function () use ($matricula, $destino, $data): EbdMatricula {
            $matricula->update(['status' => 'transferida', 'chave_ativa' => null]);

            return EbdMatricula::create([
                'classe_id' => $destino->id,
                'periodo_id' => $matricula->periodo_id,
                ...$matricula->only(['membro_id', 'visitante_id', 'crianca_id']),
                'data' => $data,
                'status' => 'ativa',
                'chave_ativa' => $matricula->chave(),
            ]);
        });
    }

    public function encerrarMatricula(EbdMatricula $matricula, string $status): void
    {
        $matricula->update(['status' => $status, 'chave_ativa' => null]);
    }

    /**
     * Quem entrou depois da aula nao entra na conta dela.
     *
     * @return Collection<int, EbdMatricula>
     */
    public function chamaveis(EbdAula $aula): Collection
    {
        return EbdMatricula::query()
            ->where('classe_id', $aula->classe_id)
            ->where('periodo_id', $aula->periodo_id)
            ->where('status', 'ativa')
            ->whereDate('data', '<=', $aula->data->toDateString())
            ->with(['membro:id,nome,foto', 'visitante:id,nome', 'crianca:id,nome'])
            ->get()
            ->sortBy(fn (EbdMatricula $m): string => (string) $m->pessoaNome())
            ->values();
    }

    /** @param array<int|string, string> $presencas por matricula */
    public function registrarChamada(EbdAula $aula, array $presencas): void
    {
        DB::transaction(function () use ($aula, $presencas): void {
            foreach ($this->chamaveis($aula) as $matricula) {
                EbdPresenca::query()->updateOrCreate(
                    ['aula_id' => $aula->id, 'matricula_id' => $matricula->id],
                    ['status' => $presencas[$matricula->id] ?? 'falta'],
                );
            }
        });
    }

    /** @return Collection<int, EbdMatricula> sem nada indo para o aluno */
    public function precisamDeContato(int $classeId, int $periodoId, int $faltas = self::FALTAS_SEGUIDAS): Collection
    {
        $aulas = EbdAula::query()->where('classe_id', $classeId)->where('periodo_id', $periodoId)->orderByDesc('data')->pluck('id');

        return EbdMatricula::query()
            ->where('classe_id', $classeId)->where('periodo_id', $periodoId)->where('status', 'ativa')
            ->with(['presencas', 'membro:id,nome', 'visitante:id,nome', 'crianca:id,nome'])
            ->get()
            ->filter(function (EbdMatricula $matricula) use ($aulas, $faltas): bool {
                $porAula = $matricula->presencas->keyBy('aula_id');
                $seguidas = $aulas->filter(fn (int $id): bool => $porAula->has($id))->take($faltas)
                    ->map(fn (int $id): string => $porAula[$id]->status);

                return $seguidas->count() === $faltas && $seguidas->every(fn (string $s): bool => $s === 'falta');
            })
            ->values();
    }

    /**
     * A classe da idade, ou a mesma se nenhuma servir. Nao grava nada.
     *
     * @return list<array<string, mixed>>
     */
    public function previaDaPromocao(EbdPeriodo $novo, EbdPeriodo $anterior): array
    {
        $classes = EbdClasse::query()->where('congregacao_id', $novo->congregacao_id)->where('ativa', true)->orderBy('ordem')->get();
        $hoje = now('America/Cuiaba')->toDateString();

        $matriculas = EbdMatricula::query()
            ->where('periodo_id', $anterior->id)
            ->where('status', 'ativa')
            ->with(['membro:id,nome,data_nascimento', 'visitante:id,nome,data_nascimento', 'crianca:id,nome,data_nascimento', 'classe:id,nome'])
            ->get()
            ->sortBy(fn (EbdMatricula $m): string => (string) $m->pessoaNome());

        return array_values($matriculas->map(function (EbdMatricula $m) use ($classes, $hoje, $novo): array {
            $nascimento = $m->pessoa()?->data_nascimento;
            $idade = $nascimento === null ? null : (int) $nascimento->diffInYears($hoje);
            $sugerida = $classes->first(fn (EbdClasse $c): bool => $c->serveParaIdade($idade)) ?? $classes->firstWhere('id', $m->classe_id);

            return [
                'matricula_id' => $m->id,
                'nome' => $m->pessoaNome(),
                'idade' => $idade,
                'classe_atual' => $m->classe?->nome,
                'classe_sugerida_id' => $sugerida?->id,
                'ja_promovido' => EbdMatricula::query()->where('chave_ativa', $this->chaveNoPeriodo($m, $novo))->exists(),
            ];
        })->all());
    }

    /**
     * Tudo ou nada. Rodar de novo nao duplica, porque a chave ativa ja existe.
     *
     * @param  array<int|string, int|string|null>  $destinos  matricula => classe. Vazio = nao segue
     */
    public function promover(EbdPeriodo $novo, EbdPeriodo $anterior, array $destinos): int
    {
        return DB::transaction(function () use ($novo, $anterior, $destinos): int {
            $criadas = 0;
            $data = $novo->inicio->toDateString();
            $matriculas = EbdMatricula::query()->where('periodo_id', $anterior->id)->where('status', 'ativa')->get();

            foreach ($matriculas as $matricula) {
                $classe = EbdClasse::query()->where('congregacao_id', $novo->congregacao_id)->find($destinos[$matricula->id] ?? 0);

                if (! $classe instanceof EbdClasse) {
                    continue;
                }

                $tipo = $matricula->membro_id !== null ? 'membro' : ($matricula->visitante_id !== null ? 'visitante' : 'crianca');
                $id = (int) ($matricula->membro_id ?? $matricula->visitante_id ?? $matricula->crianca_id);
                $criada = $this->matricular($classe, $novo, $tipo, $id, $data);
                $criadas += $criada->wasRecentlyCreated ? 1 : 0;
            }

            return $criadas;
        });
    }

    /**
     * Soma as ofertas do dia numa contagem aberta. Quem lanca e a tesouraria, com a dupla
     * conferencia de sempre. Devolve null se nao ha o que enviar.
     */
    public function enviarOferta(int $congregacaoId, string $data, User $usuario): ?ContagemCulto
    {
        $conta = $this->contaDaOferta($congregacaoId);
        $tipo = ContribuicaoTipo::query()->where('nome', 'Oferta')->first();

        if ($conta === null || $tipo === null) {
            throw ValidationException::withMessages(['oferta' => 'Cadastre uma conta financeira e o tipo Oferta antes de enviar.']);
        }

        return DB::transaction(function () use ($congregacaoId, $data, $usuario, $conta, $tipo): ?ContagemCulto {
            $aulas = EbdAula::query()
                ->lockForUpdate()
                ->whereDate('data', $data)
                ->whereNull('contagem_id')
                ->where('oferta', '>', 0)
                ->whereIn('classe_id', EbdClasse::query()->where('congregacao_id', $congregacaoId)->select('id'))
                ->get();

            if ($aulas->isEmpty()) {
                return null;
            }

            $contagem = ContagemCulto::create([
                'congregacao_id' => $congregacaoId,
                'data' => $data,
                'conta_id' => $conta->id,
                'contado_por_1' => $usuario->id,
                'observacoes' => 'Oferta da Escola Dominical',
            ]);

            $centavos = $aulas->sum(fn (EbdAula $a): int => (int) round((float) $a->oferta * 100));
            $contagem->itens()->create(['tipo_id' => $tipo->id, 'forma' => 'dinheiro', 'valor' => number_format($centavos / 100, 2, '.', '')]);

            EbdAula::query()->whereIn('id', $aulas->pluck('id'))->update(['contagem_id' => $contagem->id]);

            return $contagem;
        });
    }

    private function contaDaOferta(int $congregacaoId): ?ContaFinanceira
    {
        $padroes = FinanceiroConfiguracao::atual()->contas_padrao ?? [];
        $contas = ContaFinanceira::query()->where('congregacao_id', $congregacaoId)->where('ativa', true);

        return (clone $contas)->whereKey($padroes[$congregacaoId]['dinheiro'] ?? 0)->first()
            ?? (clone $contas)->where('tipo', 'caixa')->first()
            ?? (clone $contas)->first();
    }

    private function chaveNoPeriodo(EbdMatricula $matricula, EbdPeriodo $periodo): string
    {
        $copia = new EbdMatricula($matricula->only(['membro_id', 'visitante_id', 'crianca_id']));
        $copia->periodo_id = $periodo->id;

        return $copia->chave();
    }
}
