<?php

namespace App\Services\Gabinete;

use App\Enums\TipoProgramacao;
use App\Models\GabineteAgendamento;
use App\Models\GabineteBloqueio;
use App\Models\GabineteDisponibilidade;
use App\Models\Programacao;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Horarios em UTC no banco e em Cuiaba na tela. Tudo que entra e sai passa por aqui. */
class AgendaDoGabinete
{
    private const FUSO = 'America/Cuiaba';

    /**
     * Vagas livres de um dia, descontando agendamentos, bloqueios e a agenda do pastor.
     *
     * @return list<array{inicio: string, fim: string, rotulo: string}>
     */
    public function vagas(User $pastor, string $data): array
    {
        $dia = CarbonImmutable::parse($data, self::FUSO)->startOfDay();
        $agora = now(self::FUSO)->toImmutable();
        $vagas = [];

        $faixas = GabineteDisponibilidade::query()->where('pastor_id', $pastor->id)->where('ativa', true)->where('dia_semana', $dia->dayOfWeek)->orderBy('inicio')->get();

        foreach ($faixas as $faixa) {
            $inicio = CarbonImmutable::parse("{$data} {$faixa->inicio}", self::FUSO);
            $limite = CarbonImmutable::parse("{$data} {$faixa->fim}", self::FUSO);

            while ($inicio->addMinutes($faixa->duracao_minutos)->lte($limite)) {
                $fim = $inicio->addMinutes($faixa->duracao_minutos);

                if ($inicio->gt($agora) && $this->livre($pastor->id, $inicio, $fim)) {
                    $vagas[] = ['inicio' => $inicio->toIso8601String(), 'fim' => $fim->toIso8601String(), 'rotulo' => $inicio->format('H:i')];
                }

                $inicio = $fim;
            }
        }

        return $vagas;
    }

    /**
     * Agenda dentro de uma transacao com trava no pastor: dois pedidos ao mesmo tempo
     * esperam na fila, e o segundo encontra o horario ocupado.
     *
     * @param  array<string, mixed>  $dados
     */
    public function marcar(User $pastor, array $dados, User $autor, bool $soEmVaga = false): GabineteAgendamento
    {
        $inicio = CarbonImmutable::parse((string) $dados['inicio_em'])->setTimezone(self::FUSO);
        $fim = isset($dados['fim_em']) ? CarbonImmutable::parse((string) $dados['fim_em'])->setTimezone(self::FUSO) : $inicio->addHour();

        return DB::transaction(function () use ($pastor, $dados, $autor, $soEmVaga, $inicio, $fim): GabineteAgendamento {
            User::query()->lockForUpdate()->whereKey($pastor->id)->sole();

            $vagaValida = ! $soEmVaga || collect($this->vagas($pastor, $inicio->toDateString()))
                ->contains(fn (array $vaga): bool => CarbonImmutable::parse($vaga['inicio'])->equalTo($inicio));

            if (! $vagaValida || ! $this->livre($pastor->id, $inicio, $fim)) {
                throw ValidationException::withMessages(['inicio_em' => 'Este horário não está mais livre.']);
            }

            $programacao = Programacao::create([
                'congregacao_id' => $dados['congregacao_id'],
                'titulo' => 'Reservado',
                'tipo' => TipoProgramacao::Outro,
                'data_inicio' => $inicio->toDateString(),
                'hora_inicio' => $inicio->format('H:i'),
                'hora_fim' => $fim->format('H:i'),
                'visibilidade' => 'interna',
            ]);

            return GabineteAgendamento::create([
                ...$dados,
                'pastor_id' => $pastor->id,
                'inicio_em' => $inicio->utc(),
                'fim_em' => $fim->utc(),
                'solicitado_por' => $autor->id,
                'programacao_id' => $programacao->id,
                'chave_horario' => $this->chave($pastor->id, $inicio),
            ]);
        });
    }

    public function remarcar(GabineteAgendamento $agendamento, string $novoInicio): void
    {
        $inicio = CarbonImmutable::parse($novoInicio)->setTimezone(self::FUSO);
        $duracao = (int) $agendamento->inicio_em->diffInMinutes($agendamento->fim_em);
        $fim = $inicio->addMinutes($duracao);

        DB::transaction(function () use ($agendamento, $inicio, $fim): void {
            User::query()->lockForUpdate()->whereKey($agendamento->pastor_id)->sole();

            if (! $this->livre($agendamento->pastor_id, $inicio, $fim, $agendamento->id)) {
                throw ValidationException::withMessages(['inicio_em' => 'Este horário não está livre.']);
            }

            $agendamento->update(['inicio_em' => $inicio->utc(), 'fim_em' => $fim->utc(), 'chave_horario' => $this->chave($agendamento->pastor_id, $inicio)]);
            $agendamento->programacao?->update([
                'data_inicio' => $inicio->toDateString(),
                'hora_inicio' => $inicio->format('H:i'),
                'hora_fim' => $fim->format('H:i'),
            ]);
        });
    }

    public function mudarStatus(GabineteAgendamento $agendamento, string $status): void
    {
        // Atendimento que ja aconteceu nao volta a ser cancelado.
        if ($status === 'cancelado' && ! in_array($agendamento->status, ['solicitado', 'confirmado'], true)) {
            return;
        }

        $encerra = in_array($status, ['cancelado', 'faltou'], true);

        $agendamento->update(['status' => $status, 'chave_horario' => $encerra ? null : $agendamento->chave_horario]);

        if ($status === 'cancelado') {
            $agendamento->programacao?->delete();
        }
    }

    private function livre(int $pastorId, CarbonImmutable $inicio, CarbonImmutable $fim, ?int $ignorar = null): bool
    {
        $deUtc = $inicio->utc()->format('Y-m-d H:i:s');
        $ateUtc = $fim->utc()->format('Y-m-d H:i:s');

        $ocupado = GabineteAgendamento::query()->vivos()
            ->where('pastor_id', $pastorId)
            ->when($ignorar !== null, fn ($q) => $q->whereKeyNot($ignorar))
            ->where('inicio_em', '<', $ateUtc)
            ->where('fim_em', '>', $deUtc)
            ->exists();

        $bloqueado = GabineteBloqueio::query()->where('pastor_id', $pastorId)
            ->where('inicio_em', '<', $ateUtc)->where('fim_em', '>', $deUtc)->exists();

        return ! $ocupado && ! $bloqueado && ! $this->temCompromisso($pastorId, $inicio, $fim);
    }

    /** Culto em que o pastor esta escalado tambem ocupa o horario. */
    private function temCompromisso(int $pastorId, CarbonImmutable $inicio, CarbonImmutable $fim): bool
    {
        $membroId = User::query()->whereKey($pastorId)->value('membro_id');

        return $membroId !== null && Programacao::query()
            ->whereDate('data_inicio', $inicio->toDateString())
            ->whereHas('responsaveis', fn ($q) => $q->where('membro_id', $membroId))
            ->whereNotNull('hora_inicio')
            ->where('hora_inicio', '<', $fim->format('H:i'))
            ->where(fn ($q) => $q->whereNull('hora_fim')->orWhere('hora_fim', '>', $inicio->format('H:i')))
            ->exists();
    }

    private function chave(int $pastorId, CarbonImmutable $inicio): string
    {
        return $pastorId.':'.$inicio->utc()->format('YmdHi');
    }
}
