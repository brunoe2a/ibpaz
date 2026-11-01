<?php

namespace App\Services\Financeiro;

use App\Enums\FormaFinanceira;
use App\Models\ContagemCulto;
use App\Models\ContagemItem;
use App\Models\Contribuicao;
use App\Models\ContribuicaoTipo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContagemDoCulto
{
    public function __construct(private readonly LivroCaixa $livro) {}

    /** Quem contou nao confirma sozinho: a conferencia tem de vir de outra conta. */
    public function conferir(ContagemCulto $contagem, User $usuario): void
    {
        if ($contagem->status !== ContagemCulto::ABERTA) {
            throw ValidationException::withMessages(['status' => 'Esta contagem já foi conferida.']);
        }

        if ($contagem->contado_por_1 === $usuario->id) {
            throw ValidationException::withMessages(['status' => 'A conferência precisa ser de outra pessoa.']);
        }

        if (! $contagem->itens()->exists()) {
            throw ValidationException::withMessages(['status' => 'A contagem está vazia.']);
        }

        $contagem->update(['status' => ContagemCulto::CONFERIDA, 'contado_por_2' => $usuario->id]);
    }

    /** Uma linha no livro por tipo e forma, e uma contribuicao por item. Repetir nao duplica. */
    public function lancar(ContagemCulto $contagem, User $usuario): void
    {
        DB::transaction(function () use ($contagem, $usuario): void {
            $atual = ContagemCulto::query()->lockForUpdate()->findOrFail($contagem->id);

            if ($atual->status === ContagemCulto::LANCADA) {
                return;
            }

            if ($atual->status !== ContagemCulto::CONFERIDA) {
                throw ValidationException::withMessages(['status' => 'A contagem precisa da segunda conferência.']);
            }

            $tipos = ContribuicaoTipo::query()->get()->keyBy('id');
            $grupos = $atual->itens()->get()->groupBy(fn (ContagemItem $item): string => "{$item->tipo_id}|{$item->forma}");

            foreach ($grupos as $itens) {
                $primeiro = $itens->first();
                $tipo = $tipos[$primeiro->tipo_id];
                $centavos = $itens->sum(fn (ContagemItem $item): int => (int) round((float) $item->valor * 100));

                $lancamento = $this->livro->registrar([
                    'congregacao_id' => $atual->congregacao_id,
                    'conta_id' => $atual->conta_id,
                    'plano_conta_id' => $tipo->plano_conta_id,
                    'fundo_id' => $tipo->fundo_id,
                    'tipo' => 'entrada',
                    'valor' => number_format($centavos / 100, 2, '.', ''),
                    'data_competencia' => $atual->data->toDateString(),
                    'forma' => $primeiro->forma,
                    'descricao' => "{$tipo->nome} do culto, ".FormaFinanceira::from($primeiro->forma)->rotulo(),
                    'origem_type' => $atual->getMorphClass(),
                    'origem_id' => $atual->id,
                ], $usuario);

                foreach ($itens as $item) {
                    Contribuicao::create([
                        'congregacao_id' => $atual->congregacao_id,
                        'membro_id' => $item->membro_id,
                        'visitante_id' => $item->visitante_id,
                        'tipo_id' => $item->tipo_id,
                        'valor' => $item->valor,
                        'data' => $atual->data->toDateString(),
                        'forma' => $item->forma,
                        'origem' => 'culto',
                        'contagem_id' => $atual->id,
                        'lancamento_id' => $lancamento->id,
                        'registrado_por' => $usuario->id,
                    ]);
                }
            }

            $atual->update(['status' => ContagemCulto::LANCADA]);
        });
    }
}
