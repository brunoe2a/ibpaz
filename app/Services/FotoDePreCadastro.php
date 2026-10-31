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
 * 3. **Re-encodificacao obrigatoria** (`RecodificadorDeImagem`) — a que de fato
 *    protege. O que vai para o disco foi gerado por este servidor, nao recebido
 *    dele.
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

    public function __construct(
        private readonly RecodificadorDeImagem $recodificador = new RecodificadorDeImagem,
    ) {}

    /** Devolve o caminho no disco privado, ou null se o arquivo nao for imagem. */
    public function guardar(UploadedFile $arquivo): ?string
    {
        $foto = $this->recodificador->recodificar($arquivo->getRealPath(), self::LADO_MAXIMO, self::QUALIDADE);

        if ($foto === null) {
            return null;
        }

        $caminho = self::PASTA.'/'.Str::random(40).'.jpg';

        return Storage::disk(Aprovacao::DISCO_PRIVADO)->put($caminho, $foto['bytes']) ? $caminho : null;
    }

    public function apagar(?string $caminho): void
    {
        if ($caminho === null || $caminho === '') {
            return;
        }

        Storage::disk(Aprovacao::DISCO_PRIVADO)->delete($caminho);
    }
}
