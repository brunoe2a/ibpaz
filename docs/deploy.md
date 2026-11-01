# Deploy — VPS com EasyPanel

O EasyPanel observa o branch configurado no GitHub e refaz o build a cada push. Não existe
workflow de deploy no Actions: lá roda só a integração contínua.

## Os arquivos

```
ibpaz/
├── Dockerfile                 # multi-stage: assets + aplicação
├── .dockerignore
└── docker/
    ├── entrypoint.sh          # migrations, seeders, cache, storage:link
    ├── nginx.conf
    ├── php.ini
    └── supervisord.conf       # nginx + php-fpm + fila + scheduler
```

## O Dockerfile

**Stage 1 (`frontend`, `php:8.4-cli-alpine`)** — instala Node e as extensões PHP, roda
`composer install --no-dev`, `package:discover`, `npm ci` e `npm run build`.

> Por que PHP no stage de frontend? O **Wayfinder** gera os tipos TypeScript das rotas rodando
> um comando artisan durante o `vite build`. Sem PHP e sem `vendor/`, o build do frontend não
> passa.

**Stage 2 (`app`, `php:8.4-fpm-alpine`)** — nginx, supervisor e as extensões de produção
(`pdo_mysql`, `gd`, `zip`, `intl`, `opcache`, `bcmath`, `pcntl`, `exif`); `mysql-client` e
`mariadb-connector-c`, usados pelo backup; copia o código e o `public/build` do stage 1; ajusta
permissões de `storage/` e `bootstrap/cache/`; `HEALTHCHECK` em `/up`; expõe a porta 80.

### A versão do PHP e o `composer.lock`

Os dois stages usam **PHP 8.4**, e isso não é opcional: o `composer.lock` resolve
`symfony/*` 8.1 (exige `>=8.4.1`) e `spatie/laravel-activitylog` 5.x (exige `^8.4`).
Em PHP 8.3 o `composer install` quebra o build com *"Your lock file does not contain a
compatible set of packages"*.

Duas travas impedem que isso volte:

- **`config.platform.php` = `8.4.1`** no `composer.json` — o `composer update` resolve
  sempre contra 8.4.1, não contra o PHP da máquina de quem rodou o comando. Sem esse pin,
  um Herd atualizado para 8.5 geraria um lock que a imagem não consegue instalar.
- **`composer check-platform-reqs --no-dev`** após cada `composer install` no Dockerfile —
  o pin acima faz o `install` confiar na versão fixada, então é esse comando que confere o
  PHP **real** da imagem e falha o build na hora certa, em vez de só estourar em runtime.

Ao trocar a imagem base, atualizar tudo junto: os dois `FROM` do Dockerfile, o `require.php`
e o `config.platform.php` do `composer.json`, o `php-version` do
`.github/workflows/tests.yml` — e rodar `composer update --lock`.

### Pacotes npm nativos e o `npm ci`

Esta é a parte mais frágil do build, e por dois motivos independentes. Os dois já quebraram
o deploy em 2026-08-18.

**1. Binário de plataforma em `dependencies`.** O build roda em Alpine Linux, mas o
`package-lock.json` é gerado no Windows. Pacotes com binário nativo (rolldown, rollup,
tailwindcss/oxide, lightningcss) publicam um artefato por plataforma e os declaram como
`optionalDependencies` — o npm instala só o que casa com o sistema e ignora o resto. Se um
desses binários entrar em `dependencies`, ele vira obrigatório e o `npm ci` aborta:

```
npm error notsup Unsupported platform for @rolldown/binding-win32-x64-msvc@1.2.3:
npm error notsup wanted {"os":"win32"} (current: {"os":"linux"})
```

Um pacote `*-win32-*` ou `*-darwin-*` que precise ser fixado vai em
`optionalDependencies` — nunca em `dependencies`.

**2. Divergência de versão do npm.** Pacotes wasm (`@tailwindcss/oxide-wasm32-wasi`,
`@unrs/resolver-binding-wasm32-wasi`) empacotam `@napi-rs/wasm-runtime`, que declara
`@emnapi/core` e `@emnapi/runtime` como peers. Versões de npm discordam sobre gravar essas
peers no lock: o npm 11.6.2 as omite, o 11.3.0 e o 10.9.4 as exigem. Lock gerado pelo mais
novo e lido pelo mais antigo dá:

