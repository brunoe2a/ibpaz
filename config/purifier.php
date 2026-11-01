<?php

/*
 * Allowlist do texto rico (VueQuill). O HTML volta para e-mail e para o portal, entao
 * quem nao esta aqui nao entra, nao importa o que o editor mande. `data:` fica de fora
 * de proposito: imagem em base64 incharia o banco e o e-mail.
 */
return [
    'encoding' => 'UTF-8',
    'finalize' => true,
    'ignoreNonStrings' => false,
    'cachePath' => storage_path('app/purifier'),
    'cacheFileMode' => 0755,
    'settings' => [
        'default' => [
            'HTML.Doctype' => 'HTML 4.01 Transitional',
            'HTML.Allowed' => 'p[style],br,strong,b,em,i,u,s,span[style],h1[style],h2[style],h3[style],'
                .'ol,ul,li[style],blockquote,pre,a[href|target|rel],img[src|alt|width|height]',
            'CSS.AllowedProperties' => 'color,background-color,text-align,font-size',
            'URI.AllowedSchemes' => ['http' => true, 'https' => true, 'mailto' => true],
            'Attr.AllowedFrameTargets' => ['_blank'],
            'AutoFormat.RemoveEmpty' => false,
        ],
    ],
];
