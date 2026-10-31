<?php

namespace App\Services;

use App\Enums\StatusInscricao;
use App\Exceptions\InscricaoRecusada;
use App\Mail\InscricaoNoEvento;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Support\IdentidadeDoInscrito;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Inscrição feita pela própria pessoa, pelo link do evento.
 *
 * Evento pago reserva a vaga como pendente até o prazo de pagamento, e o
 * pagamento acontece depois, na tela da inscrição. O `lockForUpdate()` no evento
 * serializa as inscrições: sem ele, duas pessoas disputando a última vaga leriam
 * "tem vaga" ao mesmo tempo.
 */
class InscreverNoEventoPublico
{
    public function executar(
        Evento $evento,
        IdentidadeDoInscrito $identidade,
        string $nome,
        ?string $telefone,
        string $email,
        ?string $ip,
    ): EventoInscricao {
        $expiraEm = $this->prazoDePagamento($evento);

        $inscricao = DB::transaction(function () use ($evento, $identidade, $nome, $telefone, $email, $ip, $expiraEm): EventoInscricao {
            $bloqueado = Evento::query()->lockForUpdate()->findOrFail($evento->id);

            if (! $bloqueado->inscricoesPublicasAbertas()) {
                throw new InscricaoRecusada('As inscrições deste evento estão encerradas.');
            }

            $existente = $this->inscricaoAtiva($bloqueado, $identidade);

            if ($existente !== null) {
                throw new InscricaoRecusada('Você já tem uma inscrição neste evento.', $existente);
            }

            if (! $bloqueado->temVagaDisponivel()) {
                throw new InscricaoRecusada('As vagas deste evento acabaram.');
            }

            $cobrada = $bloqueado->cobraInscricao();

            return $bloqueado->inscricoes()->create([
                'membro_id' => $identidade->membroId,
                'nome_visitante' => $identidade->membroId === null ? $nome : null,
                'telefone_visitante' => $identidade->membroId === null ? $telefone : null,
                'data_inscricao' => now()->toDateString(),
                'valor_pago' => 0,
                'status' => $cobrada ? StatusInscricao::Pendente : StatusInscricao::Confirmada,
                'token' => Str::random(48),
                'email' => $email,
                'documento_hash' => $identidade->documentoHash,
                'consentimento_em' => now(),
                'consentimento_ip' => $ip,
                'pagamento_expira_em' => $cobrada ? $expiraEm : null,
            ]);

        });

        Mail::to($email)->queue(new InscricaoNoEvento($inscricao));

        return $inscricao;
    }

    private function inscricaoAtiva(Evento $evento, IdentidadeDoInscrito $identidade): ?EventoInscricao
    {
        return $evento->inscricoes()
            ->where('status', '!=', StatusInscricao::Cancelada->value)
            ->where(function (Builder $consulta) use ($identidade): void {
                $consulta->where('documento_hash', $identidade->documentoHash)
                    ->when($identidade->membroId !== null, fn (Builder $q) => $q->orWhere('membro_id', $identidade->membroId));
            })
            ->first();
    }

    /** O prazo nunca passa do último dia do evento. */
    private function prazoDePagamento(Evento $evento): CarbonImmutable
    {
        $prazo = CarbonImmutable::now()->addDays((int) config('services.mercadopago.prazo_pagamento_dias'));
        $fim = CarbonImmutable::parse($evento->data_fim)->endOfDay();

        return $prazo->lessThan($fim) ? $prazo : $fim;
    }
}