```
npm error code EUSAGE
npm error `npm ci` can only install packages when your package.json and
npm error package-lock.json are in sync.
npm error Missing: @emnapi/core@1.11.3 from lock file
```

A relação é assimétrica: **npm novo aceita lock de npm antigo, o contrário não.** Por isso o
Dockerfile fixa `npm@11.6.2` em vez de usar o que o Alpine servir, e o lock versionado é o
superset — validado em npm 10.9.4, 11.3.0 e 11.6.2.

Se um `npm install` local encolher o lock e sumir com as entradas `@emnapi/*`, regerar com
uma versão mais antiga:

```bash
npx -y npm@11.3.0 install --package-lock-only
```

### Conferir antes de subir

O `npm ci` local reproduz a checagem de sincronia da imagem (mas não a de plataforma — no
Windows os binários win32 casam):

```bash
npm ci --dry-run
```

Para a checagem de plataforma, que só falharia em Linux:

```bash
node -e "const p=require('./package-lock.json').packages;const r=Object.entries(p).filter(([k,e])=>k&&e.optional!==true&&((e.os&&!e.os.includes('linux'))||(e.cpu&&!e.cpu.includes('x64'))));console.log(r.length?r.map(([k])=>k):'ok: nenhum pacote obrigatorio incompativel com linux/x64')"
```

Desde 2026-08-18 o CI também roda no branch `dev`, que é o que o EasyPanel deploya — antes
disso ele só rodava em `main`/`master`, e por isso nenhuma dessas duas quebras apareceu
antes do deploy.

## O entrypoint

Roda a cada start do container, nesta ordem:

1. cria o `.env` a partir do `.env.example` se não existir;
2. sem `APP_KEY` no ambiente, **recusa subir** com `APP_ENV=production`. Fora de produção, gera uma
   chave nova, e cada restart invalida as sessões e o que estiver criptografado;
3. espera o banco responder (até 30s — o MySQL é um serviço separado e pode subir depois);
4. `php artisan migrate --force`;
5. seeders **idempotentes**: `PermissionSeeder`, `AdminSeeder`, `CongregacaoSeeder`,
   `DepartamentoSeeder`, `SetorSeeder`;
6. cache de config, rotas, views e eventos;
7. `queue:restart` para os workers pegarem o código novo;
8. `storage:link`;
9. permissões de `storage/` e `bootstrap/cache/`.

## Os processos

O supervisor mantém quatro:

| Processo | Para quê |
|---|---|
| `nginx` | servidor web |
| `php-fpm` | a aplicação |
| `laravel-queue` | `queue:work` — e-mail e upload saem da requisição |
| `laravel-schedule` | `schedule:work` — sem ele, nenhum agendamento roda em produção |

O `queue:work` consome `default` antes de `comunicacao`: uma campanha grande não atrasa senha nem
inscrição. Agendamentos em `routes/console.php`: lembretes a cada 15 minutos, parabéns às 8h e retenção
de visitantes às 4h, em Cuiabá.

## Configuração no EasyPanel

- **Source:** repositório GitHub + branch (`main`).
- **Build:** Dockerfile na raiz.
- **Porta:** 80.
- **Volume persistente:** `/var/www/html/storage` — logs e o que ainda não foi para o S3.

### Variáveis de ambiente

Nunca commitadas. Todas no painel:

```
APP_NAME=IBPaz
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...            # gere uma e fixe; não deixe o entrypoint improvisar
APP_URL=https://ibpaz.exemplo.br
APP_LOCALE=pt_BR

DB_CONNECTION=mysql
DB_HOST=...
DB_PORT=3306
DB_DATABASE=ibpaz
DB_USERNAME=...
DB_PASSWORD=...

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true    # obrigatório em produção
SESSION_SAME_SITE=lax
QUEUE_CONNECTION=database
CACHE_STORE=database

FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=...
AWS_BUCKET=...

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=nao-responda@ibpaz.exemplo.br

ADMIN_NAME="Administrador IBPaz"
ADMIN_EMAIL=...
ADMIN_PASSWORD=...            # troque no primeiro acesso

COMUNICACAO_EMAILS_POR_MINUTO=30   # confira o limite do provedor de SMTP

BACKUP_ATIVO=false            # ver a seção Backup antes de ligar
BACKUP_SENHA=...
BACKUP_AVISO_EMAIL=...
BACKUP_MYSQL_SSL_CA=/etc/ibpaz/mysql-ca.pem
BACKUP_AWS_ACCESS_KEY_ID=...
BACKUP_AWS_SECRET_ACCESS_KEY=...
BACKUP_AWS_BUCKET=...
```

