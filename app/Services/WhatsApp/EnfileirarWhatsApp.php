<?php

namespace App\Services\WhatsApp;

use App\Jobs\EnviarWhatsApp;
use App\Models\Membro;
use App\Models\Visitante;
use App\Models\WhatsAppConexao;
use App\Models\WhatsAppMensagem;
use App\Support\TelefoneWhatsApp;
use Illuminate\Database\Eloquent\Model;

/** Porta unica de saida: campanha, lembrete e teste entram por aqui. */
class EnfileirarWhatsApp
{
    public function __construct(private readonly AgendaDeEnvio $agenda) {}

    /** Telefone que nao normaliza nao vira tentativa: devolve null para quem chamou. */
    public function enfileirar(
        WhatsAppConexao $conexao,
        ?string $telefone,
        string $texto,
        Membro|Visitante|null $pessoa = null,
        ?Model $origem = null,
    ): ?WhatsAppMensagem {
        $numero = TelefoneWhatsApp::normalizar($telefone);

        if ($numero === null) {
            return null;
        }

        $horario = $this->agenda->reservar($conexao);

        $mensagem = WhatsAppMensagem::create([
            'conexao_id' => $conexao->id,
            'membro_id' => $pessoa instanceof Membro ? $pessoa->id : null,
            'visitante_id' => $pessoa instanceof Visitante ? $pessoa->id : null,
            'telefone' => $numero,
            'texto' => $texto,
            'status' => 'pendente',
            'origem_type' => $origem?->getMorphClass(),
            'origem_id' => $origem?->getKey(),
            'agendada_para' => $horario,
        ]);

        EnviarWhatsApp::dispatch($mensagem->id)->delay($horario);

        return $mensagem;
    }
}
