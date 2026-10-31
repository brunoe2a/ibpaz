<?php

namespace App\Services;

use App\Exceptions\FalhaAoMoverArquivo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Um lugar so para gravar e apagar arquivos enviados pelo sistema.
 *
 * Regras que valem para todo upload do IBPaz:
 * - o nome original do arquivo **nunca** vai para o disco (evita colisao e
 *   nomes maliciosos disfarcados de arquivo);
 * - tudo mora sob o prefixo `ibpaz/` — em producao o disco e o S3 e esse
 *   prefixo e o que isola a igreja dentro do bucket;
 * - trocar um arquivo apaga o anterior, para o storage nao virar depósito.
 */
class ArquivoDoSistema
{
    /** Grava e devolve o caminho relativo no disco. */
    public function guardar(UploadedFile $arquivo, string $pasta): ?string
    {
        $caminho = $arquivo->store($this->prefixo($pasta), $this->disco());

        return $caminho === false ? null : $caminho;
    }

    /** Apaga (silenciosamente, se ja nao existir). */
    public function apagar(?string $caminho): void
    {
        if ($caminho === null || $caminho === '') {
            return;
        }

        Storage::disk($this->disco())->delete($caminho);
    }

    /**
     * Substitui um arquivo: grava o novo e apaga o antigo.
     *
     * Se a gravacao falhar, o antigo continua onde estava — melhor um arquivo
     * desatualizado do que nenhum.
     */
    public function substituir(?UploadedFile $novo, ?string $anterior, string $pasta): ?string
    {
        if ($novo === null) {
            return $anterior;
        }

        $caminho = $this->guardar($novo, $pasta);

        if ($caminho === null) {
            return $anterior;
        }

        $this->apagar($anterior);

        return $caminho;
    }

    /**
     * Traz um arquivo de outro disco para o destino padrao do sistema.
     *
     * A foto de um pre-cadastro nasce no disco privado, onde so a tela de
     * aprovacao alcanca. Aprovada a ficha, ela passa a ser foto de membro e
     * muda de casa — em producao isso e local -> S3, entao a copia e por
     * conteudo, nao por `rename`.
     *
     * Devolve o caminho novo, ou null se nao havia nada valido para mover —
     * sem origem, origem inexistente ou conteudo vazio. Uma falha na
     * **escrita** do destino, ao contrario, nao devolve null: um arquivo
     * vazio de 0 bytes substituindo uma foto de verdade seria indistinguivel
     * de "nao havia nada para mover", entao lanca `FalhaAoMoverArquivo`.
     *
     * @throws FalhaAoMoverArquivo
     */
    public function mover(?string $origem, string $discoOrigem, string $pastaDestino): ?string
    {
        if ($origem === null || $origem === '') {
            return null;
        }

        $disco = Storage::disk($discoOrigem);

        if (! $disco->exists($origem)) {
            return null;
        }

        $conteudo = $disco->get($origem);

        // `''` e o retorno do driver local para um arquivo de 0 bytes — sem
        // esta checagem ele sobrevive ao `=== null` de cima, e a foto de
        // verdade acaba trocada por um arquivo vazio no passo seguinte.
        if ($conteudo === null || $conteudo === '') {
            return null;
        }

        $destino = $this->prefixo($pastaDestino).'/'.Str::random(40).'.'.pathinfo($origem, PATHINFO_EXTENSION);

        if (! Storage::disk($this->disco())->put($destino, $conteudo)) {
            throw new FalhaAoMoverArquivo($origem, $destino);
        }

        // A origem so pode sumir se a transacao que envolve esta chamada for
        // mesmo confirmada. Apagar na hora e arriscar: se algo depois daqui
        // (sincronizar filhos, salvar a proposta) lancar e a transacao
        // reverter, a proposta volta a pendente apontando para um caminho que
        // ja nao existe mais. Fora de uma transacao, o callback roda na hora.
        DB::afterCommit(fn () => $disco->delete($origem));

        return $destino;
    }

    /**
     * URL assinada e temporaria do arquivo, ou null.
     *
     * Nunca `Storage::url()`: o bucket e privado e o disco `local` so serve por
     * assinatura, entao a URL crua devolve 403 e a foto aparece quebrada.
     */
    public function url(?string $caminho): ?string
    {
        return $caminho === null || $caminho === ''
            ? null
            : Storage::temporaryUrl($caminho, now()->addHours(2));
    }

    private function disco(): string
    {
        return (string) config('filesystems.default');
    }

    private function prefixo(string $pasta): string
    {
        return trim((string) config('ibpaz.storage.prefixo'), '/').'/'.trim($pasta, '/');
    }
}