> `FILESYSTEM_DISK=s3` é o que joga fotos e anexos para o bucket, sob o prefixo `ibpaz/`. Em
> `local` os arquivos ficam no volume — funciona, mas não sobrevive a uma troca de volume.
> O driver depende de `league/flysystem-aws-s3-v3`, que só entrou no projeto na versão 1.5.1.

> [!danger] `APP_DEBUG=true` num domínio público vaza credenciais
> Não importa se o ambiente é de teste: com `APP_DEBUG=true`, qualquer exceção não tratada
> renderiza a página de debug do Laravel, que lista **todas** as variáveis de ambiente —
> `APP_KEY`, `DB_PASSWORD`, chaves do S3, senha do SMTP. Basta uma URL que estoure erro para
> qualquer visitante ler tudo. Em qualquer ambiente alcançável pela internet:
> `APP_ENV=production` e `APP_DEBUG=false`.

> [!warning] `SESSION_SECURE_COOKIE`
> Sem essa variável o cookie de sessão sai **sem** a flag `Secure`, e o browser o envia
> também em HTTP. Como o Traefik atende nas duas portas, o cookie pode trafegar em claro.
> Definir `SESSION_SECURE_COOKIE=true` em todo ambiente servido por HTTPS.

> [!warning] E-mail em massa pede SMTP próprio
> Gmail comum bloqueia esse volume. Use um provedor transacional, com SPF e DKIM no domínio, antes da
> primeira campanha.

### WhatsApp

Conexões são cadastradas na tela. No painel só ficam os ajustes de ritmo, todos opcionais:
`WHATSAPP_INTERVALO_MIN`, `WHATSAPP_INTERVALO_MAX`, `WHATSAPP_JANELA_INICIO`, `WHATSAPP_JANELA_FIM` e
`WHATSAPP_TETO_DIARIO`.

> [!warning] Use um número dedicado
> A Evolution não é a API oficial do WhatsApp. O número pode ser banido, mesmo com o ritmo acima. Não
> use o número pessoal de ninguém.

### Mercado Pago

`MERCADOPAGO_AMBIENTE` escolhe qual conjunto de credenciais o sistema usa: `teste` ou `producao`.
Qualquer outro valor, inclusive vazio, cai em teste, para um erro de digitação nunca cobrar dinheiro
de verdade. Em teste, a tela de pagamento mostra um aviso.

| Variável | Valor |
|---|---|
| `MERCADOPAGO_AMBIENTE` | `teste` na VPS de testes, `producao` na de produção |
| `MERCADOPAGO_TESTE_ACCESS_TOKEN` | Access Token do usuário de teste |
| `MERCADOPAGO_TESTE_PUBLIC_KEY` | Public Key do usuário de teste |
| `MERCADOPAGO_TESTE_WEBHOOK_SECRET` | Assinatura secreta do webhook em modo Teste |
| `MERCADOPAGO_PRODUCAO_ACCESS_TOKEN` | Access Token da conta da igreja |
| `MERCADOPAGO_PRODUCAO_PUBLIC_KEY` | Public Key da conta da igreja |
| `MERCADOPAGO_PRODUCAO_WEBHOOK_SECRET` | Assinatura secreta do webhook em modo Produção |
| `MERCADOPAGO_PRAZO_PAGAMENTO_DIAS` | Dias de reserva da vaga. Padrão: 2 |

Sem as credenciais do ambiente escolhido, evento pago não abre o link, e o webhook recusa todo aviso.
Sem a Public Key, a aba Cartão não aparece, mas o Pix funciona. Sem o Access Token, nenhum pagamento
funciona, e o log diz qual variável falta. O boot guarda a configuração em cache: depois de mudar uma
variável, refaça o deploy.

> [!warning] Credencial `TEST-` não funciona na API de Orders
> Ela responde `invalid_credentials`. Para testar, crie um **usuário de teste** na aplicação, entre com
> ele e use as credenciais de produção dele, que começam com `APP_USR-`. O log do Laravel mostra o
> código devolvido pelo Mercado Pago, por exemplo `HTTP 401 invalid_credentials`.

