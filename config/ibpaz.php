<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Administrador inicial
    |--------------------------------------------------------------------------
    |
    | Usado pelo AdminSeeder para criar (ou reconciliar) a conta de
    | administrador no primeiro boot e a cada deploy. Se a senha vier vazia, o
    | seeder sorteia uma e a imprime no console uma unica vez.
    |
    */

    'admin' => [
        'nome' => env('ADMIN_NAME', 'Administrador IBPaz'),
        'email' => env('ADMIN_EMAIL', 'admin@ibpaz.local'),
        'senha' => env('ADMIN_PASSWORD', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Prefixo de todo arquivo enviado pelo sistema. Em producao o disco e o S3,
    | e este prefixo mantem o IBPaz isolado dentro do bucket.
    |
    */

    'storage' => [
        'prefixo' => 'ibpaz',
    ],

];
