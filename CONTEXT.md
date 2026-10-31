# CONTEXT.md — Sistema IBPaz (contexto mestre)

> Este arquivo é o **contexto mestre** do projeto. Deve ser mantido carregado em todas as etapas
> de desenvolvimento. Fonte original: `Prompts/IBPaz/01-contexto-e-design-system.md`.

---

## Sobre o sistema

- **Cliente:** Igreja Batista da Paz (IBPaz).
- **Projeto:** `Aplicativos/ibpaz` — Laravel 13 + Vue 3 + Inertia v3 + Tailwind v4 (starter kit oficial
  Laravel já instalado). **Não criar projeto novo; evoluir o existente.**
- **Modelo:** **igreja sede + filiais (congregações)** em **banco único** (sem multi-tenant por
  subdomínio). Toda entidade de negócio (membro, departamento, evento, chamado de manutenção,
  escala) pertence a uma congregação. A **sede é a congregação padrão**.
- **Público:** secretaria, liderança e pastores. Tom acolhedor, textos claros, tudo em **pt-BR**.

### Módulos

| # | Módulo | Etapa |
|---|---|---|
| 1 | Usuários e permissões | 02 |
| 2 | Congregações (sede + filiais) | 03 |
| 3 | Membros (ficha completa) | 04 |
| 4 | Batismo (turmas, aulas, presença) e Transferências | 05 |
| 5 | Departamentos (21) e participantes | 06 |
| 6 | Manutenção (14 setores, chamados) | 07 |
| 7 | Cozinha (escala de refeições) | 08 |
| 8 | Calendário anual e Eventos | 09 |
| 9 | Dashboard e Relatórios | 10 |
| 10 | Deploy, segurança/LGPD, QA e documentação | 11 |

### Expansão

Prompts em `Prompts/IBPaz/Expansao/`. O `14-contexto-e-preparacao.md` traz as regras de todas as etapas.

| # | Módulo | Etapa |
|---|---|---|
| 11 | Preparação: módulos restritos e backup | 14 |
| 12 | Visitantes e congregados | 15 |
| 13 | Comunicação | 16 |
| 14 | WhatsApp pela Evolution API | 17 |
| 15 | Agenda e tarefas | 18 |
| 16 | Financeiro: tesouraria, contas e conciliação | 19 e 20 |
| 17 | Contribuição online | 21 |
| 18 | Departamento infantil | 22 |
| 19 | Escola Dominical | 23 |
| 20 | Pequenos grupos | 24 |
| 21 | Gabinete pastoral | 25 |
| 22 | Patrimônio | 26 |
| 23 | Integração e fechamento | 27 |

---

## Stack

| Camada | Tecnologia |
|---|---|
| Backend | **Laravel 13** (PHP 8.4 local via Herd) + Fortify + Wayfinder |
| Frontend | **Vue 3.5** — Composition API + `<script setup>` + **TypeScript** |
| Bridge SPA | **Inertia.js v3** |
| Estilização | **Tailwind CSS v4** (tema via CSS vars) |
| Componentes UI | **Shadcn-Vue / reka-ui** |
| Banco | **MySQL 8** (`ibpaz`, `utf8mb4`) |
| Permissões | **Spatie Laravel Permission** |
| Log de atividades | **Spatie Activity Log** |
| PDF | **barryvdh/laravel-dompdf** |
| Excel | **maatwebsite/excel** |
| Gráficos | **Chart.js + vue-chartjs** |
| Alertas | **SweetAlert2** via composable `useSwal` |
| Ícones | **lucide-vue-next** |
| Deploy | **VPS + EasyPanel** via Dockerfile (padrão `Aplicativos/bomsamaritano`) |

---

## Design System — "Adminator 2026"

O visual do IBPaz é **idêntico** ao do projeto `Aplicativos/newe2afoods`.
**Regra de ouro: copiar, não recriar.**

### O que vem do newe2afoods

1. **`resources/css/app.css` completo** — tokens (CSS vars) light/dark + kit `@layer components`:
   - `.adm-card` — cartão padrão (borda 1px, raio 14px, sombra sutil)
   - `.adm-eyebrow` / `.adm-title` — eyebrow mono uppercase + título display
   - `.field-label` / `.field-input` / `.field-error` — padrão de formulários
   - `.adm-table` — tabela padrão (thead mono uppercase, hover em linha)
2. **Componentes base:** `PageHero.vue`, `StatCard.vue`, `StatusTag.vue`, `Modal.vue`,
   `DatePicker.vue`, `MoneyInput.vue`, `AlertError.vue`, `Breadcrumbs.vue`, `ThemeToggle.vue`.
3. **Composable `useSwal.ts`** — SweetAlert2 tematizado (`confirmDelete`, `confirmAction`,
   `toastSuccess/Error/Info`, `alertError`). **Todo feedback de CRUD usa ele.**