O webhook é configurado no painel do Mercado Pago, não no código. Em **Suas integrações**, abrir a
aplicação, ir em **Webhooks**, escolher Teste ou Produção, informar
`https://{dominio}/webhooks/mercadopago` e marcar o evento **Order (Mercado Pago)**. Salvar gera a
assinatura secreta. A aplicação é do tipo **Checkout Transparente**. O teste usa usuários de teste com credenciais de produção da conta de teste:
a API de Orders recusa as credenciais `TEST-` em algumas operações.

Num ambiente de **teste** é legítimo divergir da lista acima em `FILESYSTEM_DISK=local`
(sem bucket) e `MAIL_MAILER=log` (sem disparar e-mail de verdade). O que não é legítimo
divergir é `APP_DEBUG` e `SESSION_SECURE_COOKIE`.

## Testar o build localmente

```bash
docker build -t ibpaz .
docker run --rm -p 8080:80 \
  -e APP_KEY="base64:..." \
  -e DB_HOST=host.docker.internal -e DB_DATABASE=ibpaz \
  -e DB_USERNAME=root -e DB_PASSWORD=... \
  ibpaz
```

A aplicação responde em `http://localhost:8080`.

## Checklist antes de subir

1. Variáveis novas cadastradas no EasyPanel.
2. `entrypoint.sh` cobre as migrations e os seeders novos.
3. Build Docker testado localmente.
4. `.dockerignore` não está ignorando nada necessário.
5. PHP da imagem, do `config.platform` e do CI batendo entre si (ver acima).
6. CI verde no branch.
7. Com Mercado Pago novo: variáveis cadastradas, webhook apontado para o domínio e um pagamento de
   teste confirmado de ponta a ponta.
8. Backup ligado e `php artisan backup:list` mostrando um arquivo de menos de um dia.
9. Push para o branch que o EasyPanel observa.

## 502 em todas as páginas, menos no `/up`

Aconteceu em 2026-08-18, no primeiro build que subiu. Sintomas: o container **saudável**
no EasyPanel, o php-fpm logando `"GET /index.php" 200`, e mesmo assim 502 no navegador.

O erro estava no log do nginx, que vai para arquivo e **não** aparece no log do serviço:

```bash
docker exec $(docker ps -q -f name=aplicativos_ibpaz) tail -20 /var/log/nginx/error.log
```

```
upstream sent too big header while reading response header from upstream
```

O PHP respondia 200, mas os cabeçalhos não cabiam no buffer do nginx, e o nginx traduz isso
para 502. Medição real da resposta de `/`:

| Cabeçalho | Bytes |
|---|---|
| `Link` (preload dos chunks do Vite) | 7.269 |
| `Set-Cookie` (×2) | 885 |
| `Content-Security-Policy` | 305 |
| demais | ~550 |
| **total** | **9.012** |

O padrão do nginx é 4 KB. A correção está no `docker/nginx.conf`: `fastcgi_buffer_size 32k`
e `fastcgi_buffers 8 16k`.

> [!warning] O `HEALTHCHECK` não pega esse caso
> `/up` é rota de health do Laravel e **não passa pelo grupo `web`** — sem sessão, sem CSP e
> sem o `Link`. Os cabeçalhos dela cabem em 4 KB, então ela responde 200 e o container fica
> marcado como *healthy* com o site inteiro devolvendo 502. Ao investigar um 502, testar uma
> rota real, não só o `/up`:
>
> ```bash
> CID=$(docker ps -q -f name=aplicativos_ibpaz)
> docker exec $CID curl -s -o /dev/null -w "%{http_code}
" -H "Host: ibpaz.e2adigital.com" http://localhost/
> ```

Se o `Link` crescer muito (mais chunks no build), reavaliar: ou sobe o buffer, ou tira o
`AddLinkHeadersForPreloadedAssets` do `bootstrap/app.php` — ele manda esses 7 KB em **toda**
resposta, inclusive nas requisições XHR do Inertia.

## Proxy reverso e HTTPS

O Traefik termina o TLS e conversa com o container em **HTTP puro**, sinalizando o esquema
original no `X-Forwarded-Proto`. O Laravel só respeita esse cabeçalho se o proxy for
confiado — a configuração está no `bootstrap/app.php`, via `trustProxies`, nas faixas
privadas (`10/8`, `172.16/12`, `192.168/16`), que cobrem qualquer rede Docker.

