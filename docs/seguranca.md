# Relatório de segurança e LGPD

Auditoria White Hat do Sistema IBPaz — varredura estática (SAST) sobre todo o código, revisão
manual de autorização rota a rota e testes de regressão para o que foi encontrado.

**Data:** agosto de 2026 · **Escopo:** aplicação Laravel + Vue, deploy Docker/EasyPanel.

---

## Resumo

| | |
|---|---|
| Achados de severidade **alta** | 2 — corrigidos |
| Achados de severidade **média** | 3 — corrigidos |
| Achados de severidade **baixa** / observações | 4 — corrigidos ou aceitos com justificativa |
| Testes de regressão criados | 41 (`tests/Feature/Seguranca/`) |

Nenhum achado em aberto.

---

## Achados

### A-01 · Alta · IDOR na escolha da congregação

**O que era.** Os Form Requests validavam `congregacao_id` com `exists:congregacoes,id`. Isso
prova que a congregação existe — **não** que o usuário pode escrever nela. Um usuário da filial
podia cadastrar membro na sede trocando o campo no formulário.

**Correção.** Regra `App\Rules\CongregacaoPermitida`, aplicada em todo Form Request que aceita
`congregacao_id`. Quem tem vínculo só passa a própria congregação; quem não tem passa qualquer
uma ativa.

**Regressão.** `tests/Feature/Seguranca/IsolamentoEntreCongregacoesTest.php`.

---

### A-02 · Alta · Associação entre congregações diferentes

**O que era.** `exists:membros,id` prova que o membro existe, não que ele é da mesma congregação
do registro sendo criado. Dava para colocar um membro da sede na escala de cozinha de uma
filial — e, a partir daí, ler o nome dele em telas onde ele não deveria aparecer.

**Correção.** Regra `App\Rules\PertenceAMesmaCongregacao`, aplicada em toda chave estrangeira que
atravessa entidades (membro em escala, membro em departamento, membro em inscrição, setor em
chamado).

**Regressão.** Mesmo arquivo de teste, um caso por módulo.

---

### A-03 · Média · Ausência de cabeçalhos de segurança

**O que era.** Nenhum `Content-Security-Policy`, `X-Frame-Options`, `Strict-Transport-Security`
ou `X-Content-Type-Options`. Um XSS que passasse ficaria sem contenção, e a aplicação podia ser
embutida em iframe (clickjacking).

**Correção.** Middleware `App\Http\Middleware\CabecalhosDeSeguranca`, no grupo `web`:

| Cabeçalho | Valor |
|---|---|
| `Content-Security-Policy` | `default-src 'self'`; `script-src 'self' 'nonce-<por requisição>'`; `style-src 'self' 'unsafe-inline'`; `img-src 'self' data: blob: https:`; `object-src 'none'`; `base-uri 'self'`; `form-action 'self'`; `frame-ancestors 'none'` |
| `X-Frame-Options` | `DENY` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | câmera, microfone e geolocalização desligados |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` — só sobre HTTPS |

**Decisões que valem registro:**

- **Script só com nonce.** Sem `unsafe-inline` e sem `unsafe-eval` — um script injetado não
  roda. O único inline da aplicação (detecção de tema no `app.blade.php`) recebe o nonce da
  requisição; o Vite marca os dele automaticamente.
- **`style-src` com `unsafe-inline`, de propósito.** O Vue aplica `:style` em componentes (cor
  do evento no calendário, altura do gráfico). Como a diretiva não tem nonce, o `unsafe-inline`
  continua valendo — e o risco de injeção via CSS é muito menor que o de script.
- **A CSP é publicada sempre**, inclusive em desenvolvimento: quando o Vite está servindo os
  assets, a origem do dev server entra na política (e `ws:` em `connect-src`, para o HMR). A
  primeira versão **desligava** a CSP nesse caso — e bastou um `npm run dev` mal encerrado
  deixando `public/hot` para trás para os testes de CSP passarem a conferir uma resposta sem
  cabeçalho nenhum: verdes, sem verificar nada. Corrigido, com teste de regressão
  (`test_csp_continua_valendo_com_o_vite_em_modo_dev`).

**Regressão.** `tests/Feature/Seguranca/CabecalhosDeSegurancaTest.php` — inclusive um teste que
confere se o nonce da CSP é o mesmo do script inline. Sem essa checagem, uma mudança no blade
quebraria a tela em produção sem quebrar teste nenhum.

> [!warning] A CSP não aceita endereço IPv6 literal
> O Vite escuta em `[::1]` por padrão e grava essa origem no `public/hot`. A gramática de
> `host-source` do CSP não prevê IPv6 literal: a origem entra na política e o browser não
> consegue casar — todo asset do dev server é bloqueado, com uma mensagem de erro que exibe
> exatamente a origem "permitida". Por isso o `vite.config.ts` fixa `server.host = '127.0.0.1'`.

**Uma dependência externa removida no caminho:** `Welcome.vue`, do starter kit, carregava a
fonte Inter de `https://rsms.me`. Era a única coisa da aplicação que dependia de um domínio de
terceiros — e seria bloqueada em produção também. O sistema já empacota a Instrument Sans
localmente.

