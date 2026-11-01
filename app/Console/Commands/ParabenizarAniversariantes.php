<?php

namespace App\Console\Commands;

use App\Enums\StatusMembro;
use App\Mail\ParabensEmail;
use App\Models\Membro;
use App\Services\ConfiguracaoDeComunicacao;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Parabens por e-mail, desligado ate a igreja ligar na tela.
 *
 * O servidor roda em UTC: o dia aqui e sempre o de Cuiaba. Grava `parabens_enviados`
 * antes de enviar, porque parabens e cortesia: falhar uma vez e melhor que chegar dois.
 * Quem nao tem e-mail nao gera linha, ja que nada foi enviado.
 */
class ParabenizarAniversariantes extends Command
{
    protected $signature = 'ibpaz:parabenizar-aniversariantes';

    protected $description = 'Envia parabens por e-mail aos aniversariantes do dia';

    public function handle(ConfiguracaoDeComunicacao $configuracao): int
    {
        $parabens = $configuracao->parabens();

        if (! $parabens['ligado']) {
            return self::SUCCESS;
        }

        $hoje = now('America/Cuiaba');

        $membros = Membro::query()
            ->with('congregacao:id,nome')
            ->where('status', StatusMembro::Ativo)
            ->whereNull('email_optout_em')
            ->whereNotNull('email')
            ->aniversariantesDoMes((int) $hoje->month)
            ->get()
            ->filter(fn (Membro $membro): bool => $membro->data_nascimento !== null && $this->fazAnosHoje($membro->data_nascimento, $hoje));

        foreach ($membros as $membro) {
            $primeiraVez = DB::table('parabens_enviados')->insertOrIgnore([
                'membro_id' => $membro->id,
                'ano' => $hoje->year,
                'enviado_em' => now(),
            ]);

            if ($primeiraVez > 0) {
                Mail::to((string) $membro->email)->queue(
                    (new ParabensEmail($membro, $parabens['assunto'], $parabens['corpo']))->onQueue('comunicacao'),
                );
            }
        }

        return self::SUCCESS;
    }

    /** Quem nasceu em 29/02 comemora em 28/02 nos anos que nao sao bissextos. */
    private function fazAnosHoje(CarbonInterface $nascimento, CarbonInterface $hoje): bool
    {
        if ($nascimento->day === $hoje->day) {
            return true;
        }

        return $nascimento->month === 2 && $nascimento->day === 29
            && $hoje->month === 2 && $hoje->day === 28 && ! $hoje->isLeapYear();
    }
}
