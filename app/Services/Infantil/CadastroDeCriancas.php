<?php

namespace App\Services\Infantil;

use App\Models\Crianca;
use App\Models\CriancaResponsavel;
use App\Models\Membro;
use App\Models\MembroFilho;
use App\Models\User;
use App\Notifications\AvisoDoSistema;
use App\Services\ArquivoDoSistema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CadastroDeCriancas
{
    public function __construct(private readonly ArquivoDoSistema $arquivos) {}

    /**
     * Copia da ficha. `membro_filhos` segue como esta, e quem ja tem cadastro nao duplica.
     * Sem nascimento ou com 18 anos fica de fora: nao ha como salvar nem sala para sugerir.
     */
    public function trazerFilhos(Membro $membro): int
    {
        $limite = (int) config('ibpaz.infantil.idade_limite', 18);
        $hoje = now('America/Cuiaba')->toDateString();
        $criadas = 0;

        DB::transaction(function () use ($membro, $limite, $hoje, &$criadas): void {
            foreach ($membro->filhos()->get() as $filho) {
                /** @var MembroFilho $filho */
                if ($filho->data_nascimento === null || (int) $filho->data_nascimento->diffInYears($hoje) >= $limite) {
                    continue;
                }

                $crianca = Crianca::query()
                    ->where('congregacao_id', $membro->congregacao_id)
                    ->where('nome', $filho->nome)
                    ->whereDate('data_nascimento', $filho->data_nascimento->toDateString())
                    ->first();

                if ($crianca === null) {
                    $crianca = Crianca::create([
                        'congregacao_id' => $membro->congregacao_id,
                        'nome' => $filho->nome,
                        'data_nascimento' => $filho->data_nascimento->toDateString(),
                    ]);
                    $criadas++;
                }

                $this->vincular($crianca, $membro->id, ! $crianca->responsaveis()->where('principal', true)->exists());

                if ($membro->conjuge_membro_id !== null) {
                    $this->vincular($crianca, $membro->conjuge_membro_id, false);
                }
            }
        });

        return $criadas;
    }

    /** Fim do cadastro infantil. Os numeros ficam, porque o check-in continua. */
    public function anonimizar(Crianca $crianca): void
    {
        $this->arquivos->apagar($crianca->foto);

        DB::transaction(function () use ($crianca): void {
            $crianca->responsaveis()->delete();

            $crianca->forceFill([
                'nome' => 'Criança anonimizada',
                'data_nascimento' => null,
                'sexo' => null,
                'foto' => null,
                'alergias' => null,
                'medicamentos' => null,
                'necessidades_especiais' => null,
                'observacoes' => null,
                'autoriza_imagem' => false,
            ])->save();

            $crianca->delete();
        });
    }

    /**
     * Responsavel anonimizado sai do cadastro. Se ninguem sobrou, alguem precisa saber.
     *
     * @param  'membro_id'|'visitante_id'  $coluna
     */
    public static function aposAnonimizarResponsavel(string $coluna, int $id): void
    {
        $criancas = DB::table('crianca_responsaveis')->where($coluna, $id)->pluck('crianca_id');

        DB::table('crianca_responsaveis')->where($coluna, $id)->delete();

        $sozinhas = Crianca::query()->whereIn('id', $criancas)->whereDoesntHave('responsaveis')->get();

        if ($sozinhas->isEmpty()) {
            return;
        }

        Notification::send(
            User::permission('infantil.editar')->where('ativo', true)->get(),
            new AvisoDoSistema(
                'Criança sem responsável',
                $sozinhas->count().' cadastro(s) do Kids ficaram sem responsável. Regularize antes do próximo check-in.',
                route('infantil.criancas.index', ['filtro' => 'sem-responsavel']),
            ),
        );
    }

    private function vincular(Crianca $crianca, int $membroId, bool $principal): void
    {
        CriancaResponsavel::query()->firstOrCreate(
            ['crianca_id' => $crianca->id, 'membro_id' => $membroId],
            ['principal' => $principal, 'pode_retirar' => true, 'parentesco' => 'Pai ou mãe'],
        );
    }
}