---

### A-04 · Média · Falta de limite nas rotas caras

**O que era.** Só o login tinha rate limit (Fortify, 5/min). Os relatórios em PDF montam o
documento inteiro na memória; um F5 preso derrubaria o container.

**Correção.** Dois limitadores em `FortifyServiceProvider`:

- `throttle:escrita` — 120/min por usuário, no módulo inteiro. Teto alto de propósito: a
  secretaria cadastrando uma turma dispara muitos POSTs seguidos e não pode esbarrar no limite.
  Serve contra script, não contra gente trabalhando.
- `throttle:relatorios` — 30/min, no grupo de relatórios.

---

### A-05 · Média · Direito de exclusão da LGPD sem caminho

**O que era.** Não havia como atender o art. 18, VI. Apagar a linha do banco levaria junto a
estatística da igreja; não apagar deixaria a igreja em falta com o titular.

**Correção.** Comando `php artisan ibpaz:anonimizar-membro {id}`:

- **sai** tudo que identifica — **CPF**, nome, contatos, endereço, cidade/estado, filiação,
  cônjuge, filhos, foto (do S3 também), preferências, observações e os motivos escritos à mão
  no histórico de status;
- **fica** o que a igreja conta — congregação, forma de entrada, datas de batismo e recebimento;
- a ficha vira `Membro anonimizado #id`, status `desligado`, e é arquivada (soft delete);
- o pedido do titular fica registrado no Activity Log — mas o `save()` que faz a troca em si
  roda dentro de `activity()->withoutLogging(...)`: sem isso, o próprio Spatie (que loga todo
  campo *fillable* alterado) gravaria o CPF e os demais dados **de volta**, como valor antigo,
  numa tabela sem limpeza automática agendada — achado crítico da revisão final, que valia tanto
  para `cpf` quanto para o resto do payload que o comando já apagava antes dela;
- varre e escurece (mesmo critério: payload pessoal sai, controle fica) qualquer `pre_cadastros`
  ligado ao titular, por `membro_id` e por CPF — inclusive uma proposta ainda pendente, que sai
  da fila como recusada para não poder virar uma ficha nova por engano;
- tudo numa transação, com confirmação obrigatória (`--force` para automação).

**Regressão.** `tests/Feature/Seguranca/AnonimizarMembroTest.php` (14 casos) — inclusive a
fronteira entre "o que identifica" e "o que a igreja conta", a varredura de `pre_cadastros`
ligados ao titular por `membro_id` e por CPF (achado da revisão final: a proposta original nunca
era limpa quando o membro pedia exclusão).

---

### A-06 · Baixa · Ordenação com função exclusiva do MySQL

`FIELD()` e `DAY()` em `orderByRaw` não são injeção (não recebem entrada do usuário), mas
quebram em qualquer outro banco — e quebravam a suíte. Substituídos por `CASE WHEN` e por
ordenação em PHP. Efeito colateral bom: a aplicação deixou de depender de dialeto.

---

### A-07 · Baixa · `v-html` na configuração de 2FA

`TwoFactorSetupModal.vue` renderiza o QR Code com `v-html`. O SVG é gerado pelo **servidor**
(Fortify), não vem de entrada do usuário. **Aceito** — é o único `v-html` do projeto e trocá-lo
por `<img>` com data URI não reduziria risco algum.

---

### A-08 · Baixa · Dependência sem uso

`vue-sonner` e o componente `ui/sonner` estavam instalados e nunca renderizados — o projeto usa
SweetAlert2. Dependência que ninguém usa é superfície de ataque de graça. Removidos, junto com
`MoneyInput.vue`, `PlaceholderPattern.vue`, `ThemeToggle.vue`, `ui/badge` e `ui/select`, todos
órfãos.

---

### A-09 · Observação · Cookie de sessão em produção

