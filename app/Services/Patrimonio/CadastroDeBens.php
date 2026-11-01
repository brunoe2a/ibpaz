<?php

namespace App\Services\Patrimonio;

use App\Models\Bem;
use App\Models\ContaPagar;
use App\Models\Lancamento;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CadastroDeBens
{
    private const PREFIXO = 'IBP-';

    /** @param array<string, mixed> $dados */
    public function cadastrar(array $dados): Bem
    {
        return DB::transaction(fn (): Bem => Bem::create([...$dados, 'plaqueta' => $this->proximaPlaqueta()]));
    }

    /**
     * Compra em conta imobilizada que ainda nao virou bem. Sai da consulta, sem fila
     * propria: o que nao foi tombado se descobre olhando o livro. A conta paga de novo
     * depois de um estorno gera outro lancamento, e o bem dela continua valendo.
     *
     * @return Builder<Lancamento>
     */
    public function aguardando(User $usuario): Builder
    {
        return $this->semBem()->visiveisPara($usuario);
    }

    /** @return Builder<Lancamento> */
    public function semBem(): Builder
    {
        return Lancamento::query()
            ->where('lancamentos.status', Lancamento::REALIZADO)
            ->where('lancamentos.tipo', 'saida')
            ->whereNull('lancamentos.estorno_de_id')
            ->whereHas('plano', fn (Builder $q) => $q->where('imobilizado', true))
            ->whereNotIn('lancamentos.id', DB::table('bens')->whereNotNull('lancamento_id')->select('lancamento_id'))
            ->where(fn (Builder $q) => $q
                ->where('lancamentos.origem_type', '!=', (new ContaPagar)->getMorphClass())
                ->orWhereNull('lancamentos.origem_type')
                ->orWhereNotIn('lancamentos.origem_id', DB::table('bens')->whereNotNull('conta_pagar_id')->select('conta_pagar_id')));
    }

    /**
     * Uma nota, varias unidades. A trava no lancamento faz o segundo clique esperar
     * e encontrar o bem do primeiro.
     *
     * @param  array<string, mixed>  $dados
     * @return list<Bem>
     */
    public function tombar(Lancamento $lancamento, array $dados, int $unidades, User $usuario): array
    {
        return DB::transaction(function () use ($lancamento, $dados, $unidades, $usuario): array {
            Lancamento::query()->lockForUpdate()->whereKey($lancamento->id)->sole();

            if (! $this->aguardando($usuario)->whereKey($lancamento->id)->exists()) {
                throw ValidationException::withMessages(['lancamento' => 'Este lançamento já foi tombado.']);
            }

            $conta = $lancamento->origem_type === (new ContaPagar)->getMorphClass()
                ? ContaPagar::query()->find($lancamento->origem_id)
                : null;
            $bens = [];

            foreach ($this->ratear((string) $lancamento->valor, $unidades) as $valor) {
                $bens[] = $this->cadastrar([
                    ...$dados,
                    'congregacao_id' => $lancamento->congregacao_id,
                    'valor_aquisicao' => $valor,
                    'forma_aquisicao' => 'compra',
                    'data_aquisicao' => ($lancamento->data_pagamento ?? $lancamento->data_competencia)->toDateString(),
                    'documento' => $lancamento->documento,
                    'fornecedor_id' => $conta?->fornecedor_id,
                    'lancamento_id' => $lancamento->id,
                    'conta_pagar_id' => $conta?->id,
                ]);
            }

            return $bens;
        });
    }

    /**
     * A sobra dos centavos vai na ultima parte, para a soma fechar com a nota.
     *
     * @return list<string>
     */
    public function ratear(string $total, int $partes): array
    {
        $centavos = (int) round((float) $total * 100);
        $parte = (int) floor($centavos / $partes);
        $valores = [];

        for ($n = 1; $n <= $partes; $n++) {
            $valor = $n === $partes ? $centavos - $parte * ($partes - 1) : $parte;
            $valores[] = number_format($valor / 100, 2, '.', '');
        }

        return $valores;
    }

    /** @return Collection<int, User> */
    public static function equipe(int $congregacaoId): Collection
    {
        return User::permission('patrimonio.editar')->where('ativo', true)->get()
            ->filter(fn (User $u): bool => $u->veTodasCongregacoes() || $u->congregacao_id === $congregacaoId)
            ->values();
    }

    private function proximaPlaqueta(): string
    {
        $linha = DB::table('patrimonio_sequencias')->lockForUpdate()->first();
        abort_if($linha === null, 500);

        $numero = (int) $linha->ultimo + 1;
        DB::table('patrimonio_sequencias')->where('id', $linha->id)->update(['ultimo' => $numero]);

        return self::PREFIXO.str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }
}
