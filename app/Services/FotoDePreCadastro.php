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

    /**
     * Teto de pixels (largura x altura) aceito antes de decodificar.
     *
     * Bomba de descompressao: um JPEG de poucos KB pode declarar dimensoes
     * gigantescas no cabecalho, e o `imagecreatefromstring()` aloca memoria
     * proporcional a largura x altura so para montar o buffer de decode —
     * antes de `reduzir()` sequer entrar em acao. Com o `memory_limit` de
     * 256M do container (`docker/php.ini`), isso e uma fatal **incapturavel**:
     * o visitante do link publico perde a ficha inteira que acabou de
     * preencher, sem mensagem nenhuma. 25 megapixels cobre a foto padrao de
     * qualquer celular atual com folga sob o limite de memoria (o modo
     * especial de 48MP de um iPhone recente fica de fora de proposito — nao
     * e o caso comum de uma foto de ficha).
     */
    private const PIXELS_MAXIMOS = 25_000_000;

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

        if ($dimensoes[0] * $dimensoes[1] > self::PIXELS_MAXIMOS) {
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

    /**
     * Nunca devolve o proprio `$imagem` recebido — sempre um `GdImage` novo,
     * mesmo quando a imagem ja cabe em `LADO_MAXIMO` e nao ha nada para
     * reduzir.
     *
     * Ate esta versao, o ramo "sem reducao" devolvia o mesmo objeto que
     * `guardar()` tinha acabado de receber, e `guardar()` chama
     * `imagedestroy()` nos dois — em `$imagem` e depois em `$reduzida` — o
     * que, quando os dois sao o mesmo handle, e um destroy duplicado do
     * mesmo recurso GD (inofensivo no PHP 8, onde `imagedestroy()` e um
     * no-op, mas lia como use-after-free/double-free para quem for mexer
     * aqui sem saber disso). Copiar sempre para uma tela nova torna a posse
     * de cada `GdImage` inequivoca: quem chama pode destruir `$imagem` e o
     * retorno desta funcao sem se preocupar se sao o mesmo recurso.
     */
    private function reduzir(\GdImage $imagem): \GdImage
    {
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);
        $maior = max($largura, $altura);

        if ($maior <= self::LADO_MAXIMO) {
            return $this->copiar($imagem, $largura, $altura);
        }

        $escala = self::LADO_MAXIMO / $maior;
        $larguraNova = (int) round($largura * $escala);
        $alturaNova = (int) round($altura * $escala);
        $nova = imagescale($imagem, $larguraNova, $alturaNova);

        return $nova === false ? $this->copiar($imagem, $larguraNova, $alturaNova) : $nova;
    }

    private function copiar(\GdImage $imagem, int $largura, int $altura): \GdImage
    {
        // `max(1, ...)` e defensivo, nao so para o PHPStan (que exige
        // int positivo em imagecreatetruecolor): um arredondamento de
        // escala degenerado nunca deveria zerar uma dimensao, mas se
        // zerasse, imagecreatetruecolor(0, ...) e um erro fatal — melhor
        // uma tela de 1x1 do que derrubar o processo.
        $largura = max(1, $largura);
        $altura = max(1, $altura);

        $copia = imagecreatetruecolor($largura, $altura);
        imagecopyresampled($copia, $imagem, 0, 0, 0, 0, $largura, $altura, imagesx($imagem), imagesy($imagem));

        return $copia;
    }

    private function paraJpeg(\GdImage $imagem): ?string
    {
        ob_start();
        $sucesso = imagejpeg($imagem, null, self::QUALIDADE);
        $bytes = ob_get_clean();

        return $sucesso && is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}
