<?php

use App\Http\Controllers\ComunicacaoController;
use App\Http\Controllers\ContribuicaoPublicaController;
use App\Http\Controllers\DescadastroController;
use App\Http\Controllers\GaleriaPublicaController;
use App\Http\Controllers\InscricaoEventoPublicaController;
use App\Http\Controllers\PreCadastroPublicoController;
use App\Http\Controllers\VisitantePublicoController;
use App\Http\Controllers\WebhookMercadoPagoController;
use App\Http\Controllers\WebhookWhatsAppController;
use App\Services\FotosDoAlbum;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas publicas
|--------------------------------------------------------------------------
|
| **Este e o unico arquivo de rotas do IBPaz que roda sem autenticacao.** Tudo
| aqui e alcancavel por qualquer pessoa na internet — pensar duas vezes antes
| de acrescentar rota neste arquivo, e nunca mover rota existente para ca sem
| revisar o que ela expoe.
|
| Continua valendo o grupo `web` (sessao, CSRF e os cabecalhos de seguranca do
| `CabecalhosDeSeguranca`), porque este arquivo e incluido pelo `web.php`.
|
| Os limitadores estao em FortifyServiceProvider::configureRateLimiting().
|
*/

Route::prefix('pre-cadastro')->name('pre-cadastro.')->group(function (): void {
    Route::get('/', [PreCadastroPublicoController::class, 'inicio'])->name('inicio');

    // A ordem escrita aqui e so estetica — quem garante que
    // `sem-cabecalhos-limite` envolve o `throttle:*` e a prioridade fixada em
    // `bootstrap/app.php` (`prependToPriorityList`). Ver o comentario de
    // `EsconderCabecalhosDeLimite` para o motivo.
    Route::post('identificar', [PreCadastroPublicoController::class, 'identificar'])
        ->middleware(['sem-cabecalhos-limite', 'throttle:pre-cadastro-identificacao'])
        ->name('identificar');

    Route::get('ficha', [PreCadastroPublicoController::class, 'ficha'])->name('ficha');

    Route::post('ficha', [PreCadastroPublicoController::class, 'enviar'])
        ->middleware('throttle:pre-cadastro-envio')
        ->name('enviar');

    Route::get('recibo', [PreCadastroPublicoController::class, 'recibo'])->name('recibo');
});

// QR Code da recepcao e do telao. Sem CPF e sem lugar no Google.
Route::middleware('noindex')->prefix('visitante')->name('visitante.')->group(function (): void {
    Route::get('/', [VisitantePublicoController::class, 'formulario'])->name('formulario');

    Route::post('/', [VisitantePublicoController::class, 'enviar'])
        ->middleware(['sem-cabecalhos-limite', 'throttle:visitante-envio'])
        ->name('enviar');

    Route::get('obrigado', [VisitantePublicoController::class, 'obrigado'])->name('obrigado');
});

// Link assinado no rodape do e-mail. O POST tambem vem do botao do leitor de e-mail,
// que nao tem token de CSRF.
Route::middleware(['noindex', 'signed', 'throttle:descadastro'])
    ->prefix('descadastro/{tipo}/{id}')
    ->name('descadastro.')
    ->whereIn('tipo', ['membro', 'visitante'])
    ->whereNumber('id')
    ->group(function (): void {
        Route::get('/', [DescadastroController::class, 'mostrar'])->name('mostrar');
        Route::post('/', [DescadastroController::class, 'confirmar'])->name('confirmar');
    });

// Imagem de e-mail e recado: precisa abrir fora do sistema, para sempre. O nome e um UUID.
Route::get('comunicacao/imagens/{nome}', [ComunicacaoController::class, 'imagem'])
    ->whereUuid('nome')
    ->withoutMiddleware(['web'])
    ->middleware('throttle:galeria')
    ->name('comunicacao.imagem');

