<?php

/*
|--------------------------------------------------------------------------
| CORS da API do site
|--------------------------------------------------------------------------
|
| So a API publica de leitura (`api/*`) fala com outro dominio: o site
| institucional, hospedado fora deste servidor. Nenhuma outra rota do sistema
| e liberada para navegador de terceiros.
|
| `SITE_ORIGENS` lista os dominios permitidos separados por virgula. Vazio
| significa que nenhum navegador de outro dominio consegue ler a API.
|
*/

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('SITE_ORIGENS', ''))),
    )),

    // Padrao que nunca casa, de proposito. Com uma unica origem em
    // `allowed_origins`, a biblioteca de CORS devolve essa origem em toda
    // resposta, inclusive para quem pediu de outro dominio. Qualquer padrao
    // presente a obriga a conferir o `Origin` de cada requisicao e so
    // responder `Access-Control-Allow-Origin` para quem esta na lista.
    'allowed_origins_patterns' => ['/(*FAIL)/'],

    'allowed_headers' => ['Authorization', 'Accept', 'Content-Type'],

    'exposed_headers' => [],

    'max_age' => 600,

    'supports_credentials' => false,

];
