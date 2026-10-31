{{-- Sem o atributo `inertia`: o head manager do cliente removeria as tags na hidratação. --}}
<meta name="robots" content="noindex, nofollow">
<meta name="description" content="{{ $seo['descricao'] }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $seo['titulo'] }}">
<meta property="og:description" content="{{ $seo['descricao'] }}">
<meta property="og:url" content="{{ $seo['url'] }}">
<meta property="og:locale" content="pt_BR">
<meta property="og:image" content="{{ $seo['imagem'] ?? asset('marca/logo-colorida.png') }}">
<meta property="og:image:alt" content="{{ isset($seo['imagem']) ? $seo['titulo'] : 'Logo da Igreja Batista da Paz' }}">
<meta name="twitter:card" content="{{ isset($seo['imagem']) ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $seo['titulo'] }}">
<meta name="twitter:description" content="{{ $seo['descricao'] }}">
