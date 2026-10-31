# IBPaz

Sistema de gestão da Igreja Batista da Paz. Uma instalação atende a sede e as filiais, com membros,
batismo, departamentos, manutenção, cozinha, calendário, eventos com pagamento, galeria de fotos e
um portal para o próprio membro.

O código, as telas e a documentação são em português (pt-BR). Quem vai colaborar deve ler o
[guia de colaboração](CONTRIBUTING.md) antes do primeiro branch.

## Módulos

| Área | O que faz |
|---|---|
| Secretaria | Ficha de membro, pré-cadastro por link público, batismo e transferências |
| Departamentos | 21 departamentos, com líderes, participantes e histórico de saída |
| Agenda | Calendário anual, eventos com inscrição pública e Mercado Pago, credencial com QR e portaria |
| Serviços | Chamados de manutenção em 14 setores e escala da cozinha |
| Galeria | Álbuns com link público, compressão no navegador e reconhecimento facial por consentimento |
| Portal do membro | A pessoa vê departamentos, compromissos, eventos, escalas e as próprias fotos |
| Gestão | Dashboard, relatórios em PDF e Excel, usuários, papéis e congregações |

## Stack

Laravel 13 com PHP 8.4, Vue 3 com TypeScript, Inertia 3, Tailwind 4 e MySQL 8. Autenticação por
Fortify, com 2FA e passkeys. Permissões por Spatie. A lista completa está em
[docs/README.md](docs/README.md).

## Como rodar

Você precisa de PHP 8.4, Composer, Node 22 e MySQL 8. As extensões de PHP usadas são `pdo_mysql`,
`pdo_sqlite`, `mbstring`, `intl`, `gd`, `zip`, `bcmath` e `exif`.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

No `.env`, crie o banco `ibpaz`, ajuste `DB_*` e defina `ADMIN_PASSWORD`. Sem ela, o seeder sorteia
uma senha e a mostra uma única vez no console.

```bash
php artisan migrate --seed
composer dev
```

O seed cria a sede, as permissões, o administrador (`ADMIN_EMAIL`), os 21 departamentos e os 14
setores. O sistema abre em `http://localhost:8000`.

As rotas do Vue são geradas pelo Wayfinder durante o `npm run dev` e o `npm run build`. Se o
`vue-tsc` disser que não encontra `@/routes/...`, rode:

```bash
php artisan wayfinder:generate --with-form
```

Mercado Pago, e-mail e S3 ficam desligados até você preencher as variáveis. Para desenvolver, o
`.env.example` já usa disco `local` e `MAIL_MAILER=log`.

## Testes

```bash
php artisan test
npm test
```

A suíte de PHP roda em SQLite na memória, sem precisar de MySQL. Com pouca memória, use
`php -d memory_limit=256M artisan test`, igual ao limite do container.

## Documentação

| Documento | Para quê |
|---|---|
| [CONTRIBUTING.md](CONTRIBUTING.md) | Branches, commits, versão e regras do projeto |
| [docs/README.md](docs/README.md) | Arquitetura e índice completo |
| [docs/frontend.md](docs/frontend.md) | Design system e componentes |
| [docs/decisoes-e-armadilhas.md](docs/decisoes-e-armadilhas.md) | Por que as coisas são como são |
| [docs/modulos.md](docs/modulos.md) | Regras de negócio |
| [docs/rotas-e-permissoes.md](docs/rotas-e-permissoes.md) | Rotas, papéis e permissões |
| [docs/banco-de-dados.md](docs/banco-de-dados.md) | Tabelas e relacionamentos |
| [docs/seguranca.md](docs/seguranca.md) | Auditoria, superfície pública e LGPD |
| [docs/deploy.md](docs/deploy.md) | Docker e EasyPanel |
| [docs/manual-usuario.md](docs/manual-usuario.md) | Manual para quem usa o sistema |

## Deploy

O EasyPanel faz o build a cada push: `dev` vai para a VPS de testes e `main` para a de produção. O
GitHub Actions roda só a integração contínua. Detalhes em [docs/deploy.md](docs/deploy.md).