Sem isso, `$request->secure()` é falso e **todas** as URLs saem em `http://`, inclusive as
dos assets. Como a CSP compara também o esquema, o próprio `'self'` passa a bloquear o
build do Vite e a tela sobe sem fonte e sem estilo — foi o que aconteceu em 2026-08-18,
logo depois de resolver o 502.

Não usamos `trustProxies(at: '*')` de propósito: aceitar `X-Forwarded-For` de qualquer
origem deixaria o IP registrado no log de acesso (LGPD) e o rate limiting por IP à mercê de
quem forjasse o cabeçalho.

A regressão está coberta em `tests/Feature/Seguranca/ProxyReversoTest.php`.

## Backup

O banco é o que não pode ser perdido: é a ficha de cada membro. Fotos e anexos moram no S3, que tem
versionamento próprio, e ficam fora do backup.

O `spatie/laravel-backup` faz o dump, gera um zip com AES-256 e envia ao disco `backups`, um S3 com a
pasta `backups/ibpaz/`, fora do prefixo `ibpaz/` da aplicação. A configuração está em
`config/backup.php`.

| Horário em Cuiabá | Comando | O que faz |
|---|---|---|
| 02:30 | `backup:clean` | Apaga o que passou de 30 dias, nunca o arquivo mais novo |
| 03:00 | `backup:run --only-db` | Gera e envia o backup |
| 09:00 | `backup:monitor` | Avisa se o último tem mais de 1 dia ou se o total passou de 5 GB |

Com `BACKUP_ATIVO=false`, o padrão, nada disso roda. Só a falha manda e-mail, então o aviso depende
de SMTP real.

| Variável | Valor |
|---|---|
| `BACKUP_ATIVO` | `true` liga os três comandos |
| `BACKUP_SENHA` | Senha do zip. Sem ela o arquivo sai sem criptografia, e com ela perdida não abre mais |
| `BACKUP_AVISO_EMAIL` | Quem recebe a falha. Vazio usa `ADMIN_EMAIL` |
| `BACKUP_AWS_ACCESS_KEY_ID`, `BACKUP_AWS_SECRET_ACCESS_KEY`, `BACKUP_AWS_BUCKET` | Bucket do backup. Vazias usam as `AWS_`. Credencial própria impede que uma chave vazada da aplicação apague o backup |

| `BACKUP_MYSQL_SSL_CA` | Caminho, no container, da CA que emitiu o certificado do MySQL |

### Certificado do MySQL

O `mysql-client` do Alpine é o cliente do MariaDB, que confere o certificado do servidor. O
autoassinado que o MySQL 8 gera é recusado com `TLS/SSL error: self-signed certificate in certificate
chain`, então o backup só liga depois destes passos. Faça primeiro na VPS de testes: o MySQL reinicia
no passo 2. Cada ambiente tem o seu certificado.

**1. Emitir.** `HOST` é o valor exato de `DB_HOST`. Se o nome não bater, a conexão é recusada.

```bash
HOST=nome-do-servico-mysql
openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -keyout ca-key.pem -out ca.pem -subj "/CN=CA MySQL IBPaz"
openssl req -newkey rsa:2048 -nodes -keyout server-key.pem -out server.csr -subj "/CN=$HOST"
printf "subjectAltName=DNS:$HOST\n" > san.cnf
openssl x509 -req -in server.csr -CA ca.pem -CAkey ca-key.pem -CAcreateserial -days 3650 -extfile san.cnf -out server-cert.pem
```

**2. Instalar no serviço MySQL do EasyPanel.** Monte `ca.pem`, `server-cert.pem` e `server-key.pem` em
`/certs`, legíveis pelo usuário `mysql`, acrescente ao comando do serviço os argumentos abaixo e
reinicie:

```text
--ssl-ca=/certs/ca.pem --ssl-cert=/certs/server-cert.pem --ssl-key=/certs/server-key.pem
```

**3. Instalar na aplicação.** Monte só o `ca.pem`, por exemplo em `/etc/ibpaz/mysql-ca.pem`, e defina
`BACKUP_MYSQL_SSL_CA` com esse caminho. Refaça o deploy, porque a configuração fica em cache.

