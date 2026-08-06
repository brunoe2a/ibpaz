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

**Stage 1 (`frontend`, `php:8.3-cli-alpine`)** — instala Node e as extensões PHP, roda
`composer install --no-dev`, `package:discover`, `npm ci` e `npm run build`.

> Por que PHP no stage de frontend? O **Wayfinder** gera os tipos TypeScript das rotas rodando
> um comando artisan durante o `vite build`. Sem PHP e sem `vendor/`, o build do frontend não
> passa.

**Stage 2 (`app`, `php:8.3-fpm-alpine`)** — nginx, supervisor e as extensões de produção
(`pdo_mysql`, `gd`, `zip`, `intl`, `opcache`, `bcmath`, `pcntl`, `exif`); copia o código e o
`public/build` do stage 1; ajusta permissões de `storage/` e `bootstrap/cache/`;
`HEALTHCHECK` em `/up`; expõe a porta 80.

## O entrypoint

Roda a cada start do container, nesta ordem:

1. cria o `.env` a partir do `.env.example` se não existir;
2. gera `APP_KEY` se a variável não estiver definida (**defina no painel** — sem isso, cada
   restart invalida as sessões);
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
```

> `FILESYSTEM_DISK=s3` é o que joga fotos e anexos para o bucket, sob o prefixo `ibpaz/`. Em
> `local` os arquivos ficam no volume — funciona, mas não sobrevive a uma troca de volume.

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
5. CI verde no branch.
6. Push para o branch que o EasyPanel observa.

## Backup

O banco é o que não pode ser perdido — é a ficha de cada membro. Rotina recomendada:

```bash
mysqldump -h HOST -u USER -p ibpaz | gzip > ibpaz-$(date +%F).sql.gz
```

Diário, com retenção de 30 dias, guardado **fora** da VPS. O storage (fotos e anexos) já mora no
S3, que tem versionamento próprio.