4. **`ui/searchable-select`** e demais componentes shadcn-vue que faltarem.
5. **Layout:** `AppSidebarLayout` com `<Sidebar collapsible="icon" variant="inset">`, `NavMain`
   (grupos com subitens), `NavFooter`, `NavUser`, breadcrumbs no header.

### Tokens principais (light)

- Fundo `#f0f4f8` · cards brancos · primário azul `#2563eb` · sucesso `#10b981`
- Alerta `#f59e0b` · destructive `#ef4444` · info `#0ea5e9` · radius base `0.875rem`
- **Dark mode** completo via classe `.dark`.
- Tipografia: **Inter Variable** (sans), **Inter Tight Variable** (display/títulos),
  **JetBrains Mono** (eyebrows/labels). Ícones **lucide-vue-next**.

### Padrões de página

- **Listagem:** `PageHero` (título + descrição + botão "Novo X") → `StatCard`s quando fizer sentido →
  `.adm-card` com `.adm-table`, busca, filtros e paginação; linha vazia com mensagem amigável.
- **Formulários:** `Modal.vue` (cadastros rápidos) ou página própria (fichas longas, como a de
  membro), usando `.field-label`/`.field-input`, validação com `.field-error` + `InputError`.
- **Exclusão:** sempre com `confirmDelete` do `useSwal`; sucesso com `toastSuccess`.

---

## Sidebar do IBPaz (NavMain)

```
Dashboard
Secretaria
  ├─ Membros
  ├─ Batismo (turmas e candidatos)
  └─ Transferências
Departamentos
Agenda
  ├─ Calendário anual
  └─ Eventos
Serviços
  ├─ Manutenção
  └─ Cozinha (escala)
(footer) Congregações · Usuários · Relatórios
```

---

## Regras técnicas globais

- **Banco:** MySQL 8 (`ibpaz`), Eloquent; migrations **sempre** com foreign keys e índices.
- **Autenticação:** Fortify (já no kit) com 2FA opcional.
- **Permissões:** Spatie — padrão `{modulo}.{acao}` com ações **visualizar, cadastrar, editar,
  deletar** (ex.: `membros.visualizar`). Todo controller protegido por policy/middleware; a sidebar
  só exibe o que o usuário pode ver.
- **Auditoria:** Spatie Activity Log em todos os models de negócio.
- **Uploads (fotos 3x4, anexos):** Laravel Storage; driver local em dev e **S3 em produção**,
  pasta isolada `ibpaz/`.
- **Backend:** Form Requests para validação; Services para regra de negócio repetida; respostas de
  erro padronizadas para Inertia.
- **Frontend:** TypeScript; composables `useX()`; `router.on('error')` global + SweetAlert2;
  estados de loading/vazio/erro em toda página.
- **Wayfinder:** rodar `php artisan wayfinder:generate` após criar rotas; frontend importa as rotas
  geradas (padrão do kit).

### DRY (obrigatório)

Antes de criar componente/função nova, verificar se já existe padrão no projeto ou no
`newe2afoods` para reutilizar (`Modal`, `StatCard`, `PageHero`, `useSwal`, `SearchableSelect`,
`DatePicker`, helpers de máscara...).

### Tratamento de erros

Toda ação tem feedback visual (loading, sucesso via toast, erro via SweetAlert2); Form Requests no
backend; **nunca falhar em silêncio**.

---

## LGPD (crítico)

As fichas guardam **dados pessoais sensíveis** (religião, filiação, dados de menores).

1. **Minimizar campos obrigatórios** — não forçar dado sensível (na ficha de membro só
   `nome`, `sexo` e `congregacao_id` são obrigatórios).
2. **Registrar acessos** à ficha completa no Activity Log.
3. Incluir o aviso da ficha original nos PDFs:
   > *"Todos os dados aqui inseridos são de uso exclusivo da IBPaz. Não serão fornecidos a terceiros."*
4. Prever **exclusão/anonimização** de registro a pedido do titular
   (comando `ibpaz:anonimizar-membro {id}` na Etapa 11).
5. **Nunca commitar segredos** — `.env` local e variáveis no EasyPanel.

---

## Toolchain local (Windows)

PHP **não** está no PATH do bash. Usar o binário do Herd:

```bash
PHP="/c/Users/creci.com/.config/herd/bin/php84/php.exe"
"$PHP" artisan migrate
"$PHP" /c/Users/creci.com/.config/herd/bin/composer.phar install
```

No PowerShell/cmd, `php` e `composer` resolvem normalmente pelo Herd.

---

## Obsidian (obrigatório)

Ao final de **cada** etapa, **acrescentar** (nunca reescrever) o que foi implementado em
`Obsidian/Desenvolvimento/ibpaz/`:

- `visao-geral.md` — stack, módulos, estado do desenvolvimento
- `banco-de-dados.md` — schema (alimentado a cada etapa)
- `arquitetura-e-permissoes.md` — sede/filiais, Spatie, políticas
- `modulos-e-regras-de-negocio.md` — rotas e regras
- `frontend-vue.md` — páginas, componentes e composables
