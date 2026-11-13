# API do site institucional — desenho

Data: 2026-11-13. Origem: levantamento do site `https://ibpaz.kinghost.net/` (9 páginas) cruzado com
os módulos do ibpaz.

## Problema

O site da IBPAZ é uma SPA estática (`assets/app.js`). Hoje ele lê dois arquivos fixos,
`/assets/programacao-semanal.json` e `/assets/demonstracao.json` (217 eventos de demonstração), e o
resto do conteúdo (Quem Somos, liderança, ministérios, PGs, doações, banners) está escrito no HTML.
Quem atualiza o site precisa de alguém mexendo no código. O ibpaz já guarda boa parte desses dados e
passa a ser o gerenciador do site, entregando tudo por uma API de leitura.

O aviso do site fala em "integração com o CONECTA". Esse é o nome comercial provisório do sistema e
pode mudar, por isso nada no código usa esse nome.

## Decisões

1. **Só leitura, com token no header** (pedido do Bruno em 2026-11-13). Toda rota, menos
   `/imagens/{uuid}`, exige `Authorization: Bearer {token}`. Sem token ou com token inválido ou
   revogado: 401. Os tokens ficam na tabela `site_tokens` só como hash SHA-256, podem ser vários (para
   trocar sem derrubar o site) e são gerados e revogados no sistema. O token aparece uma vez, na hora
   em que é gerado. `/imagens/{uuid}` fica sem token porque `<img src>` não manda header; o nome
   UUID já é imprevisível. Como o site chama do navegador, a recomendação é que o PHP da hospedagem
   do site guarde o token e repasse as chamadas (proxy), para ele não ficar no JavaScript público.
   Continua valendo: só sai dado que já é público no site, CORS restrito às origens do site,
   `throttle` e nenhuma sessão ou cookie.
2. **Prefixo** `/api/site/v1`, em `routes/api.php`, fora do grupo `web` (sem sessão, CSRF e CSP).
3. **Chaves em pt-BR**, no padrão do sistema. O site troca o leitor dos JSON atuais por um
   adaptador. Respostas no envelope `{"data": ...}` dos API Resources.
4. **Congregação:** parâmetro opcional `congregacao` (id). Sem ele, vale a sede. Congregação
   inativa ou inexistente dá 404.
5. **Programação interna nunca sai** (resposta do Bruno em 2026-11-13). Nem como "Reservado".
   `visibilidade = interna` some da lista, e o detalhe responde 404.
6. **Contato dos PGs é da coordenação** (resposta do Bruno em 2026-11-13). A API não devolve
   telefone de líder.
7. **LGPD dos PGs:** o endereço do PG é a casa do anfitrião. Saem só `bairro` e `cidade`. Nunca
   `endereco`, `lat`, `lng` nem anfitrião. Líderes saem com primeiro e último nome.
8. **Imagens do site** (banners, liderança, ministérios, QR do PIX) são recodificadas para JPEG com
   nome UUID e servidas pelo backend em `/api/site/v1/imagens/{uuid}`, com cache imutável. O bucket
   continua privado.
9. **Cache HTTP** de 5 minutos (`private, max-age=300`; com token, a resposta não pode ficar em cache compartilhado). Sem cache no servidor: o volume é pequeno e
   evitar invalidação vale mais.
10. **Gestão no sistema:** módulo de permissão novo `site` com três telas (Configuração, Banners,
    Liderança). Os campos de vitrine dos ministérios ficam na tela do departamento, que já existe.

## Contrato

Todas as rotas são `GET` e aceitam `?congregacao={id}` quando a resposta depende da congregação.

| Rota | Fonte | Conteúdo |
|---|---|---|
| `/congregacoes` | `congregacoes` ativas | id, nome, tipo, cidade, estado |
| `/institucional` | `site_configuracoes` + `congregacoes` | contato, redes, Quem Somos, notas, doação, coordenação dos PGs |
| `/banners` | `site_banners` | slides ativos dentro da janela de datas, por ordem |
| `/lideranca` | `site_lideres` | nome, cargo, descrição, foto, Instagram |
| `/ministerios` | `departamentos` com `exibir_no_site` | vitrine e líderes com cargo |
| `/pequenos-grupos` | `pequenos_grupos` ativos + `pg_lideres` | grupos e contato da coordenação |
| `/programacao-semanal` | `programacao_series` ativas e públicas | grade semanal, quinzenal e mensal |
| `/agenda` | `programacoes` públicas | ocorrências entre `inicio` e `fim` (padrão hoje a +60 dias, teto 120) |
| `/agenda/{id}` | `programacoes` | detalhe de uma ocorrência pública |
| `/imagens/{uuid}` | disco padrão, `ibpaz/site/` | JPEG |

Os campos de cada resposta estão em `docs/api-site.md`, escrito na última task do plano.

### Regras de cálculo

- **Mensal agrupada:** séries mensais com o mesmo `titulo`, `dia_semana` e `hora_inicio` viram um
  item só, com `semanas_do_mes` ordenado e rótulo "1ª e 3ª sexta-feira". Uma série só: "3ª
  quinta-feira".
- **`inscricao_url`:** preenchida quando a ocorrência tem `evento_id`, o evento tem
  `inscricao_publica = true`, `slug` e `status->aceitaInscricoes()`. Aponta para a rota existente
  `inscricao-evento.evento`.
- **`contribuicao_online_url`:** só para a sede, porque o link anônimo de `/contribuir` cai na sede.
- **Horário:** datas e horas das programações já estão no horário de Cuiabá. `inicio` e `fim` saem em
  ISO 8601 com `-04:00`.

## Fora deste plano

- Imagem na programação e na série (cartaz do DEJOCA). Mexe no formulário do calendário e da agenda.
- Álbuns da galeria em JSON. A galeria pública já existe em `/galeria` e o site pode linkar.
- Tradução do conteúdo. Continua com o `api-traducao.php` do site.
