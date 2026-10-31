<?php

namespace App\Services;

use App\Enums\FormaEntrada;
use App\Enums\StatusCandidato;
use App\Enums\StatusMembro;
use App\Exceptions\ConflitoDeCpf;
use App\Models\CandidatoBatismo;
use App\Models\Membro;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Batizar um candidato — e, se ele quiser, transformá-lo em membro.
 *
 * O ponto do módulo inteiro é **não redigitar**: a ficha de batismo já tem os
 * mesmos dados pessoais, profissionais e de família da ficha de membro, então o
 * membro nasce copiado dela, com o bloco de batismo preenchido com a própria
 * IBPaz.
 *
 * Quem respondeu "não" em "deseja se tornar membro" é batizado mesmo assim —
 * só não vira membro. O batismo é do candidato; a membresia é uma decisão dele.
 */
class RegistrarBatismo
{
    public function __construct(
        private readonly GerenciarStatusDoMembro $status,
        private readonly ConverterVisitanteEmMembro $conversao,
    ) {}

    public function registrar(
        CandidatoBatismo $candidato,
        string $local,
        Carbon $data,
        ?User $responsavel = null,
    ): ?Membro {
        return DB::transaction(function () use ($candidato, $local, $data, $responsavel): ?Membro {
            $candidato->batismo_local = $local;
            $candidato->batismo_data = $data;
            $candidato->status = StatusCandidato::Batizado;

            // Já está ligado a uma ficha de membro — ou porque a inscrição
            // partiu de um membro cadastrado, ou porque este batismo já foi
            // registrado antes. Nos dois casos, atualiza-se a ficha que existe:
            // criar outra duplicaria a pessoa, que é justamente o que o vínculo
            // veio evitar.
            if ($candidato->membro_id !== null) {
                $candidato->save();

                $membro = $candidato->membro;

                if ($membro instanceof Membro) {
                    $this->registrarBatismoNaFicha($membro, $candidato, $local, $data);
                }

                return $membro;
            }

            if (! $candidato->deseja_ser_membro) {
                $candidato->save();

                return null;
            }

            $membro = $this->criarMembro($candidato, $local, $data);

            $candidato->membro_id = $membro->getKey();
            $candidato->save();

            $this->status->registrarEntrada($membro, $responsavel);

            if ($candidato->visitante !== null) {
                $this->conversao->concluir($candidato->visitante, $membro);
            }

            return $membro;
        });
    }

    /**
     * Escreve o batismo na ficha de um membro que já existia.
     *
     * Só o bloco de batismo é tocado. O resto da ficha do membro é a fonte da
     * verdade — sobrescrevê-la com a cópia da candidatura desfaria correções
     * feitas no cadastro depois da inscrição.
     *
     * A `forma_entrada` também é preservada: quem entrou por transferência há
     * cinco anos e se batiza agora não passa a ter "batismo" como forma de
     * entrada — ele entrou por transferência, e isso é histórico.
     */
    private function registrarBatismoNaFicha(
        Membro $membro,
        CandidatoBatismo $candidato,
        string $local,
        Carbon $data,
    ): void {
        $membro->batismo_data = $data;
        $membro->batismo_igreja = 'Igreja Batista da Paz';
        $membro->batismo_cidade = $candidato->congregacao?->cidade;
        $membro->batismo_estado = $candidato->congregacao?->estado;

        if ($membro->forma_entrada === FormaEntrada::CadastroInicial) {
            $membro->forma_entrada = FormaEntrada::Batismo;
            $membro->data_recebimento ??= $data;
        }

        $membro->save();
    }

    private function criarMembro(CandidatoBatismo $candidato, string $local, Carbon $data): Membro
    {
        $membro = new Membro;

        // `cpf` faz parte de `camposComuns()` e a coluna em `membros` e
        // unique — sem esta checagem o `save()` la embaixo estouraria
        // QueryException. Um candidato cujo CPF ja pertence a outra ficha de
        // membro e um estado legitimo (ver comentario da migration da Task 2),
        // entao a saida e parar com um erro tratavel, nunca criar a segunda ficha.
        if ($candidato->cpf !== null) {
            $existente = Membro::withTrashed()->firstWhere('cpf', $candidato->cpf);

            if ($existente !== null) {
                throw new ConflitoDeCpf($candidato->cpf, $existente->id, $existente->nome);
            }
        }

        foreach (CandidatoBatismo::camposComuns() as $campo) {
            $membro->{$campo} = $candidato->{$campo};
        }

        $membro->congregacao_id = $candidato->congregacao_id;
        $membro->status = StatusMembro::Ativo;
        $membro->forma_entrada = FormaEntrada::Batismo;
        $membro->data_recebimento = $data;

        // O bloco "Batismo" da ficha de membro descreve este batismo.
        $membro->batismo_data = $data;
        $membro->batismo_igreja = 'Igreja Batista da Paz';
        $membro->batismo_cidade = $candidato->congregacao?->cidade;
        $membro->batismo_estado = $candidato->congregacao?->estado;

        // `batismo_local` é o lugar físico (rio, templo, piscina) — vai para as
        // observações porque a ficha de membro não tem campo equivalente.
        $membro->observacoes = trim("Batizado em {$local}.\n".(string) $membro->observacoes);

        $membro->save();

        foreach ($candidato->filhos as $filho) {
            $membro->filhos()->create([
                'nome' => $filho->nome,
                'data_nascimento' => $filho->data_nascimento,
            ]);
        }

        return $membro;
    }
}
