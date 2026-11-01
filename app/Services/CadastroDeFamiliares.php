<?php

namespace App\Services;

use App\Enums\EstadoCivil;
use App\Enums\FormaEntrada;
use App\Enums\Sexo;
use App\Enums\StatusMembro;
use App\Models\Membro;
use App\Models\User;

/**
 * Cônjuge e filho maior informados na ficha viram fichas próprias.
 *
 * Antes de criar, procura a mesma pessoa na congregação: quem digitou o nome de
 * alguém que já é membro quer o vínculo, não uma ficha duplicada.
 */
class CadastroDeFamiliares
{
    public function __construct(private readonly GerenciarStatusDoMembro $status) {}

    /** Devolve o id da ficha do cônjuge, achada ou criada. */
    public function conjuge(Membro $membro, User $usuario): int
    {
        $nome = trim((string) $membro->conjuge_nome);

        $existente = Membro::query()
            ->where('congregacao_id', $membro->congregacao_id)
            ->where('nome', $nome)
            ->whereNull('conjuge_membro_id')
            ->whereKeyNot($membro->getKey())
            ->first();

        if ($existente instanceof Membro) {
            return $existente->id;
        }

        return $this->criar($usuario, [
            'congregacao_id' => $membro->congregacao_id,
            'nome' => $nome,
            'sexo' => match ($membro->sexo) {
                Sexo::Feminino => Sexo::Masculino,
                Sexo::Masculino => Sexo::Feminino,
                default => null,
            },
            'estado_civil' => EstadoCivil::Casado,
            'ocupacao_principal' => $membro->conjuge_profissao,
            'escolaridade' => $membro->conjuge_escolaridade,
            'data_casamento' => $membro->data_casamento,
            'conjuge_nome' => $membro->nome,
        ]);
    }

    /**
     * Devolve o id da ficha do filho, achada ou criada.
     *
     * @param  array{nome: string, data_nascimento?: string|null, cadastro: array{sexo?: string|null, celular?: string|null, email?: string|null}}  $filho
     */
    public function filho(Membro $membro, array $filho, User $usuario): int
    {
        $existente = Membro::query()
            ->where('congregacao_id', $membro->congregacao_id)
            ->where('nome', $filho['nome'])
            ->whereDate('data_nascimento', $filho['data_nascimento'] ?? '0001-01-01')
            ->first();

        if ($existente instanceof Membro) {
            return $existente->id;
        }

        $cadastro = $filho['cadastro'];
        $celular = preg_replace('/\D/', '', (string) ($cadastro['celular'] ?? ''));

        return $this->criar($usuario, [
            'congregacao_id' => $membro->congregacao_id,
            'nome' => $filho['nome'],
            'data_nascimento' => $filho['data_nascimento'] ?? null,
            'sexo' => $cadastro['sexo'] ?? null,
            'celular' => $celular === '' ? null : $celular,
            'email' => $cadastro['email'] ?? null,
            'nome_pai' => $membro->sexo === Sexo::Masculino ? $membro->nome : null,
            'nome_mae' => $membro->sexo === Sexo::Feminino ? $membro->nome : null,
        ]);
    }

    /** @param  array<string, mixed>  $dados */
    private function criar(User $usuario, array $dados): int
    {
        $familiar = new Membro($dados);
        $familiar->status = StatusMembro::Ativo;
        $familiar->forma_entrada = FormaEntrada::CadastroInicial;
        $familiar->save();

        $this->status->registrarEntrada($familiar, $usuario);

        return $familiar->id;
    }
}
