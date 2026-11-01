<?php

namespace App\Services;

use App\Enums\StatusInscricao;
use App\Enums\StatusVinculoFoto;
use App\Models\AlbumFoto;
use App\Models\DepartamentoLider;
use App\Models\DepartamentoParticipante;
use App\Models\EscalaRefeicao;
use App\Models\Evento;
use App\Models\EventoEquipe;
use App\Models\EventoInscricao;
use App\Models\Membro;
use App\Models\Programacao;
use Illuminate\Database\Eloquent\Builder;

/**
 * O que o portal mostra: a vida de uma pessoa dentro da igreja, reunida do que
 * cada módulo já registra. Nada aqui é cadastrado à parte.
 *
 * Toda consulta parte da ficha recebida. O controller entrega sempre a ficha do
 * usuário logado, nunca um id vindo da tela, e é isso que segura o portal: não
 * existe parâmetro para trocar e olhar a vida de outra pessoa.
 */
class VidaDoMembro
{
    /**
     * Onde a pessoa serve hoje. Quem é líder e participante aparece uma vez, como líder.
     *
     * @return list<array{id: int, nome: string, papel: string, funcao: string|null, desde: string|null}>
     */
    public function departamentos(Membro $membro): array
    {
        $porDepartamento = [];

        $participacoes = DepartamentoParticipante::query()
            ->where('membro_id', $membro->id)
            ->ativos()
            ->with('departamento:id,nome')
            ->get();

        foreach ($participacoes as $participacao) {
            if ($participacao->departamento === null) {
                continue;
            }

            $porDepartamento[$participacao->departamento_id] = [
                'id' => $participacao->departamento_id,
                'nome' => $participacao->departamento->nome,
                'papel' => 'Participante',
                'funcao' => $participacao->funcao,
                'desde' => $participacao->data_entrada->format('Y-m-d'),
            ];
        }

        $liderancas = DepartamentoLider::query()
            ->where('membro_id', $membro->id)
            ->with('departamento:id,nome')
            ->get();

        foreach ($liderancas as $lideranca) {
            if ($lideranca->departamento === null) {
                continue;
            }

            $porDepartamento[$lideranca->departamento_id] = [
                'id' => $lideranca->departamento_id,
                'nome' => $lideranca->departamento->nome,
                'papel' => 'Líder',
                'funcao' => null,
                'desde' => $porDepartamento[$lideranca->departamento_id]['desde'] ?? null,
            ];
        }

        usort($porDepartamento, fn (array $a, array $b): int => strcmp($a['nome'], $b['nome']));

        return $porDepartamento;
    }

    /**
     * Eventos em que está inscrito ou trabalha numa equipe, do mais recente para trás.
     *
     * @return list<array<string, mixed>>
     */
    public function eventos(Membro $membro): array
    {
        $inscricoes = EventoInscricao::query()
            ->where('membro_id', $membro->id)
            ->where('status', '!=', StatusInscricao::Cancelada->value)
            ->with('evento:id,nome,data_inicio,data_fim,local')
            ->get();

        $equipes = EventoEquipe::query()
            ->whereHas('membros', fn (Builder $membros) => $membros->whereKey($membro->id))
            ->with('evento:id,nome,data_inicio,data_fim,local')
            ->get();

        $eventos = [];

        foreach ($inscricoes as $inscricao) {
            if ($inscricao->evento === null) {
                continue;
            }

            $eventos[$inscricao->evento_id] = [
                ...$this->dadosDoEvento($inscricao->evento),
                'status_rotulo' => $inscricao->status->rotulo(),
                'status_tom' => $inscricao->status->tom(),
                'url_inscricao' => $inscricao->token === null ? null : route('inscricao-evento.acompanhar', $inscricao->token),
                'equipes' => [],
            ];
        }

        foreach ($equipes as $equipe) {
            if ($equipe->evento === null) {
                continue;
            }

            $eventos[$equipe->evento_id] ??= [
                ...$this->dadosDoEvento($equipe->evento),
                'status_rotulo' => null,
                'status_tom' => null,
                'url_inscricao' => null,
                'equipes' => [],
            ];

            $eventos[$equipe->evento_id]['equipes'][] = $equipe->area;
        }

        usort($eventos, fn (array $a, array $b): int => strcmp($b['data_inicio'], $a['data_inicio']));

        return $eventos;
    }

