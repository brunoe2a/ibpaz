@props(['url'])
{{--
    Cabeçalho dos e-mails em Markdown. O logo completo (logo-colorida.png) tem
    fundo branco e entra com 140 px de largura, acima dos 100 px que o manual
    de marca exige. A URL é absoluta, a partir de APP_URL: e-mail não resolve
    caminho relativo. O texto do slot vira o `alt`, para quando o cliente de
    e-mail bloquear imagens.
--}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('marca/logo-colorida.png') }}" class="logo" width="140" alt="Igreja Batista da Paz">
</a>
</td>
</tr>
