<?php

namespace App\Services;

use App\Enums\OrigemVinculoFoto;
use App\Enums\StatusVinculoFoto;
use App\Models\AlbumFoto;
use App\Models\AlbumFotoMembro;
use App\Models\Membro;
use App\Models\MembroRosto;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Compara os rostos de uma foto com os membros que autorizaram o reconhecimento.
 *
 * O descritor é calculado no navegador de quem envia (`lib/galeria/rostos.ts`):
 * nenhuma foto sai para serviço de terceiros e o servidor não precisa de GPU.
 * Aqui só chegam números.
 *
 * Três regras sustentam o desenho, e nenhuma é opcional (LGPD, arts. 5º, II, 11,
 * 14 e 20):
 *
 * 1. **Só entra quem consentiu.** Sem `consentimento_facial_em` não há descritor
 *    guardado nem comparação. Menor depende da autorização do responsável,
 *    registrada pela secretaria.
 * 2. **Rosto de quem não foi reconhecido não é guardado.** O descritor recebido
 *    vive só nesta requisição; visitante e criança sem autorização não deixam
 *    rastro nenhum. Do reconhecido ficam a pessoa e a posição na foto.
 * 3. **A máquina sugere, gente confirma.** O vínculo nasce `Sugerido` e só vai
 *    para o portal do membro depois de revisado.
 */
class ReconhecimentoFacial
{
    /**
     * Distância euclidiana máxima entre dois descritores.
     *
     * A biblioteca recomenda 0,6, que aceita parente parecido. Foto errada no
     * portal de alguém custa mais do que uma sugestão a menos.
     */
    public const DISTANCIA_MAXIMA = 0.5;

    /**
     * Quanto o melhor candidato precisa estar à frente do segundo.
     *
     * Dois irmãos quase empatados não viram sugestão: se a máquina não sabe
     * quem é, ela não diz.
     */
    public const FOLGA_MINIMA = 0.05;

    public const TAMANHO_DO_DESCRITOR = 128;

    public function registrarConsentimento(Membro $membro, User $registradoPor): void
    {
        $membro->forceFill([
            'consentimento_facial_em' => now(),
            'consentimento_facial_por' => $registradoPor->id,
        ])->save();

        activity('membro')
            ->performedOn($membro)
            ->causedBy($registradoPor)
            ->log('Consentimento de reconhecimento facial registrado');
    }

    /**
     * Revogar apaga o que veio da biometria: o descritor e as marcações feitas
     * por ela, até as confirmadas. Marcação manual fica.
     */
    public function revogarConsentimento(Membro $membro, User $registradoPor): void
    {
        $membro->forceFill([
            'consentimento_facial_em' => null,
            'consentimento_facial_por' => null,
        ])->save();

        $this->apagarDadosBiometricos($membro);

        activity('membro')
            ->performedOn($membro)
            ->causedBy($registradoPor)
            ->log('Consentimento de reconhecimento facial revogado');
    }

    public function apagarDadosBiometricos(Membro $membro): void
    {
        $this->descartarRosto($membro);

        $membro->vinculosEmFotos()
            ->where('origem', OrigemVinculoFoto::Facial->value)
            ->delete();
    }

    /** O descritor vale para uma foto: trocou a foto da ficha, ele sai. */
    public function descartarRosto(Membro $membro): void
    {
        $membro->rosto()->delete();
    }

    /**
     * @param  list<float>  $descritor
     */
    public function guardarRosto(Membro $membro, array $descritor): void
    {
        MembroRosto::query()->updateOrCreate(
            ['membro_id' => $membro->id],
            ['descritor' => $descritor],
        );
    }