`SESSION_SECURE_COOKIE` não tem valor padrão no `.env.example` — em produção **precisa** ser
`true`. Documentado em [deploy.md](deploy.md#variáveis-de-ambiente). `http_only` já é `true` e
`same_site` é `lax` por padrão.

---

## OWASP Top 10 — verificação

| Risco | Situação |
|---|---|
| **A01 Controle de acesso quebrado** | Rota a rota com `permission:{modulo}.{acao}`; escopo de congregação em toda consulta; A-01 e A-02 corrigidos. Cada módulo tem teste de "usuário sem permissão recebe 403". |
| **A02 Falhas criptográficas** | Senhas com bcrypt (12 rounds); `APP_KEY` fora do código; HTTPS com HSTS; cookie `Secure` em produção. |
| **A03 Injeção** | Eloquent com bindings em 100% das consultas. Os quatro `orderByRaw`/`selectRaw` do projeto são literais fixos, sem entrada do usuário. XSS contido pelo escape padrão do Vue — o único `v-html` é A-07. |
| **A04 Design inseguro** | Regras de negócio nos Services, dentro de transação. Fluxos irreversíveis (batismo, estorno, anonimização) pedem confirmação. |
| **A05 Configuração incorreta** | `APP_DEBUG=false` em produção; `display_errors=Off`; cabeçalhos de segurança; `.env` fora da imagem pelo `.dockerignore`. |
| **A06 Componentes vulneráveis** | Laravel 13, Vue 3.5, dependências no lock. `composer audit`: *nenhum advisory*. `npm audit --omit=dev`: *0 vulnerabilidades*. Órfãs removidas (A-08). |
| **A07 Falhas de autenticação** | Fortify com 2FA opcional; 5 tentativas/min no login; sessão rotacionada no login; `usuario.ativo` derruba conta desativada na hora. |
| **A08 Integridade de software e dados** | Build por Dockerfile versionado; CI obrigatório; sem download de artefato em runtime. |
| **A09 Falhas de registro e monitoramento** | Activity Log em todos os models sensíveis, **inclusive na leitura da ficha completa**. Logs de PHP, fila e scheduler em volume persistente. |
| **A10 SSRF** | A aplicação não faz requisição para URL informada pelo usuário. |

## Uploads

Foto de membro e anexo de chamado, os dois pontos de upload **autenticados**:

- validados por `image` + `mimes:jpg,jpeg,png,webp` + tamanho (2 MB e 4 MB);
- gravados com **nome aleatório** — o nome original nunca toca o disco;
- sob o prefixo `ibpaz/`, no S3 em produção;
- servidos como arquivo estático, nunca executados; a pasta não é `public/`.

Um terceiro ponto — a foto do formulário público de pré-cadastro — recebe tratamento mais
rígido por não ter autenticação nenhuma na frente: ver
[Superfície pública](#superfície-pública) para a re-encodificação obrigatória e o teto de
pixels.

## CSRF e sessão

Middleware CSRF do Laravel ativo em todo o grupo `web` (o Inertia manda o token em cada
requisição). Sessão em banco, rotacionada no login e invalidada no logout e na desativação da
conta.

---

## Superfície pública

`routes/publico.php` é o único arquivo de rotas do sistema que roda **sem `auth`** — o link de
pré-cadastro (`/pre-cadastro`), aberto em agosto de 2026 como a primeira superfície pública de um
sistema que nasceu fechado. Continua dentro do grupo `web` (sessão, CSRF, os cabeçalhos de
`CabecalhosDeSeguranca`); o que falta é só o portão de login.

### A resposta da identificação é indistinguível

`identificar()` recebe CPF e data de nascimento e sempre termina no mesmo redirect, com o mesmo
status e a mesma sessão gravada — o que muda é só o conteúdo dessa sessão, que pertence ao
próprio visitante. Um CPF que **não existe** no sistema e um CPF que existe mas com a **data de
nascimento errada** produzem exatamente o mesmo caminho: ficha em branco, sem nenhuma pista de
qual dos dois casos aconteceu. As duas consultas (`Membro`, `PreCadastro` pendente) rodam
**sempre**, incondicionalmente — se o caminho "CPF inexistente" pulasse a consulta em `Membro`,
a diferença de tempo entre hidratar uma linha larga e não achar nada denunciaria o caso, mesmo
com o mesmo status HTTP. Sem essa indistinguibilidade, o formulário público vazaria se um CPF
qualquer pertence a alguém da igreja — informação que ninguém deveria conseguir extrair testando
CPFs ao acaso.

### Limitadores e por que os cabeçalhos somem

Dois tetos, em `FortifyServiceProvider::configureRateLimiting()`:

| Rota | Limite |
|---|---|
| `pre-cadastro.identificar` | 5/hora **por CPF** + 10/hora **por IP** |
| `pre-cadastro.enviar` | 3/hora **por IP** |

O teto de `identificar` é chaveado por CPF de propósito — é o que encarece adivinhar a data de
nascimento de uma pessoa específica; o teto por IP cobre quem varre uma lista de CPFs em vez de
insistir num só. Mas o `ThrottleRequests` do Laravel publica o contador restante do limite mais
apertado em `X-RateLimit-Remaining`/`-Limit`/`-Reset` em **toda** resposta, inclusive nas que não
bateram o teto — e um visitante anônimo que envie um CPF uma única vez e leia um `remaining`
menor que o teto aprenderia que **outra pessoa** usou aquele CPF recentemente. É um canal lateral
entre visitantes anônimos, no único endpoint cujo propósito inteiro é não vazar nada sobre quem é
membro. O middleware `EsconderCabecalhosDeLimite` remove os três cabeçalhos `X-RateLimit-*` da
resposta de `identificar`, sem mexer no chaveamento (que está certo). `Retry-After` continua
passando — é cabeçalho HTTP padrão, e o próprio cliente precisa dele para saber quando tentar de
novo.

### Foto: re-encodificação obrigatória e teto de pixels

A foto do formulário público é a **única porta de upload sem autenticação** do sistema, tratada
como hostil por definição. Três camadas: validação do Form Request (barreira barata, filtra o
engano honesto), conferência do conteúdo real com `getimagesize()` (ignora o que o cliente
declarou), e **re-encodificação obrigatória** — o arquivo é decodificado em pixels e um JPEG
**novo** é escrito a partir deles, sempre em `App\Services\FotoDePreCadastro`. PHP disfarçado de
JPEG, payload colado no fim, EXIF com script, chunk malformado: nada disso sobrevive a um
decode/encode, porque o que vai para o disco foi gerado por este servidor, não recebido dele.

Antes de decodificar, um teto de **25 megapixels** (`PIXELS_MAXIMOS`) rejeita a imagem pelas
dimensões declaradas no cabeçalho — sem isso, `imagecreatefromstring()` aloca memória
proporcional a largura × altura só para montar o buffer de decode, antes de qualquer redução
entrar em ação. Com o `memory_limit` de 256 MB do container, uma foto de 48 megapixels (o modo
de captura opcional de celulares recentes) chegaria perto do teto de memória — não é só
superfície de ataque, é defeito funcional com câmera de hoje, porque o estouro é uma fatal
**incapturável**: o visitante perde a ficha inteira que preencheu, sem mensagem nenhuma. O disco
final é sempre o privado (fora de `public/`, sem link simbólico); a entrega para quem aprova é
por rota autenticada (`auth` + `permission:pre-cadastros.visualizar`, ver `routes/ibpaz.php`),
servida como anexo (não inline) — **não assinada**: quem já tem a permissão do módulo não
precisa de um segundo segredo por URL, e a permissão é o controle real.

### Consentimento (LGPD)

Toda proposta enviada pelo link público grava `consentimento_em` (timestamp) e
`consentimento_ip` — a base legal do tratamento fica registrada na própria linha, e o Form
Request exige o campo (`accepted`) antes de aceitar qualquer outro dado da ficha.

### Riscos residuais aceitos

Decididos durante a revisão da feature, documentados aqui para não serem redescobertos como
surpresa:

- **O limitador por CPF é chaveado globalmente, não por sessão.** Duas consequências: a
  primeira submissão de alguém pode ser recusada porque outra pessoa já esgotou as cinco
  tentativas naquele CPF, e cinco requisições travam um membro específico fora do link público
  por uma hora. A chavagem global é deliberada — é o que torna cara a adivinhação distribuída de
  data de nascimento; o custo é esse falso positivo raro.
- **Um chamador não confirmado ainda pode criar uma proposta pendente para um CPF sem
  nenhuma.** Ele não consegue chegar a uma ficha de membro viva — a proposta fica pendente,
  esperando aprovação humana, que vê o diff antes de qualquer coisa acontecer.
- **Linhas em quarentena não são deduplicadas.** O único registro importado sem data de
  nascimento (que por isso nunca consegue se autoidentificar) acumula uma linha de quarentena a
  cada nova tentativa de envio.
- **A congregação de uma linha em quarentena é escolhida por quem enviou**, não herdada da
  proposta pendente que ela colidiu com. Uma secretaria com escopo de uma única congregação pode
  ver só uma das duas linhas que o fluxo pede para ela comparar, se a outra estiver marcada para
  uma congregação diferente.
- **O teto de 25 megapixels rejeita o modo de captura opcional de 48 MP** de celulares recentes
  — trade-off aceito contra o estouro de memória descrito acima, com limite de 256 MB.
- **`config/activitylog.php` define `clean_after_days = 365`, mas nenhum `activitylog:clean` é
  agendado em lugar nenhum do projeto** — o log de atividade cresce sem limite. Isto é
  pré-existente e afeta todo model que loga (`Membro`, `CandidatoBatismo` etc.), não só esta
  feature; registrado aqui como lacuna conhecida, não corrigido neste branch.

---

### Link de inscrição em evento

Segue a regra do pré-cadastro: CPF inexistente e data errada têm a mesma resposta, e a consulta à
ficha roda nos dois casos para não abrir canal de tempo. A tela de dados mostra só o primeiro nome
do membro.

A sessão guarda o HMAC de CPF + nascimento, nunca o CPF. Incluir a data no hash impede que alguém
descubra a inscrição de um visitante só digitando o CPF dele: com data errada o hash é outro.
Quem já está inscrito não vê o link na tela, ele é reenviado ao e-mail usado na inscrição.

O `lockForUpdate()` no evento impede duas pessoas de ocuparem a última vaga. O token do link tem
48 caracteres aleatórios e a tela leva `noindex`.

### Pagamento na tela do IBPaz

Os campos do cartão são iframes do Mercado Pago, e só o token de uso único chega ao servidor. O valor
nunca vem do cliente. A rota `pagar` aceita token de cartão sem login, e o limitador por inscrição é
a defesa contra quem usaria a tela para testar cartões roubados.

A CSP só libera o Mercado Pago nas rotas `inscricao-evento.*`, todas elas, porque o Inertia troca de
tela sem recarregar o documento: vale a política da primeira tela aberta. As origens liberadas vêm
do teste no navegador e de relatos de terceiros, já que o Mercado Pago não publica a lista.

> [!warning] Script inline do SDK bloqueado de propósito
> O SDK injeta um script inline de 57 KB (`sendCookies`), provavelmente ligado à prevenção de fraude.
> A CSP o bloqueia, e liberar por hash não funciona: o conteúdo muda a cada carregamento. A saída
> seria `unsafe-inline`, o que exige tirar o nonce e enfraquece a proteção contra XSS justamente onde
> se paga. Fica bloqueado até um teste com credencial real mostrar se isso impede o pagamento ou
> reduz a aprovação.

### Link de visitantes

`/visitante` não pede CPF nem login, e leva `noindex`. O limitador `visitante-envio` é de 40 envios por
hora por IP: folgado de propósito, porque no domingo a recepção inteira sai pelo mesmo Wi-Fi.

A resposta é a mesma exista ou não o celular, e o campo escondido derruba robô sem avisar. Celular
conhecido nunca altera o cadastro: soma uma visita e deixa uma anotação quando o nome não bate.

**Risco aceito:** quem conhece um número pode somar visitas a ele, no máximo uma por dia. Não revela nada
e não muda dado nenhum.

### Descadastro e texto rico

`/descadastro/{tipo}/{id}` exige assinatura, sem validade de propósito: o link vive no e-mail. Só desliga
o recebimento e não mostra nenhum dado. Fica fora do CSRF porque o botão do leitor de e-mail faz POST sem
token, e a assinatura cobre esse caso.

`/comunicacao/imagens/{uuid}` é pública de propósito, para abrir no e-mail. O nome é aleatório, e o
arquivo passa pelo recodificador. Não publique nela nada que não possa sair num e-mail.

HTML do editor é sanitizado ao gravar, com a allowlist de `config/purifier.php`. `data:` fica fora:
imagem em base64 incharia o banco. E-mail em massa não tem pixel nem rastreio de clique.

### Webhook e URL do WhatsApp

`/webhooks/whatsapp/{instancia}` autentica pelo sha256 do `X-Webhook-Token`, em tempo constante.
Instância inexistente responde 401 igual a token errado, para não revelar nomes. A conexão vem da linha
encontrada: nada do payload escolhe conexão nem pessoa.

A URL da Evolution é digitada na tela, o que abre caminho para SSRF. Por isso só o administrador
cadastra, o cliente não segue redirecionamento, e produção exige HTTPS. A chave fica criptografada,
nunca volta para a tela e é redigida de todo erro antes de gravar.

### Credencial e câmera

O QR não contém token nem dado pessoal, só ids e a assinatura, que usa chave derivada da `APP_KEY` por
evento: QR de um evento não abre outro, e trocar a `APP_KEY` invalida os QR já enviados. Como não há
registro de credencial, um QR copiado não pode ser revogado sozinho: a defesa é a leitura repetida
aparecer em amarelo, com a hora da primeira entrada.

A câmera continua bloqueada no sistema inteiro (`camera=()`) e só é liberada em `portaria.show`, junto
de `worker-src 'self' blob:` para o decodificador. Esse cabeçalho vale para o documento, por isso a
lista de eventos abre a portaria com link comum e não com navegação do Inertia.

### Webhook do Mercado Pago

O aviso é validado por HMAC-SHA256 sobre `id:{id em minúsculas};request-id:{x-request-id};ts:{ts};`.
Segredo vazio recusa tudo, sem exceção de desenvolvimento. A assinatura é a segunda barreira: a
primeira é que o conteúdo do aviso nunca decide nada, porque o status sai de
`GET /v1/orders/{id}` com o token da conta. Por isso repetir um aviso antigo não causa dano, e não
há janela de tempo sobre o `ts`.

## LGPD

### Dados pessoais tratados

| Categoria | Onde | Base legal |
|---|---|---|
| Identificação, contato, endereço | ficha de membro e de candidato | legítimo interesse da associação religiosa |
| Filiação, estado civil, cônjuge, filhos | ficha | idem |
| **Convicção religiosa** (dado sensível, art. 5º, II) | batismo, igreja anterior, participação | tratamento pela entidade religiosa dos seus membros — art. 11, II, "a" |
| Dados de **menores** (filhos) | `membro_filhos`, `candidato_batismo_filhos`, `pre_cadastro_filhos` | melhor interesse da criança, com o responsável informando |
| Identificação, contato, endereço, foto, CPF | `pre_cadastros` — propostas vindas da importação do sistema antigo e do link público de auto-cadastro | legítimo interesse da associação religiosa; consentimento registrado (`consentimento_em`/`consentimento_ip`) para as vindas do link público |
| Financeiro | inscrições e caixa de evento | execução do serviço |

### Princípios aplicados

- **Minimização** — a ficha reproduz o formulário de papel que a igreja já usa; nenhum campo foi
  inventado para "ter o dado".
- **Finalidade** — a nota fixa em todo PDF: *"Todos os dados aqui inseridos são de uso exclusivo
  da IBPaz. Não serão fornecidos a terceiros."*
- **Acesso restrito** — cada relatório e cada bloco do dashboard exige permissão, e o escopo de
  congregação limita quem enxerga quem.
- **Rastreabilidade** — Activity Log registra criação, alteração, exclusão e **também a abertura
  da ficha completa**. Quem consultou, e quando, é informação recuperável.
- **Direito de exclusão** — `ibpaz:anonimizar-membro` (A-05); o mesmo comando também varre e
  anonimiza qualquer `pre_cadastros` ligado ao titular (por `membro_id` e por CPF, para pegar
  também uma duplicata em quarentena que nunca chegou a ser vinculada).
- **Retenção** — soft delete preserva histórico da ficha de membro; a anonimização é o caminho
  para apagar de verdade o que identifica. `pre_cadastros` **não tem soft delete nem purga
  automática** (não há scheduler nenhum em `routes/console.php`): uma proposta aprovada, recusada
  ou em quarentena fica na tabela indefinidamente até alguém pedir a exclusão — o pedido do
  titular (`ibpaz:anonimizar-membro`) é hoje o único caminho que a esvazia, e ele *escurece* o
  payload pessoal (nome, CPF, endereço, foto) em vez de apagar a linha, porque o status e quem
  revisou continuam tendo valor de auditoria.
- **Backup** — dump diário fora da VPS, retenção de 30 dias
  ([deploy.md](deploy.md#backup)).

### O que ainda depende da igreja, não do sistema

1. **Aviso de privacidade** entregue a quem preenche a ficha, dizendo o que é coletado e para
   quê.
2. **Encarregado (DPO)** indicado e com contato publicado.
3. **Procedimento interno** para receber o pedido do titular e disparar a anonimização.

Isso é processo, não código — mas sem isso a conformidade fica incompleta.

---

### Pendências da igreja sobre biometria

Antes de ligar o reconhecimento em produção: termo de consentimento específico, inclusive o do responsável pelo menor, relatório de impacto (RIPD, art. 38) e aviso no local de que as fotos podem ir para a galeria.

### Inscrição em evento

Base legal: consentimento, com data e IP gravados. O Mercado Pago passa a ser operador do dado de
quem paga: nome, e-mail e CPF seguem para ele, e o CPF não fica gravado no IBPaz. `ibpaz:anonimizar-membro` apaga e-mail, IP, hash e token das inscrições do membro; a contagem
fica. Inscrição de visitante ainda não tem rotina de anonimização, e o dado que ficou no Mercado
Pago precisa ser tratado no painel deles.

### Reconhecimento facial

O descritor facial é dado biométrico, portanto sensível (art. 5º, II), e a igreja trata fotos de crianças. O desenho parte disso:

- Base legal: consentimento específico (art. 11, I), gravado com data e autor em `consentimento_facial_em` e `consentimento_facial_por`. Sem ele não há descritor nem comparação, mesmo que sobre uma linha antiga em `membro_rostos`.
- Menor (art. 14): quem autoriza é o responsável, pela secretaria. O portal não deixa o menor autorizar, e ficha sem data de nascimento conta como menor. Retirar a autorização qualquer um pode.
- Minimização: o descritor de quem não foi reconhecido vive só na requisição. Do reconhecido ficam a pessoa e a posição na foto.
- Revisão humana (art. 20): a máquina só sugere. O portal mostra o confirmado, e o titular tem "Não sou eu".
- Revogação e exclusão: revogar apaga o descritor e as marcações de origem facial. `ibpaz:anonimizar-membro` apaga também as manuais e desativa a conta.
- Isolamento: compara só com a congregação do álbum, e o descritor é cifrado com a `APP_KEY`. Trocar a chave torna os descritores ilegíveis, e aí é preciso preparar os rostos de novo.

Precisão: testado com recorte da mesma foto (distância de 0,11 a 0,17). Não houve teste com fotos diferentes da mesma pessoa, nem medição de taxa de erro. A revisão humana cobre esse risco.

### Galeria pública

Foto de álbum publicado fica aberta a quem tiver o link, sem dizer quem está nela. A rota responde 404 para álbum privado, leva `noindex` e não entra em sitemap. Publicar foto de culto e de criança depende de autorização de imagem da igreja, e o sistema não confere isso.

Da mesma leva: `ArquivoDoSistema::url()` passou a gerar URL assinada de 2 horas. O `Storage::url()` anterior devolvia 403 no disco `local` e contrariava a regra de S3 privado.

## Como repetir a auditoria

```bash
composer types:check                 # PHPStan nível 7
composer lint:check                  # Pint
npm run lint:check                   # ESLint
php artisan test                     # 415 testes, 41 deles de segurança
composer audit                       # CVEs nas dependências PHP
npm audit                            # CVEs nas dependências JS
php artisan route:list --except-vendor   # conferir permissão rota a rota
```

## Contribuição online

Formulário público de cartão é alvo de teste de cartão roubado, e aqui não há produto a entregar. As barreiras são:

- Limitador `contribuicao-pagamento`: três tentativas em 10 minutos e dez por dia, por IP e por sessão, só em cartão.
- Uma ordem por pagamento, e valor mínimo configurável.
- Honeypot e tempo mínimo de 3 segundos, com resposta que não revela a recusa.
- Alerta ao administrador acima das recusas por hora configuradas, e interruptor que desliga o cartão público mantendo o Pix.

**Turnstile: decidido não adotar agora.** Exigiria abrir a CSP para mais um domínio, numa tela que já depende de exceções do Mercado Pago, e colocaria rastreador de terceiro numa página que promete não ter. Reavaliar se o alerta de recusas disparar em produção.

O limite por IP é o mesmo para quem usa o Wi-Fi da igreja. Quem esbarrar nele no domingo ainda tem o Pix, que não entra nesse limite.

Dados de cartão ficam só no Brick. O CPF digitado vai ao Mercado Pago e não é gravado nem logado. A CSP do Mercado Pago vale também nas rotas `contribuicao.*`.

## Departamento infantil

Dado de criança tem proteção reforçada, e parte dele é dado de saúde (LGPD, art. 11 e 14). Os campos de saúde são criptografados em repouso e ficam fora do Activity Log, de exportações, campanhas e lembretes. O model não tem `LogsActivity` de propósito. Não existe link público de cadastro.

O código de retirada tem 4 caracteres, cerca de 900 mil combinações, e guarda só o HMAC. A defesa contra adivinhação é o teto de 5 erros por check-in e de 20 tentativas por minuto por operador, somado à exigência de pessoa com `pode_retirar`.

A retirada excepcional pede a senha do segundo operador na tela do primeiro. É a forma simples de exigir duas pessoas com um tablet só. Falha não revela se o e-mail existe.

## Pequenos grupos

Pedido de oração cita terceiros e assunto íntimo. `AcessoAoPg` concentra quem vê, e o model esconde o campo por padrão. Endereço é a casa de alguém: fora de link público, e o ponto no mapa segue a mesma regra. Os blocos do mapa vêm de `tile.openstreetmap.org`, então o OpenStreetMap recebe o IP de quem abre a tela, que é autenticada.

Lista de presentes e observação do participante seguem a regra dos pedidos de oração, na tela, no PDF e no Excel. A correção feita por quem não vê esses dados não recebe o conteúdo e não o apaga. Listagens amarram em `gruposDaTela`, e o id que chega por filtro só estreita o resultado. Excluir a pessoa anfitriã limpa endereço, bairro e coordenadas.

O repositório legado tem dados reais. Nada dele entra aqui nem no Obsidian.

## Gabinete pastoral

- Leitura decidida por registro em `GabineteAtendimentoPolicy` e `GabineteAcompanhamentoPolicy`, e repetida em `visiveisPara`. Dois pastores não se leem sem compartilhamento.
- Conteúdo cifrado com a `APP_KEY`. Perder a chave é perder os registros: backup e guarda da chave são pré-requisito de produção.
- O texto não vai para Activity Log, notificação, lembrete, tarefa, ficha do membro nem relatório. Lembrete diz só dia e hora.
- Leitura, impressão e abertura de histórico ficam registradas sem conteúdo.
- Corrida de agendamento: trava no usuário do pastor dentro da transação, mais `chave_horario` única.

## Patrimônio

- O QR leva só a plaqueta, sem dado do bem, e a ficha exige login.
- Valor de aquisição, valor de baixa e fornecedor saem da resposta para quem não tem `patrimonio.editar` nem `financeiro.visualizar`, e o relatório de valor devolve 403.
- Documentos saem por rota autenticada. Fotos por URL assinada temporária.
- Anonimização limpa `responsavel_membro_id` e `destino_membro_id`.

## Dados pessoais por módulo

Revisar a coluna de retenção com o contador antes de produção: os prazos fiscais são dele.

| Dados | Finalidade | Base legal | Retenção | Quem acessa |
|---|---|---|---|---|
| Ficha do membro, família | Cadastro e cuidado da igreja | Legítimo interesse e, para convicção religiosa, atividade de organização religiosa (art. 11) | Enquanto houver vínculo ou até pedido de exclusão | Secretaria, pastor, administrador |
| Visitantes | Acompanhamento | Consentimento | Anonimização automática por `ibpaz:anonimizar-visitantes` | Recepção, secretaria, pastor |
| Crianças e responsáveis | Segurança no culto | Consentimento do responsável | Anonimização automática por `ibpaz:anonimizar-criancas` | Equipe do infantil, pastor |
| Atendimento pastoral | Cuidado pastoral | Atividade de organização religiosa | Até exclusão da pessoa, com apagamento real | Autor, ou equipe pastoral quando compartilhado |
| Contribuições e lançamentos | Obrigação contábil | Obrigação legal | Prazo de guarda do contador; sem identificação após exclusão | Tesouraria, pastor, conselho fiscal |
| PG: observações e pedidos | Cuidado do grupo | Legítimo interesse | Limpeza mensal por `ibpaz:limpar-observacoes-de-pg` | Líder, supervisor, coordenação |
| Biometria facial | Marcação em fotos | Consentimento específico | Até retirada da autorização | Sistema; confirmação humana |
| Patrimônio: responsável e empréstimo | Controle de bens | Legítimo interesse | Até exclusão da pessoa | Equipe do patrimônio |
| Conta de usuário | Acesso | Execução de atividade | Até desligamento | Administrador |

## Auditoria de exclusão

`AuditoriaDeFechamentoTest` percorre todas as tabelas depois de `ibpaz:anonimizar-membro` e falha se o nome, o e-mail ou o celular continuarem em qualquer lugar, `activity_log` incluído. Coluna nova de pessoa precisa entrar em `VinculosDePessoa` (`tabelas`, `SO_REFERENCIA` ou `TRATADAS_A_PARTE`), ou o teste falha.

A exclusão passou a cobrir conta de usuário, notificações, ficha de visitante convertido, endereço de PG na casa da pessoa, observações de inscrição e transferência, nome no registro do cônjuge e histórico de outras fichas que citem a pessoa.

## Riscos conhecidos

- `style-src` mantém `unsafe-inline` porque o Vue aplica `:style`. `script-src` não tem `unsafe-inline` nem `unsafe-eval`.
- CPF e data de nascimento abrem a ficha no pré-cadastro público. Limites de 5 por hora por CPF e 10 por IP freiam varredura, mas não quem já tem os dois dados. Decisão pendente.
- Inscrição pública em evento não confirma o e-mail, então é possível ocupar vagas com CPFs inventados. Decisão pendente.
