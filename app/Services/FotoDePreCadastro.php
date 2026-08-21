<?php

namespace App\Services;

use App\Services\AprovarPreCadastro as Aprovacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Recebe a foto enviada pelo link publico.
 *
 * Esta e a **unica porta de upload publica do sistema**, entao ela e tratada
 * como hostil por definicao. Tres camadas, em ordem de importancia crescente:
 *
 * 1. **Validacao do Form Request** (`image`, `mimes`, `max`) — barreira barata,
 *    filtra o engano honesto. Nao protege: extensao e Content-Type sao texto
 *    que quem envia escolhe.
 * 2. **Conferencia do conteudo real** com `getimagesize()`, que le os bytes e
 *    ignora o que o cliente declarou.
 * 3. **Re-encodificacao obrigatoria** — a que de fato protege. O arquivo e
 *    decodificado em pixels e um JPEG **novo** e escrito a partir deles. PHP
 *    disfarcado de JPEG, payload colado no fim, EXIF com script, chunk
 *    malformado: nada disso sobrevive a um decode/encode. O que vai para o
 *    disco foi gerado por este servidor, nao recebido dele.
 *
 * Alem disso: nome aleatorio (o nome enviado nunca toca o disco), extensao
 * sempre `.jpg`, e gravacao no **disco privado**, fora de `public/` e sem link
 * simbolico — a entrega e por rota autenticada, nunca por URL direta.
 */
class FotoDePreCadastro
{
    public const PASTA = 'ibpaz/pre-cadastros';

    /** Foto de ficha nao precisa de mais que isto. */
    private const LADO_MAXIMO = 800;

    private const QUALIDADE = 82;

    /** Devolve o caminho no disco privado, ou null se o arquivo nao for imagem. */
    public function guardar(UploadedFile $arquivo): ?string
    {
        $origem = $arquivo->getRealPath();

        if ($origem === false || ! is_readable($origem)) {
            return null;
        }

        // Le os bytes, nao o que o cliente disse que mandou.
        $dimensoes = @getimagesize($origem);

        if ($dimensoes === false) {
            return null;
        }

        $conteudo = file_get_contents($origem);

        if ($conteudo === false) {
            return null;
        }

        $imagem = @imagecreatefromstring($conteudo);

        if ($imagem === false) {
            return null;
        }

        $reduzida = $this->reduzir($imagem);
        imagedestroy($imagem);

        $jpeg = $this->paraJpeg($reduzida);
        imagedestroy($reduzida);

        if ($jpeg === null) {
            return null;
        }

        $caminho = self::PASTA.'/'.Str::random(40).'.jpg';

        return Storage::disk(Aprovacao::DISCO_PRIVADO)->put($caminho, $jpeg) ? $caminho : null;
    }

    public function apagar(?string $caminho): void
    {
        if ($caminho === null || $caminho === '') {
            return;
        }

        Storage::disk(Aprovacao::DISCO_PRIVADO)->delete($caminho);
    }

    private function reduzir(\GdImage $imagem): \GdImage
    {
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);
        $maior = max($largura, $altura);

        if ($maior <= self::LADO_MAXIMO) {
            // Mesmo sem redimensionar, a imagem passa pelo re-encode abaixo —
            // e ele que limpa o arquivo, nao o redimensionamento.
            return $imagem;
        }

        $escala = self::LADO_MAXIMO / $maior;
        $nova = imagescale($imagem, (int) round($largura * $escala), (int) round($altura * $escala));

        return $nova === false ? $imagem : $nova;
    }

    private function paraJpeg(\GdImage $imagem): ?string
    {
        ob_start();
        $sucesso = imagejpeg($imagem, null, self::QUALIDADE);
        $bytes = ob_get_clean();

        return $sucesso && is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}
