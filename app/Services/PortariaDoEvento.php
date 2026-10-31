<?php

namespace App\Services;

use App\Enums\StatusEvento;
use App\Enums\StatusInscricao;
use App\Models\Evento;
use App\Models\EventoInscricao;
use App\Models\EventoPresenca;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Decide o verde, o amarelo e o vermelho da portaria e registra a entrada.
 *
 * A entrada grava na própria lista de presença do dia: uma tabela de check-in à
 * parte daria duas contagens para divergir. Evento de vários dias aceita uma
 * entrada por dia.
 *
 * @phpstan-type Resultado array{veredito: string, titulo: string, detalhe: string|null, nome: string|null, tipo: string|null}
 */
class PortariaDoEvento
{
    /** O servidor roda em UTC, e às 20h de Cuiabá já seria "amanhã". */
    private const FUSO = 'America/Cuiaba';

    public function __construct(
        private readonly CredencialDoEvento $credencial,
    ) {}

    /**
     * @return Resultado
     */
    public function lerCodigo(Evento $evento, string $lido, User $operador): array
    {
        $inscricaoId = $this->credencial->conferir($lido, $evento->id);

        if ($inscricaoId === null) {
            return $this->codigoRecusado($evento, $lido);
        }

        $inscricao = $evento->inscricoes()->with('membro:id,nome')->find($inscricaoId);

        if ($inscricao === null) {
            return $this->resultado('recusado', 'Inscrição não encontrada', 'A inscrição deste QR não existe mais. Procure pelo nome.');
        }

        return $this->registrarEntrada($evento, $inscricao, $operador, 'qr');
    }

    /**
     * A busca passa pelas mesmas regras do QR: quem foi cancelado continua
     * cancelado, tenha mostrado o código ou dito o nome na porta.
     *
     * @return Resultado
     */
    public function registrarEntrada(Evento $evento, EventoInscricao $inscricao, User $operador, string $origem): array
    {
        $recusa = $this->impedimento($evento, $inscricao);

        if ($recusa !== null) {
            return $this->resultado('recusado', $recusa[0], $recusa[1], $inscricao);
        }

        return DB::transaction(function () use ($evento, $inscricao, $operador, $origem): array {
            // Dois leitores na mesma porta: a trava faz o segundo enxergar a
            // entrada do primeiro em vez de registrar de novo.
            EventoInscricao::query()->lockForUpdate()->find($inscricao->id);

            $hoje = $this->hoje();

            $presenca = EventoPresenca::query()
                ->where('evento_id', $evento->id)
                ->where('evento_inscricao_id', $inscricao->id)
                ->whereDate('data', $hoje)
                ->first();

            if ($presenca?->entrada_em !== null) {
                $hora = $presenca->entrada_em->setTimezone(self::FUSO)->format('H:i');
                $quem = User::query()->whereKey($presenca->entrada_por)->value('name');

                return $this->resultado(
                    'atencao',
                    'Credencial já utilizada',
                    "Entrada registrada hoje às {$hora}".($quem === null ? '.' : ", por {$quem}."),
                    $inscricao,
                );
            }

            EventoPresenca::query()->updateOrCreate(
                ['id' => $presenca?->id],
                [
                    'evento_id' => $evento->id,
                    'evento_inscricao_id' => $inscricao->id,
                    'data' => $hoje,
                    'presente' => true,
                    'entrada_em' => now(),
                    'entrada_por' => $operador->id,
                    'entrada_origem' => $origem,
                ],
            );

            return $this->resultado('liberado', 'Entrada liberada', null, $inscricao);
        });
    }

    /**
     * @return array{confirmados: int, entraram: int, faltam: int}
     */
    public function contagem(Evento $evento): array
    {
        $confirmados = $evento->inscricoes()->where('status', StatusInscricao::Confirmada->value)->count();

        $entraram = EventoPresenca::query()
            ->where('evento_id', $evento->id)
            ->whereDate('data', $this->hoje())
            ->whereNotNull('entrada_em')
            ->count();

        return ['confirmados' => $confirmados, 'entraram' => $entraram, 'faltam' => max(0, $confirmados - $entraram)];
    }

    /**
     * @return list<array{nome: string, hora: string}>
     */
    public function ultimasEntradas(Evento $evento): array
    {
        $entradas = EventoPresenca::query()
            ->where('evento_id', $evento->id)
            ->whereDate('data', $this->hoje())
            ->whereNotNull('entrada_em')
            ->with('inscricao.membro:id,nome')
            ->latest('entrada_em')
            ->limit(8)
            ->get();

        $lista = [];

        foreach ($entradas as $entrada) {
            $lista[] = [
                'nome' => $entrada->nome(),
                'hora' => $entrada->entrada_em?->setTimezone(self::FUSO)->format('H:i') ?? '',
            ];
        }

        return $lista;
    }

    public function hoje(): string
    {
        return now(self::FUSO)->toDateString();
    }

    /**
     * @return array{0: string, 1: string|null}|null
     */
    private function impedimento(Evento $evento, EventoInscricao $inscricao): ?array
    {
        if ($evento->status === StatusEvento::Cancelado) {
            return ['Evento cancelado', null];
        }

        $hoje = $this->hoje();

        if ($hoje < $evento->data_inicio->format('Y-m-d') || $hoje > $evento->data_fim->format('Y-m-d')) {
            return ['Fora da data do evento', 'A entrada só pode ser registrada de '.$evento->data_inicio->format('d/m/Y').' a '.$evento->data_fim->format('d/m/Y').'.'];
        }

        return match ($inscricao->status) {
            StatusInscricao::Confirmada => null,
            StatusInscricao::Cancelada => ['Inscrição cancelada', 'Oriente a pessoa a procurar a secretaria.'],
            StatusInscricao::Pendente => ['Inscrição pendente', 'Só inscrição confirmada dá direito de entrada.'],
        };
    }

    /**
     * @return Resultado
     */
    private function codigoRecusado(Evento $evento, string $lido): array
    {
        $outroEvento = $this->credencial->eventoDoCodigo($lido);

        if ($outroEvento === null || $outroEvento === $evento->id) {
            return $this->resultado('recusado', 'QR inválido', 'O código não foi emitido por este sistema ou está danificado. Procure pelo nome.');
        }

        return $this->resultado('recusado', 'Credencial de outro evento', 'Peça à pessoa o QR deste evento ou procure pelo nome.');
    }

    /**
     * @return Resultado
     */
    private function resultado(string $veredito, string $titulo, ?string $detalhe = null, ?EventoInscricao $inscricao = null): array
    {
        return [
            'veredito' => $veredito,
            'titulo' => $titulo,
            'detalhe' => $detalhe,
            'nome' => $inscricao?->nome(),
            'tipo' => $inscricao === null ? null : ($inscricao->membro_id === null ? 'Visitante' : 'Membro'),
        ];
    }
}
