<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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