    /**
     * Programações do calendário ligadas a um departamento ou evento da pessoa.
     *
     * @return list<array<string, mixed>>
     */
    public function compromissos(Membro $membro): array
    {
        $departamentos = array_column($this->departamentos($membro), 'id');
        $eventos = array_column($this->eventos($membro), 'id');

        $hoje = now('America/Cuiaba')->toDateString();

        $programacoes = Programacao::query()
            ->where(fn (Builder $data) => $data
                ->whereDate('data_inicio', '>=', $hoje)
                ->orWhereDate('data_fim', '>=', $hoje))
            ->where(fn (Builder $ligacao) => $ligacao
                ->whereIn('departamento_id', $departamentos)
                ->orWhereIn('evento_id', $eventos)
                ->orWhereHas('responsaveis', fn (Builder $escala) => $escala->where('membro_id', $membro->id)))
            ->with(['departamento:id,nome', 'evento:id,nome'])
            ->orderBy('data_inicio')
            ->limit(30)
            ->get();

        $lista = [];

        foreach ($programacoes as $programacao) {
            $lista[] = [
                'id' => $programacao->id,
                'titulo' => $programacao->tituloPara(null),
                'data_inicio' => $programacao->data_inicio->format('Y-m-d'),
                'data_fim' => $programacao->data_fim?->format('Y-m-d'),
                'hora_inicio' => $programacao->hora_inicio,
                'local' => $programacao->local,
                'origem' => $programacao->evento->nome ?? $programacao->departamento?->nome,
            ];
        }

        return $lista;
    }

    /**
     * Agenda pública da congregação nos próximos 30 dias.
     *
     * @return list<array<string, mixed>>
     */
    public function agenda(Membro $membro): array
    {
        $hoje = now('America/Cuiaba');

        $programacoes = Programacao::query()
            ->where('congregacao_id', $membro->congregacao_id)
            ->where('visibilidade', 'publica')
            ->noPeriodo($hoje->toDateString(), $hoje->copy()->addDays(30)->toDateString())
            ->orderBy('data_inicio')
            ->orderBy('hora_inicio')
            ->limit(40)
            ->get();

        return array_values($programacoes->map(fn (Programacao $programacao): array => [
            'id' => $programacao->id,
            'titulo' => $programacao->titulo,
            'data_inicio' => $programacao->data_inicio->format('Y-m-d'),
            'hora_inicio' => $programacao->hora_inicio,
            'local' => $programacao->local,
        ])->all());
    }

    /**
     * Próximas escalas da cozinha: como responsável, na equipe ou pelo departamento.
     *
     * @return list<array<string, mixed>>
     */
    public function escalas(Membro $membro): array
    {
        $departamentos = array_column($this->departamentos($membro), 'id');

        $escalas = EscalaRefeicao::query()
            ->whereDate('data', '>=', now()->toDateString())
            ->where(fn (Builder $ligacao) => $ligacao
                ->where('membro_responsavel_id', $membro->id)
                ->orWhereHas('equipe', fn (Builder $equipe) => $equipe->where('membro_id', $membro->id))
                ->orWhereIn('departamento_id', $departamentos))
            ->with(['departamento:id,nome', 'equipe' => fn ($equipe) => $equipe->where('membro_id', $membro->id)])
            ->orderBy('data')
            ->limit(20)
            ->get();

        $lista = [];

        foreach ($escalas as $escala) {
            $naEquipe = $escala->equipe->first();

            $lista[] = [
                'id' => $escala->id,
                'data' => $escala->data->format('Y-m-d'),
                'turno' => $escala->rotuloDoTurno(),
                'cardapio' => $escala->cardapio,
                'funcao' => match (true) {
                    $escala->membro_responsavel_id === $membro->id => 'Responsável',
                    $naEquipe !== null => $naEquipe->funcao ?? 'Equipe',
                    default => 'Departamento '.$escala->departamento?->nome,
                },
            ];
        }

        return $lista;
    }

    /**
     * Fotos em que a pessoa foi confirmada. Sugestão não revisada não aparece.
     *
     * @return array<string, mixed> página no formato do `paginate()`
     */
    public function fotos(Membro $membro): array
    {
        return AlbumFoto::query()
            ->whereHas('vinculos', fn (Builder $vinculos) => $vinculos
                ->where('membro_id', $membro->id)
                ->where('status', StatusVinculoFoto::Confirmado->value))
            ->with('album:id,titulo,data')
            ->latest('id')
            ->paginate(24, ['*'], 'fotos')
            ->withQueryString()
            ->through(fn (AlbumFoto $foto): array => [
                'id' => $foto->id,
                'album' => $foto->album?->titulo,
                'data' => $foto->album?->data?->format('Y-m-d'),
                'miniatura_url' => route('portal.fotos.arquivo', [$foto, 'miniatura']),
                'grande_url' => route('portal.fotos.arquivo', [$foto, 'grande']),
            ])
            ->toArray();
    }

    /**
     * @return array{id: int, nome: string, data_inicio: string, data_fim: string, local: string|null}
     */
    private function dadosDoEvento(Evento $evento): array
    {
        return [
            'id' => $evento->id,
            'nome' => $evento->nome,
            'data_inicio' => $evento->data_inicio->format('Y-m-d'),
            'data_fim' => $evento->data_fim->format('Y-m-d'),
            'local' => $evento->local,
        ];
    }
}