// Link compartilhado pela igreja, sem lugar no Google: o preview no WhatsApp
// vem das metatags do servidor, e o `noindex` vale para todas as telas.
Route::middleware('noindex')->name('inscricao-evento.')->group(function (): void {
    Route::prefix('inscricoes/{evento:slug}')->group(function (): void {
        Route::get('/', [InscricaoEventoPublicaController::class, 'evento'])->name('evento');

        Route::post('identificar', [InscricaoEventoPublicaController::class, 'identificar'])
            ->middleware(['sem-cabecalhos-limite', 'throttle:evento-identificacao'])
            ->name('identificar');

        Route::get('dados', [InscricaoEventoPublicaController::class, 'dados'])->name('dados');

        Route::post('dados', [InscricaoEventoPublicaController::class, 'inscrever'])
            ->middleware('throttle:evento-inscricao')
            ->name('inscrever');
    });

    Route::get('inscricao/{token}', [InscricaoEventoPublicaController::class, 'acompanhar'])
        ->where('token', '[A-Za-z0-9]{48}')
        ->middleware('throttle:evento-acompanhamento')
        ->name('acompanhar');

    // Aceita token de cartão sem login: o teto por inscrição é o que impede usar
    // a tela para testar cartões roubados.
    Route::post('inscricao/{token}/pagar', [InscricaoEventoPublicaController::class, 'pagar'])
        ->where('token', '[A-Za-z0-9]{48}')
        ->middleware('throttle:evento-pagamento')
        ->name('pagar');
});

// QR do telao. Anonima por padrao, e cartao tem limitador proprio.
Route::middleware('noindex')->name('contribuicao.')->group(function (): void {
    Route::get('contribuir', [ContribuicaoPublicaController::class, 'formulario'])->name('formulario');

    Route::post('contribuir', [ContribuicaoPublicaController::class, 'iniciar'])
        ->middleware(['sem-cabecalhos-limite', 'throttle:contribuicao-inicio'])
        ->name('iniciar');

    Route::prefix('contribuicao/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->group(function (): void {
        Route::get('/', [ContribuicaoPublicaController::class, 'acompanhar'])
            ->middleware('throttle:evento-acompanhamento')
            ->name('acompanhar');

        Route::post('pagar', [ContribuicaoPublicaController::class, 'pagar'])
            ->middleware('throttle:contribuicao-pagamento')
            ->name('pagar');

        Route::get('recibo', [ContribuicaoPublicaController::class, 'recibo'])
            ->middleware('throttle:evento-acompanhamento')
            ->name('recibo');
    });
});

// Link que vai para o site da igreja. Mostra só álbum publicado e nunca quem está
// na foto. Sem lugar no Google, pelo mesmo motivo do link de inscrição.
Route::middleware('noindex')->prefix('galeria')->name('galeria.')->group(function (): void {
    Route::get('/', [GaleriaPublicaController::class, 'index'])->name('index');

    Route::get('{album:slug}', [GaleriaPublicaController::class, 'album'])->name('album');

    // Sem sessão: a página pede dezenas de miniaturas, e nenhuma precisa dela.
    Route::get('{slug}/fotos/{foto}/{tamanho}', [GaleriaPublicaController::class, 'foto'])
        ->whereNumber('foto')
        ->whereIn('tamanho', FotosDoAlbum::TAMANHOS)
        ->withoutMiddleware(['web'])
        ->middleware('throttle:galeria')
        ->name('foto');
});

// Sem sessão e sem CSRF: quem chama é a Evolution, com o token no cabeçalho.
Route::post('webhooks/whatsapp/{instancia}', WebhookWhatsAppController::class)
    ->where('instancia', '[A-Za-z0-9_-]+')
    ->withoutMiddleware(['web'])
    ->middleware('throttle:webhooks-whatsapp')
    ->name('webhooks.whatsapp');

// Sem sessão e sem CSRF: quem chama é o Mercado Pago. Sem throttle também, para
// um pico de vendas não virar 429 e atrasar a confirmação dos pagamentos.
Route::post('webhooks/mercadopago', WebhookMercadoPagoController::class)
    ->withoutMiddleware(['web'])
    ->name('webhooks.mercadopago');
