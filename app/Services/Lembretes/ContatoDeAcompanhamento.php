<?php

namespace App\Services\Lembretes;

use App\Contracts\FonteDeLembretes;
use App\Models\GabineteAcompanhamento;
use App\Models\User;

/** So para quem acompanha. Sem nome, porque o aviso pode sair por e-mail. */
class ContatoDeAcompanhamento implements FonteDeLembretes
{
    public function tipo(): string
    {
        return 'gabinete_contato';
    }

    public function devidos(int $antecedenciaEmDias): iterable
    {
        $hoje = now('America/Cuiaba')->toDateString();

        $acompanhamentos = GabineteAcompanhamento::query()->where('status', 'ativo')->whereDate('proximo_contato_em', $hoje)->get();
        $autores = User::query()->whereIn('id', $acompanhamentos->pluck('autor_id'))->where('ativo', true)->get()->keyBy('id');

        foreach ($acompanhamentos as $acompanhamento) {
            $autor = $autores[$acompanhamento->autor_id] ?? null;

            if ($autor !== null) {
                yield new Lembrete($acompanhamento, $autor, 'Contato de acompanhamento', 'Você tem um contato de acompanhamento marcado para hoje.', route('gabinete.acompanhamentos.index'), $hoje);
            }
        }
    }
}
