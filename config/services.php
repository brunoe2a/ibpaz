<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Qualquer valor diferente de `producao` cai em teste: errar a variável nunca
    // pode cobrar dinheiro de verdade.
    'mercadopago' => [
        'ambiente' => env('MERCADOPAGO_AMBIENTE') === 'producao' ? 'producao' : 'teste',
        'access_token' => env('MERCADOPAGO_AMBIENTE') === 'producao'
            ? env('MERCADOPAGO_PRODUCAO_ACCESS_TOKEN')
            : env('MERCADOPAGO_TESTE_ACCESS_TOKEN'),
        'public_key' => env('MERCADOPAGO_AMBIENTE') === 'producao'
            ? env('MERCADOPAGO_PRODUCAO_PUBLIC_KEY')
            : env('MERCADOPAGO_TESTE_PUBLIC_KEY'),
        // Ligar se o teste real mostrar que a API de Orders recusa Pix sem CPF.
        'pix_exige_cpf' => (bool) env('MERCADOPAGO_PIX_EXIGE_CPF', false),
        'webhook_secret' => env('MERCADOPAGO_AMBIENTE') === 'producao'
            ? env('MERCADOPAGO_PRODUCAO_WEBHOOK_SECRET')
            : env('MERCADOPAGO_TESTE_WEBHOOK_SECRET'),
        'prazo_pagamento_dias' => env('MERCADOPAGO_PRAZO_PAGAMENTO_DIAS', 2),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