**4. Conferir e ligar.** No container da aplicação, rode os comandos abaixo. Com o resultado saudável,
defina `BACKUP_ATIVO=true` e refaça o deploy.

```bash
php artisan backup:run --only-db
php artisan backup:list
```

`server-key.pem` e `ca-key.pem` são segredos: nunca no repositório nem no Obsidian. Guarde a
`ca-key.pem` fora da VPS, ou apague depois de emitir, porque só serve para renovar. A validade é de 10
anos, e o certificado vencido derruba o backup com aviso por e-mail.

### Restaurar

Testado em 2026-10-31 com MySQL 8, usuário sem privilégio de root, TLS verificado e S3 local: as 52
tabelas e 340 linhas voltaram idênticas por `CHECKSUM TABLE`, com acentos e emoji, e a aplicação abriu
no banco restaurado.

Baixe o zip do bucket para o container e abra pelo PHP, porque o `unzip` do Alpine não lê AES-256:

```bash
php -r '$z = new ZipArchive; $z->open($argv[1]); $z->setPassword(getenv("BACKUP_SENHA")); var_dump($z->extractTo($argv[2]));' /tmp/backup.zip /tmp/restauracao
```

Restaure num banco novo e confira antes de apontar a aplicação para ele:

```bash
mariadb --ssl-ca="$BACKUP_MYSQL_SSL_CA" -h HOST -u USUARIO -p BANCO_NOVO < /tmp/restauracao/db-dumps/mysql-ibpaz.sql
```

Guarde fora da VPS a `BACKUP_SENHA` e a `APP_KEY`. Sem a primeira, o zip não abre. Sem a segunda, o
banco volta com os campos criptografados ilegíveis: hoje os rostos do reconhecimento facial e, a
partir da Etapa 25, os atendimentos pastorais.

## Agendamentos

Rodam por `schedule:work`, no Supervisor. Horários em America/Cuiaba.

| Comando | Quando |
|---|---|
| `ibpaz:verificar-whatsapp` | A cada 5 min |
| `ibpaz:disparar-lembretes` | A cada 15 min |
| `ibpaz:expirar-inscricoes` | De hora em hora |
| `backup:clean` | Diário, 02:30 |
| `backup:run --only-db` | Diário, 03:00 |
| `ibpaz:estender-agenda` | Dia 1, 03:30 |
| `ibpaz:anonimizar-visitantes` | Diário, 04:00 |
| `ibpaz:anonimizar-criancas` | Diário, 04:15 |
| `ibpaz:limpar-observacoes-de-pg` | Dia 2, 04:30 |
| `ibpaz:parabenizar-aniversariantes` | Diário, 08:00 |
| `backup:monitor` | Diário, 09:00 |

## Filas

Um worker só, com `--queue=default,comunicacao`. A ordem dá prioridade a recibos e e-mails de confirmação sobre campanhas, e uma VPS pequena não pede mais. Se campanhas grandes atrasarem recibos, separar um segundo programa só para `comunicacao`.

## Variáveis da expansão para o EasyPanel de Produção

Sem valores aqui. Conferir com `.env.example`.

`MERCADOPAGO_AMBIENTE`, `MERCADOPAGO_PRODUCAO_ACCESS_TOKEN`, `MERCADOPAGO_PRODUCAO_PUBLIC_KEY`, `MERCADOPAGO_PRODUCAO_WEBHOOK_SECRET`, `MERCADOPAGO_PRAZO_PAGAMENTO_DIAS`, `MERCADOPAGO_PIX_EXIGE_CPF`, `WHATSAPP_INTERVALO_MIN`, `WHATSAPP_INTERVALO_MAX`, `WHATSAPP_JANELA_INICIO`, `WHATSAPP_JANELA_FIM`, `WHATSAPP_TETO_DIARIO`, `BACKUP_ATIVO`, `BACKUP_SENHA`, `BACKUP_AVISO_EMAIL`, `BACKUP_MYSQL_SSL_CA`, `BACKUP_AWS_ACCESS_KEY_ID`, `BACKUP_AWS_SECRET_ACCESS_KEY`, mais as variáveis `MAIL_*` e da Evolution.

A `APP_KEY` cifra o gabinete. Guarde uma cópia fora do servidor antes do primeiro atendimento: sem ela, os registros não abrem.
