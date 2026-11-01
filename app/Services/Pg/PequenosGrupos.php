<?php

namespace App\Services\Pg;

use App\Models\PequenoGrupo;
use App\Models\PgLider;
use App\Models\PgParticipante;
use App\Models\PgReuniao;
use App\Models\PgTema;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PequenosGrupos
{
    private function hoje(): string
    {
        return now('America/Cuiaba')->toDateString();
    }

    /**
     * O relatorio do lider. Total vem da soma aqui, nunca do cliente.
     *
     * @param  array<string, mixed>  $dados
     * @param  array<int, int>  $presentes  participantes
     * @param  bool  $veSigilo  se quem lanca le pedidos, observacao de presenca e lista de presentes
     */
    public function lancar(PequenoGrupo $grupo, array $dados, array $presentes, User $usuario, bool $semPrazo = false, bool $veSigilo = true): PgReuniao
    {
        $data = (string) $dados['data_reuniao'];
        $this->garantirPrazo($data, $semPrazo);
        $this->garantirTema($grupo, $dados['tema_id'] ?? null);

        $realizada = (bool) ($dados['realizada'] ?? true);

        if (! $realizada && blank($dados['motivo_nao_realizada'] ?? null)) {
            throw ValidationException::withMessages(['motivo_nao_realizada' => 'Informe por que a reunião não aconteceu.']);
        }

        $contadores = [];

        foreach (PgReuniao::CONTADORES as $campo) {
            $contadores[$campo] = $realizada ? (int) ($dados[$campo] ?? 0) : 0;
        }

        return DB::transaction(function () use ($grupo, $dados, $data, $realizada, $contadores, $presentes, $usuario, $veSigilo): PgReuniao {
            $reuniao = PgReuniao::query()->where('pequeno_grupo_id', $grupo->id)->whereDate('data', $data)->first()
                ?? new PgReuniao(['pequeno_grupo_id' => $grupo->id, 'data' => $data]);

            // Quem nao le o que esta gravado corrige no escuro: pedidos, observacao de
            // presenca e presentes ficam como estavam, venha o que vier. Reuniao que
            // nao aconteceu nao tem sigilo a guardar.
            $manter = ! $veSigilo && $reuniao->exists && $reuniao->realizada;

            if ($manter && ! $realizada) {
                throw ValidationException::withMessages(['motivo_nao_realizada' => 'Só o líder, a supervisão ou a gestão podem desfazer uma reunião já lançada.']);
            }

            $sigilo = fn (string $campo): ?string => match (true) {
                ! $realizada => null,
                $manter => $reuniao->getAttribute($campo),
                default => $dados[$campo] ?? null,
            };

            $reuniao->fill([
                ...$contadores,
                'realizada' => $realizada,
                'motivo_nao_realizada' => $realizada ? null : $dados['motivo_nao_realizada'],
                'tema_id' => $dados['tema_id'] ?? null,
                'tema_livre' => $dados['tema_livre'] ?? null,
                'total' => array_sum($contadores),
                'obs_presenca' => $sigilo('obs_presenca'),
                'obs_licao' => $realizada ? ($dados['obs_licao'] ?? null) : null,
                'pedidos_oracao' => $sigilo('pedidos_oracao'),
                'lancado_por' => $usuario->id,
            ])->save();

            if ($manter) {
                return $reuniao;
            }

            $validos = $realizada
                ? PgParticipante::query()->where('pequeno_grupo_id', $grupo->id)->whereIn('id', $presentes)->pluck('id')
                : collect();

            $reuniao->presencas()->whereNotIn('participante_id', $validos)->delete();

            foreach ($validos as $id) {
                $reuniao->presencas()->firstOrCreate(['participante_id' => $id]);
            }

            return $reuniao;
        });
    }

    /** Em igreja, estar em dois acontece: avisa e deixa confirmar. Quem lidera outro passa. */
    public function adicionarParticipante(PequenoGrupo $grupo, string $tipo, int $id, bool $confirmou): PgParticipante
    {
        $coluna = $tipo === 'membro' ? 'membro_id' : 'visitante_id';

        $aqui = PgParticipante::query()->where('pequeno_grupo_id', $grupo->id)->where($coluna, $id)->whereNull('saida')->first();

        if ($aqui !== null) {
            return $aqui;
        }

        $emOutro = PgParticipante::query()->where($coluna, $id)->whereNull('saida')
            ->whereHas('grupo', fn ($q) => $q->where('status', '!=', 'encerrado'))
            ->with('grupo:id,nome')
            ->first();

        $lideraOutro = $tipo === 'membro' && PgLider::query()->where('membro_id', $id)->whereNull('fim')->where('pequeno_grupo_id', '!=', $grupo->id)->exists();

        if ($emOutro !== null && ! $lideraOutro && ! $confirmou) {
            throw ValidationException::withMessages(['confirmar' => "Esta pessoa já está no PG {$emOutro->grupo?->nome}. Confirme para incluir também."]);
        }

        return PgParticipante::create(['pequeno_grupo_id' => $grupo->id, $coluna => $id, 'entrada' => $this->hoje()]);
    }

    /** Um titular por vez: o novo fecha o vinculo do anterior, que fica no historico. */
    public function definirLider(PequenoGrupo $grupo, int $membroId, string $papel): PgLider
    {
        return DB::transaction(function () use ($grupo, $membroId, $papel): PgLider {
            PgLider::query()
                ->where('pequeno_grupo_id', $grupo->id)
                ->whereNull('fim')
                ->when($papel === 'lider', fn ($q) => $q->where('papel', 'lider'), fn ($q) => $q->where('membro_id', $membroId))
                ->update(['fim' => $this->hoje()]);

            return PgLider::create(['pequeno_grupo_id' => $grupo->id, 'membro_id' => $membroId, 'papel' => $papel, 'inicio' => $this->hoje()]);
        });
    }

    /**
     * Cria o PG novo e move quem vai. O de origem continua ativo. Nada se apaga.
     *
     * @param  array<string, mixed>  $dados
     * @param  array<int, int>  $vao  participantes do PG de origem
     */
    public function multiplicar(PequenoGrupo $origem, array $dados, array $vao): PequenoGrupo
    {
        return DB::transaction(function () use ($origem, $dados, $vao): PequenoGrupo {
            $hoje = $this->hoje();

            $novo = PequenoGrupo::create([
                ...$origem->only(['congregacao_id', 'regiao_id', 'publico', 'dia_semana', 'horario']),
                'nome' => $dados['nome'],
                'anfitriao_membro_id' => $dados['anfitriao_membro_id'] ?? null,
                'endereco' => $dados['endereco'] ?? null,
                'bairro' => $dados['bairro'] ?? null,
                'cidade' => $dados['cidade'] ?? null,
                'inicio_em' => $hoje,
                'origem_pg_id' => $origem->id,
                'status' => 'ativo',
            ]);

            PgLider::create(['pequeno_grupo_id' => $novo->id, 'membro_id' => $dados['lider_membro_id'], 'papel' => 'lider', 'inicio' => $hoje]);

            $saindo = PgParticipante::query()->where('pequeno_grupo_id', $origem->id)->whereNull('saida')->whereIn('id', $vao)->get();

            foreach ($saindo as $participante) {
                $participante->update(['saida' => $hoje]);

                PgParticipante::create([
                    'pequeno_grupo_id' => $novo->id,
                    ...$participante->only(['membro_id', 'visitante_id']),
                    'entrada' => $hoje,
                ]);
            }

            $origem->update(['multiplicado_em' => $hoje]);

            return $novo;
        });
    }

    /**
     * Ninguem fica solto: cada participante vai para outro PG ou tem a saida registrada.
     *
     * @param  array<int|string, int|string|null>  $destinos  participante => PG de destino, ou vazio para saida
     */
    public function encerrar(PequenoGrupo $grupo, array $destinos): void
    {
        DB::transaction(function () use ($grupo, $destinos): void {
            $hoje = $this->hoje();
            $ativos = PgParticipante::query()->where('pequeno_grupo_id', $grupo->id)->whereNull('saida')->get();

            foreach ($ativos as $participante) {
                if (! array_key_exists($participante->id, $destinos)) {
                    throw ValidationException::withMessages(['destinos' => 'Dê destino ou saída a todos os participantes.']);
                }

                $destino = PequenoGrupo::query()->emAtividade()->where('congregacao_id', $grupo->congregacao_id)->whereKeyNot($grupo->id)->find($destinos[$participante->id] ?? 0);
                $participante->update(['saida' => $hoje]);

                if ($destino instanceof PequenoGrupo) {
                    PgParticipante::create(['pequeno_grupo_id' => $destino->id, ...$participante->only(['membro_id', 'visitante_id']), 'entrada' => $hoje]);
                }
            }

            PgLider::query()->where('pequeno_grupo_id', $grupo->id)->whereNull('fim')->update(['fim' => $hoje]);
            $grupo->update(['status' => 'encerrado', 'encerrado_em' => $hoje]);
        });
    }

    /** A data mais recente em que o PG deveria ter se reunido. */
    public function ultimaData(PequenoGrupo $grupo): ?string
    {
        if ($grupo->dia_semana === null) {
            return null;
        }

        $hoje = CarbonImmutable::parse($this->hoje());

        return ($hoje->dayOfWeek === $grupo->dia_semana ? $hoje : $hoje->previous($grupo->dia_semana))->toDateString();
    }

    /** `exists` prova que o tema existe, nao que ele e desta congregacao. */
    private function garantirTema(PequenoGrupo $grupo, mixed $temaId): void
    {
        if ($temaId !== null && ! PgTema::query()->where('congregacao_id', $grupo->congregacao_id)->whereKey($temaId)->exists()) {
            throw ValidationException::withMessages(['tema_id' => 'Este tema é de outra congregação.']);
        }
    }

    private function garantirPrazo(string $data, bool $semPrazo): void
    {
        $limite = (int) config('ibpaz.pg.dias_para_lancar', 15);
        $minimo = CarbonImmutable::parse($this->hoje())->subDays($limite)->toDateString();

        if ($data > $this->hoje()) {
            throw ValidationException::withMessages(['data_reuniao' => 'Esta data ainda não chegou.']);
        }

        if (! $semPrazo && $data < $minimo) {
            throw ValidationException::withMessages(['data_reuniao' => "Passou de {$limite} dias. Peça ao supervisor para lançar."]);
        }
    }
}
