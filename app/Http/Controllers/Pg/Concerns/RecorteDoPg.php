<?php

namespace App\Http\Controllers\Pg\Concerns;

use App\Models\Congregacao;
use App\Models\PequenoGrupo;
use App\Models\PgRegiao;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * O que toda tela interna de PG repete: a congregacao olhada, o recorte do lider
 * de departamento e a prova de que o id recebido pertence a quem pediu.
 */
trait RecorteDoPg
{
    protected function congregacaoDaTela(Request $request): ?int
    {
        $usuario = $request->user();

        return $usuario->veTodasCongregacoes()
            ? ($request->integer('congregacao_id') ?: Congregacao::sede()?->id)
            : $usuario->congregacao_id;
    }

    protected function garantirRecorte(Request $request): void
    {
        abort_unless($this->acesso->noRecorte($request->user()), 403);
    }

    protected function garantirGrupo(Request $request, PequenoGrupo $grupo): void
    {
        $this->garantirRecorte($request);
        abort_unless(PequenoGrupo::query()->visiveisPara($request->user())->whereKey($grupo->id)->exists(), 403);
    }

    /**
     * Os PGs que a pessoa alcanca na congregacao da tela. Listagem amarra aqui, e os
     * ids que chegam por filtro so estreitam o resultado.
     *
     * @return Builder<PequenoGrupo>
     */
    protected function gruposDaTela(User $usuario, ?int $congregacao): Builder
    {
        return PequenoGrupo::query()->visiveisPara($usuario)
            ->when($congregacao !== null, fn (Builder $q) => $q->where('congregacao_id', $congregacao));
    }

    /** @return list<array{value: string, label: string}> */
    protected function opcoesDeRegiao(User $usuario, ?int $congregacao = null): array
    {
        return array_values(PgRegiao::query()
            ->whereHas('rede', fn (Builder $q) => $q
                ->when(! $usuario->veTodasCongregacoes(), fn (Builder $r) => $r->where('congregacao_id', $usuario->congregacao_id))
                ->when($congregacao !== null, fn (Builder $r) => $r->where('congregacao_id', $congregacao)))
            ->orderBy('nome')
            ->get()
            ->map(fn (PgRegiao $r): array => ['value' => (string) $r->id, 'label' => $r->nome])
            ->all());
    }

    /** @return list<array{value: string, label: string}> */
    protected function opcoesDeGrupo(User $usuario, ?int $congregacao): array
    {
        return array_values($this->gruposDaTela($usuario, $congregacao)
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(fn (PequenoGrupo $g): array => ['value' => (string) $g->id, 'label' => $g->nome])
            ->all());
    }

    /** Sem o escape, `%` e `_` digitados na busca virariam curinga do LIKE. */
    protected function padraoDeBusca(string $termo): string
    {
        return '%'.addcslashes($termo, '\\%_').'%';
    }
}
