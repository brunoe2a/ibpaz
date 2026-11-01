<?php

namespace App\Services;

use App\Enums\CategoriaVisitante;
use App\Enums\SituacaoVisitante;
use App\Enums\StatusMembro;
use App\Models\Departamento;
use App\Models\DepartamentoParticipante;
use App\Models\EbdClasseProfessor;
use App\Models\EbdMatricula;
use App\Models\Membro;
use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\PgRegiao;
use App\Models\User;
use App\Models\Visitante;
use App\Support\Permissoes;
use Illuminate\Support\Collection;

/**
 * O unico lugar que decide quem recebe uma mensagem.
 *
 * Os filtros vem da tela, entao o alcance de quem envia e aplicado aqui, e nao no
 * formulario: usuario de filial nao alcanca a sede, e lider so alcanca o proprio
 * departamento, mesmo forjando a requisicao.
 *
 * @phpstan-type Destinatario array<string, mixed>
 */
class PublicoDaComunicacao
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, Destinatario>
     */
    public function resolver(array $filtros, User $usuario): Collection
    {
        $departamentos = $this->departamentosPermitidos($filtros, $usuario);
        $lider = $usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO);
        $pessoas = collect();

        if ((bool) ($filtros['incluir_membros'] ?? true)) {
            $pessoas = $pessoas->concat($this->membros($filtros, $usuario, $departamentos));
        }

        if (! $lider && $departamentos === null) {
            $pessoas = $pessoas->concat($this->visitantes($filtros, $usuario));
        }

        return $pessoas->values();
    }

    /**
     * Quantos recebem e quantos ficam de fora, para a pessoa ver antes de enviar.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{total: int, recebem: int, sem_contato: int, optout: int}
     */
    public function resumo(array $filtros, User $usuario, string $canal = 'email'): array
    {
        $pessoas = $this->resolver($filtros, $usuario);
        $contato = $canal === 'email' ? 'email' : 'celular';
        $optout = $canal === 'email' ? 'optout_email' : 'optout_whatsapp';

        return [
            'total' => $pessoas->count(),
            'recebem' => $pessoas->filter(fn (array $p): bool => filled($p[$contato]) && ! $p[$optout])->count(),
            'sem_contato' => $pessoas->filter(fn (array $p): bool => blank($p[$contato]))->count(),
            'optout' => $pessoas->filter(fn (array $p): bool => filled($p[$contato]) && $p[$optout])->count(),
        ];
    }

    /** @return list<int> */
    public function departamentosDoLider(User $usuario): array
    {
        $membroId = $usuario->membro_id
            ?? Membro::query()->where('email', $usuario->email)->value('id');

        if ($membroId === null) {
            return [];
        }

        return array_values(Departamento::query()
            ->whereHas('lideres', fn ($lider) => $lider->where('membro_id', $membroId))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Sem departamento escolhido devolve null: toda a igreja. Lider nunca cai nesse caso.
     *
     * @param  array<string, mixed>  $filtros
     * @return list<int>|null
     */
    private function departamentosPermitidos(array $filtros, User $usuario): ?array
    {
        $pedidos = array_values(array_map('intval', (array) ($filtros['departamento_ids'] ?? [])));

        if (! $usuario->hasRole(Permissoes::PAPEL_LIDER_DEPARTAMENTO)) {
            return $pedidos === [] ? null : $pedidos;
        }

        $dele = $this->departamentosDoLider($usuario);

        return $pedidos === [] ? $dele : array_values(array_intersect($pedidos, $dele));
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<int>|null  $departamentos
     * @return Collection<int, Destinatario>
     */
    private function membros(array $filtros, User $usuario, ?array $departamentos): Collection
    {
        $congregacaoId = isset($filtros['congregacao_id']) ? (int) $filtros['congregacao_id'] : null;

        $membros = Membro::query()
            ->visiveisPara($usuario, $congregacaoId ?: null)
            ->where('status', StatusMembro::Ativo)
            ->when($filtros['sexo'] ?? null, fn ($consulta, $sexo) => $consulta->where('sexo', $sexo))
            ->when(($filtros['pg_id'] ?? null) !== null, fn ($consulta) => $consulta->whereIn(
                'id',
                PgParticipante::query()->where('pequeno_grupo_id', (int) $filtros['pg_id'])->whereNull('saida')->whereNotNull('membro_id')->select('membro_id'),
            ))
            ->when(($filtros['pg_regiao_id'] ?? null) !== null, fn ($consulta) => $consulta->whereIn(
                'id',
                PgParticipante::query()->whereNull('saida')->whereNotNull('membro_id')
                    ->whereIn('pequeno_grupo_id', PequenoGrupo::query()->where('regiao_id', (int) $filtros['pg_regiao_id'])->select('id'))
                    ->select('membro_id'),
            ))
            ->when((bool) ($filtros['pg_lideres'] ?? false), fn ($consulta) => $consulta->whereIn(
                'id',
                PgLider::query()->whereNull('fim')->select('membro_id'),
            ))
            ->when((bool) ($filtros['pg_supervisores'] ?? false), fn ($consulta) => $consulta->whereIn(
                'id',
                PgRegiao::query()->whereNotNull('supervisor_membro_id')->select('supervisor_membro_id'),
            ))
            ->when(($filtros['ebd_classe_id'] ?? null) !== null, fn ($consulta) => $consulta->whereIn(
                'id',
                EbdMatricula::query()->where('classe_id', (int) $filtros['ebd_classe_id'])->where('status', 'ativa')->whereNotNull('membro_id')->select('membro_id'),
            ))
            ->when((bool) ($filtros['ebd_professores'] ?? false), fn ($consulta) => $consulta->whereIn(
                'id',
                EbdClasseProfessor::query()->whereHas('periodo', fn ($p) => $p->where('status', 'ativo'))->select('membro_id'),
            ))
            ->when($departamentos !== null, fn ($consulta) => $consulta->whereIn(
                'id',
                DepartamentoParticipante::query()->ativos()->whereIn('departamento_id', $departamentos ?? [])->select('membro_id'),
            ))
            ->with('congregacao:id,nome')
            ->get(['id', 'nome', 'email', 'celular', 'congregacao_id', 'data_nascimento', 'email_optout_em', 'whatsapp_optout_em']);

        /** @var Collection<int, Destinatario> $lista */
        $lista = $membros
            ->filter(fn (Membro $membro): bool => $this->passaNaData($membro->data_nascimento, $filtros))
            ->map(fn (Membro $membro): array => [
                'tipo' => 'membro',
                'id' => $membro->id,
                'nome' => $membro->nome,
                'email' => $membro->email,
                'celular' => $membro->celular,
                'congregacao' => $membro->congregacao?->nome,
                'optout_email' => $membro->email_optout_em !== null,
                'optout_whatsapp' => $membro->whatsapp_optout_em !== null,
            ]);

        return $lista->values();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, Destinatario>
     */
    private function visitantes(array $filtros, User $usuario): Collection
    {
        $categorias = array_filter([
            ($filtros['incluir_visitantes'] ?? false) ? CategoriaVisitante::Visitante : null,
            ($filtros['incluir_congregados'] ?? false) ? CategoriaVisitante::Congregado : null,
        ]);

        if ($categorias === []) {
            return collect();
        }

        $congregacaoId = isset($filtros['congregacao_id']) ? (int) $filtros['congregacao_id'] : null;

        $visitantes = Visitante::query()
            ->visiveisPara($usuario, $congregacaoId ?: null)
            ->whereIn('categoria', $categorias)
            ->where('situacao', '!=', SituacaoVisitante::Membro)
            ->where('aceita_contato', true)
            ->whereNull('anonimizado_em')
            ->when($filtros['sexo'] ?? null, fn ($consulta, $sexo) => $consulta->where('sexo', $sexo))
            ->with('congregacao:id,nome')
            ->get();

        /** @var Collection<int, Destinatario> $lista */
        $lista = $visitantes
            ->filter(fn (Visitante $visitante): bool => $this->passaNaData($visitante->data_nascimento, $filtros))
            ->map(fn (Visitante $visitante): array => [
                'tipo' => 'visitante',
                'id' => $visitante->id,
                'nome' => $visitante->nome,
                'email' => $visitante->email,
                'celular' => $visitante->celular,
                'congregacao' => $visitante->congregacao?->nome,
                'optout_email' => $visitante->email_optout_em !== null,
                'optout_whatsapp' => $visitante->whatsapp_optout_em !== null,
            ]);

        return $lista->values();
    }

    /**
     * Idade e mes em PHP: `MONTH()` nao existe no SQLite dos testes, e a lista e de
     * centenas de pessoas.
     *
     * @param  array<string, mixed>  $filtros
     */
    private function passaNaData(mixed $nascimento, array $filtros): bool
    {
        $minima = $filtros['idade_min'] ?? null;
        $maxima = $filtros['idade_max'] ?? null;
        $doMes = (bool) ($filtros['aniversariantes_mes'] ?? false);

        if ($minima === null && $maxima === null && ! $doMes) {
            return true;
        }

        if ($nascimento === null) {
            return false;
        }

        $hoje = now('America/Cuiaba');
        $idade = (int) $nascimento->diffInYears($hoje);

        return (! $doMes || $nascimento->month === $hoje->month)
            && ($minima === null || $idade >= (int) $minima)
            && ($maxima === null || $idade <= (int) $maxima);
    }
}