    /**
     * Compara os rostos com os membros da congregação do álbum e cria as
     * sugestões. Devolve quantas nasceram.
     *
     * @param  list<array{descritor: list<float>, caixa: array{x: float, y: float, largura: float, altura: float}}>  $rostos
     */
    public function analisar(AlbumFoto $foto, array $rostos): int
    {
        $candidatos = $this->candidatos($foto);

        // Quem já está na foto continua como está. Isso inclui os recusados: a
        // pessoa que alguém disse não estar ali não volta como sugestão.
        $jaMarcados = $foto->vinculos()->pluck('membro_id')->all();

        $criados = 0;

        foreach ($this->parear($rostos, $candidatos) as $par) {
            if (in_array($par['membro_id'], $jaMarcados, true)) {
                continue;
            }

            AlbumFotoMembro::query()->create([
                'album_foto_id' => $foto->id,
                'membro_id' => $par['membro_id'],
                'origem' => OrigemVinculoFoto::Facial,
                'status' => StatusVinculoFoto::Sugerido,
                'distancia' => round($par['distancia'], 4),
                'caixa' => $par['caixa'],
            ]);

            $criados++;
        }

        $foto->forceFill(['analisada_em' => now()])->save();

        return $criados;
    }

    /**
     * Quem pode ser sugerido numa foto desta congregação.
     *
     * Mesma congregação do álbum: o sistema não sugere para um operador da
     * Filial A o nome de alguém que ele não pode nem consultar.
     *
     * @return Builder<MembroRosto>
     */
    public function rostosComparaveis(int $congregacaoId): Builder
    {
        return MembroRosto::query()->whereIn(
            'membro_id',
            Membro::query()
                ->where('congregacao_id', $congregacaoId)
                ->whereNotNull('consentimento_facial_em')
                ->presentes()
                ->select('id'),
        );
    }

    /**
     * @return array<int, list<float>> descritor por id do membro
     */
    private function candidatos(AlbumFoto $foto): array
    {
        $rostos = $this->rostosComparaveis($foto->album->congregacao_id)->get();

        $candidatos = [];

        foreach ($rostos as $rosto) {
            $candidatos[$rosto->membro_id] = $rosto->descritor;
        }

        return $candidatos;
    }

    /**
     * Cada rosto aponta para uma pessoa e cada pessoa aparece uma vez por foto.
     * Se dois rostos apontam para o mesmo membro, fica o mais próximo.
     *
     * @param  list<array{descritor: list<float>, caixa: array{x: float, y: float, largura: float, altura: float}}>  $rostos
     * @param  array<int, list<float>>  $candidatos
     * @return list<array{membro_id: int, distancia: float, caixa: array{x: float, y: float, largura: float, altura: float}}>
     */
    private function parear(array $rostos, array $candidatos): array
    {
        $pares = [];

        foreach ($rostos as $rosto) {
            $melhor = $this->melhorCandidato($rosto['descritor'], $candidatos);

            if ($melhor !== null) {
                $pares[] = [...$melhor, 'caixa' => $rosto['caixa']];
            }
        }

        usort($pares, fn (array $a, array $b): int => $a['distancia'] <=> $b['distancia']);

        $porMembro = [];

        foreach ($pares as $par) {
            $porMembro[$par['membro_id']] ??= $par;
        }

        return array_values($porMembro);
    }

    /**
     * @param  list<float>  $descritor
     * @param  array<int, list<float>>  $candidatos
     * @return array{membro_id: int, distancia: float}|null
     */
    private function melhorCandidato(array $descritor, array $candidatos): ?array
    {
        $melhorId = null;
        $melhor = INF;
        $segundo = INF;

        foreach ($candidatos as $membroId => $candidato) {
            $distancia = $this->distancia($descritor, $candidato);

            if ($distancia < $melhor) {
                $segundo = $melhor;
                $melhor = $distancia;
                $melhorId = $membroId;
            } elseif ($distancia < $segundo) {
                $segundo = $distancia;
            }
        }

        if ($melhorId === null || $melhor > self::DISTANCIA_MAXIMA || $segundo - $melhor < self::FOLGA_MINIMA) {
            return null;
        }

        return ['membro_id' => $melhorId, 'distancia' => $melhor];
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    private function distancia(array $a, array $b): float
    {
        $soma = 0.0;

        foreach ($a as $indice => $valor) {
            $diferenca = $valor - $b[$indice];
            $soma += $diferenca * $diferenca;
        }

        return sqrt($soma);
    }
}
