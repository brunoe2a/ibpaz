<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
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
     * Devolve o caminho novo, ou null se a origem nao existir. O original so e
     * apagado depois da copia dar certo.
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

        if ($conteudo === null) {
            return null;
        }

        $destino = $this->prefixo($pastaDestino).'/'.Str::random(40).'.'.pathinfo($origem, PATHINFO_EXTENSION);

        if (! Storage::disk($this->disco())->put($destino, $conteudo)) {
            return null;
        }

        $disco->delete($origem);

        return $destino;
    }

    /** URL publica do arquivo, ou null. */
    public function url(?string $caminho): ?string
    {
        return $caminho === null || $caminho === '' ? null : Storage::url($caminho);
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
