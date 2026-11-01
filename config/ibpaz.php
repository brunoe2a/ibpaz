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

    'pg' => [
        // Depois disso, so quem administra o modulo lanca o relatorio.
        'dias_para_lancar' => (int) env('IBPAZ_PG_DIAS_PARA_LANCAR', 15),
    ],

    'infantil' => [
        // Nesta idade o cadastro infantil e anonimizado.
        'idade_limite' => (int) env('IBPAZ_INFANTIL_IDADE_LIMITE', 18),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backup
    |--------------------------------------------------------------------------
    |
    | Liga o agendamento de `routes/console.php`. Fica desligado ate o disco de
    | destino estar configurado: sem ele, o resultado seria um e-mail de falha por
    | dia. Os detalhes do backup estao em `config/backup.php`.
    |
    */

    'backup' => [
        'ativo' => (bool) env('BACKUP_ATIVO', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Visitantes
    |--------------------------------------------------------------------------
    |
    | Os numeros so sugerem: quem decide e a pessoa da recepcao. A excecao e a
    | retencao, que anonimiza sozinha quem esta sem retorno alem do prazo (LGPD).
    |
    */

    'comunicacao' => [
        'emails_por_minuto' => (int) env('COMUNICACAO_EMAILS_POR_MINUTO', 30),
    ],

    /*
     * Ritmo do envio por WhatsApp. A Evolution usa protocolo nao oficial, e rajada
     * derruba o numero. Numeros do `antiban-guard` do `api-whatsapp`.
     */
    'whatsapp' => [
        'intervalo_min' => (int) env('WHATSAPP_INTERVALO_MIN', 30),
        'intervalo_max' => (int) env('WHATSAPP_INTERVALO_MAX', 90),
        'janela_inicio' => (int) env('WHATSAPP_JANELA_INICIO', 8),
        'janela_fim' => (int) env('WHATSAPP_JANELA_FIM', 20),
        'teto_diario' => (int) env('WHATSAPP_TETO_DIARIO', 300),
    ],

    'visitantes' => [
        'visitas_para_congregado' => 4,
        'dias_sem_contato' => 7,
        'dias_sem_retorno' => 90,
        'retencao_meses' => 24,
    ],

];
