# Marca da IBPaz

Regras do Manual de Marca aplicadas ao sistema. Os arquivos ficam em `public/marca/`.

## Arquivos

| Arquivo | Uso |
|---|---|
| `icone-colorida.png` | Símbolo no tema claro |
| `icone-branca.png` | Símbolo no tema escuro e sobre fundo azul |
| `logo-colorida.png` | Logo completo em PDFs, e-mail e compartilhamento |

## Cores

| Nome | Hex | Onde entra |
|---|---|---|
| Azul Profundo | `#10182a` | Texto no claro, fundo no escuro |
| Azul Noturno | `#192846` | Cartões no escuro, texto ativo do menu |
| Azul Celestial | `#1d79a6` | Cor primária no claro |
| Azul Serenidade | `#7fceea` | Cor primária no escuro |

Verde, amarelo e vermelho de status seguem os do design system.

## Regras do manual

- Logo com pelo menos 100 px de largura na tela e 25 mm no impresso.
- Área livre em volta igual à altura da letra P de PAZ.
- Proibido distorcer, trocar cores, aplicar sombra, rotacionar e usar sobre fundo poluído ou de
  baixo contraste.

No menu e no favicon entra só o símbolo, que não tem a assinatura do logo. Em menu recolhido e aba do
navegador ele fica menor que 100 px: é o limite do espaço, e por isso ali não entra o logo completo.

## Tipografia

A fonte oficial é a **Mundial**, que é comercial. O sistema segue com Inter e Inter Tight do design
system até a igreja fornecer a licença de uso em web. Nos PDFs segue DejaVu Sans.

## Onde cada arquivo entra no sistema

- Tela de login (computador): símbolo branco em `h-32` sobre o painel azul.
- Tela de login (celular): `logo-colorida.png` com 144 px de largura, sobre chip branco.
- E-mails do Laravel (redefinição de senha, verificação): `logo-colorida.png` com 140 px, por URL
  absoluta de `APP_URL`. Botão em Azul Celestial `#1d79a6`.
