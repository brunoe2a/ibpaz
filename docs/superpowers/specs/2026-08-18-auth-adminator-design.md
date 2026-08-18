# Auth no Adminator 2026 — design, tradução e fim do cadastro público

**Data:** 2026-08-18
**Projeto:** `Aplicativos/ibpaz`
**Status:** aprovado, pronto para o plano de implementação

---

## Problema

As 8 telas públicas do sistema (7 de autenticação + a `Welcome`) nunca saíram do estado em que
vieram do starter kit do Laravel: estão **em inglês** e **fora do design system**. Medição: `adm-*`
aparece **zero vezes** nas 8 páginas, e a `Welcome` ainda carrega cores em hex cravado (`#FDFDFC`,
`#1b1b18`, `#0a0a0a`) e conteúdo promocional do Laravel.

São as primeiras telas que qualquer pessoa vê — hoje elas desmentem o resto do sistema, que é todo
pt-BR e todo Adminator.

Junto disso, o cadastro público (`Features::registration()` do Fortify) está ligado. No IBPaz o
usuário é criado pelo módulo de Usuários, com papel e congregação definidos por quem administra.
Uma rota que permite alguém criar a própria conta é, na prática, uma porta aberta.

## Decisões

| Decisão | Escolha | Porquê |
|---|---|---|
| Rota `/` | Redireciona | Sistema interno: ninguém chega por busca, chega pelo link. Landing seria tela a mais para manter sem servir a ninguém |
| Cadastro | Desliga **e** remove os restos | Desligar só a feature deixaria o link "Cadastre-se" no login apontando para uma rota 404 — pior que não ter link |
| Layout auth | Split (marca + formulário) | É o que mais parece produto e dá lugar para a identidade da igreja. O `AuthSplitLayout` já existe órfão no projeto |

### Decisões derivadas

- **O nome de rota `home` continua existindo.** O `AuthSplitLayout` referencia `home()`; matar o
  nome quebraria o layout. Muda o que a rota faz, não como ela se chama.
- **`AuthCardLayout` e `AuthSimpleLayout` são removidos.** Com o `AuthLayout` apontando para o
  split, os dois ficam órfãos. São cruft do starter kit, não variantes que alguém escolheu.
- **`PasskeyVerify.vue` e `PasswordInput.vue` entram no escopo.** São usados pelas telas de auth e
  também estão em inglês. No `PasswordInput` o texto é `aria-label` — ou seja, é acessibilidade, não
  decoração: um leitor de tela anuncia "Show password" no meio de uma tela em português.

## Escopo

### Removidos

| Arquivo | Motivo |
|---|---|
| `resources/js/pages/Welcome.vue` | A rota `/` deixa de renderizar Inertia |
| `resources/js/pages/auth/Register.vue` | Cadastro público desligado |
| `tests/Feature/Auth/RegistrationTest.php` | Testa uma feature que deixa de existir |
| `resources/js/layouts/auth/AuthCardLayout.vue` | Órfão |
| `resources/js/layouts/auth/AuthSimpleLayout.vue` | Órfão após a troca para o split |

### Alterados

| Arquivo | Mudança |
|---|---|
| `routes/web.php` | `/` passa a redirecionar: logado para `dashboard`, visitante para `login`. Mantém o nome `home` |
| `config/fortify.php` | Sai `Features::registration()` e os marcadores `@chisel-registration` em volta |
| `resources/js/layouts/AuthLayout.vue` | Passa a delegar para `AuthSplitLayout` |
| `resources/js/layouts/auth/AuthSplitLayout.vue` | Reescrito nos tokens do Adminator |
| `resources/js/pages/auth/*.vue` (6 arquivos) | Design + tradução; sai o bloco `@chisel-registration` do `Login` |
| `resources/js/components/PasskeyVerify.vue` | Tradução — inclui os textos passados como prop nos call sites |
| `resources/js/components/PasswordInput.vue` | **Migração para o design system** + tradução dos `aria-label` |

#### Revisão de escopo: o `PasswordInput` precisa de mais que tradução

Descoberto ao escrever o plano, depois do spec aprovado. O `PasswordInput` embrulha o `Input` do
shadcn, e **as classes utilitárias do shadcn vencem o `.field-input`** — no Tailwind a camada
`utilities` ganha da `components`. Passar `class="field-input"` não resolve; o componente precisa
ser migrado para input nativo.

Sem isso, a tela de login sairia com o campo de e-mail no visual Adminator e o campo de senha no
visual shadcn, lado a lado.

**Efeito colateral aceito:** `PasswordInput` também é usado por `settings/Security.vue` e
`DeleteUser.vue`. Os dois herdam o input novo — melhoram de visual, mas seguem em inglês.

#### Tarefa seguinte, já identificada

A medição revelou que o starter kit não são 8 arquivos, são 13: `settings/Profile.vue`,
`settings/Security.vue`, `settings/Appearance.vue`, `components/DeleteUser.vue` e
`components/Heading.vue` também têm **zero** classes do design system. Ficam para uma tarefa
própria, com spec próprio.

### Não confundir: o que tem "register" no nome e **fica**

Uma varredura por `register` bate em dois arquivos que **não** têm relação com o cadastro público.
Nenhum dos dois é tocado:

| Arquivo | O que é |
|---|---|
| `resources/js/components/PasskeyRegister.vue` | Registro de **passkey** — `Features::passkeys()` continua ligada. Apagar isso tiraria do usuário a possibilidade de cadastrar a chave dele |
| `resources/js/components/GraficoCard.vue` | `ChartJS.register(...)` — registro de módulos do Chart.js |

Some o par de rotas do Fortify (`register` e `register.store`), nada além disso.

### Fora de escopo

- Telas internas do sistema — já estão no design system e em pt-BR.
- Traduzir mensagens de validação do Laravel (`lang/`). É tarefa própria e não muda com o design.
- Sincronizar `newe2afoods` com este padrão. O ibpaz é a referência; a cópia é tarefa separada.

## Desenho das telas

### Layout split

```
┌───────────────────────┬────────────────────────────┐
│  painel de marca      │  formulário                │
│  bg: primário #2563eb │  bg: fundo da página       │
│  (dark: card #141b2d) │                            │
│                       │  .adm-title    (título)    │
│  [Church] IBPaz       │  texto secundário (desc.)  │
│  IGREJA BATISTA DA PAZ│                            │
│  (eyebrow mono)       │  .field-label              │
│                       │  .field-input              │
│                       │  .field-error              │
│                       │                            │
│                       │  [ botão primário ]        │
└───────────────────────┴────────────────────────────┘
        abaixo de lg: painel some,
   marca vai para o topo do formulário
```

A marca **não é redesenhada**: o `AppLogo.vue` já resolve isso no padrão certo (ícone `Church` do
lucide, "IBPaz" em `font-display`, "Igreja Batista da Paz" em eyebrow mono). O painel reaproveita
essa composição em escala maior.

O logo **não vira link**. Hoje o `AuthSplitLayout` linka para `home()`; com o redirect isso viraria
um laço (login → `/` → login).

### Classes

Nada de CSS novo. Tudo sai do kit já existente em `resources/css/app.css`: `.adm-card`,
`.adm-title`, `.adm-eyebrow`, `.field-label`, `.field-input`, `.field-error`.

Se alguma tela pedir um padrão que o kit não tem, **isso é sinal de erro no desenho da tela**, não
permissão para criar classe nova.

## Tradução

Strings levantadas dos arquivos, não inventadas:

| Tela | De | Para |
|---|---|---|
| Login | `Log in to your account` | Entrar na sua conta |
| Login | `Enter your email and password below to log in` | Informe seu e-mail e senha para entrar |
| Login | `Email address` / `Password` | E-mail / Senha |
| Login | `Remember me` | Lembrar de mim |
| Login | `Forgot your password?` | Esqueceu sua senha? |
| Login | `Log in` | Entrar |
| ForgotPassword | `Forgot password` | Esqueci minha senha |
| ForgotPassword | `Enter your email to receive a password reset link` | Informe seu e-mail para receber o link de redefinição |
| ForgotPassword | `Email password reset link` | Enviar link de redefinição |
| ForgotPassword | `Or, return to` | Ou volte para |
| ResetPassword | `Reset password` | Redefinir senha |
| ResetPassword | `Please enter your new password below` | Informe sua nova senha |
| ResetPassword | `Confirm password` | Confirmar senha |
| ConfirmPassword | `Confirm password` | Confirmar senha |
| VerifyEmail | `Email verification` | Verificação de e-mail |
| VerifyEmail | `A new verification link has been sent...` | Enviamos um novo link de verificação para o seu e-mail. |
| VerifyEmail | `Resend verification email` | Reenviar e-mail de verificação |
| VerifyEmail | `Log out` | Sair |
| TwoFactor | `Two-factor authentication` | Autenticação em duas etapas |
| TwoFactor | `Authentication code` / `Recovery code` | Código de autenticação / Código de recuperação |
| TwoFactor | `Enter recovery code` | Digite o código de recuperação |
| TwoFactor | `Continue` | Continuar |
| PasskeyVerify | `Sign in with a passkey` | Entrar com passkey |
| PasskeyVerify | `Or continue with email` | Ou continue com e-mail |
| PasswordInput | `Show password` / `Hide password` | Mostrar senha / Ocultar senha |

O placeholder `email@example.com` vira `nome@exemplo.com.br`.

A implementação **não pode se guiar só por esta tabela**: cada arquivo precisa ser varrido, porque a
extração acima pegou o que casou com os padrões de busca, não necessariamente tudo.

## Tratamento de erros

Sem invenção — o padrão já existe e continua: `InputError` por campo, alimentado pelo `errors` do
`<Form>` do Inertia, agora com `.field-error`. Estado de carregamento segue no `Spinner` dentro do
botão, com `:disabled="processing"`.

O que muda: a mensagem de status (hoje `text-green-600` cravado) passa para o token de sucesso do
design system.

## Testes

Os 6 testes de auth que sobrevivem (`AuthenticationTest`, `EmailVerificationTest`,
`PasswordConfirmationTest`, `PasswordResetTest`, `TwoFactorChallengeTest`,
`VerificationNotificationTest`) **são a rede de segurança**: a refatoração é visual e de texto, e
nenhum deles deve precisar de ajuste. Se algum quebrar, a mudança passou do escopo.

Testes novos, em `tests/Feature/Auth/RotaInicialTest.php`:

1. visitante em `/` é redirecionado para o login;
2. usuário autenticado em `/` é redirecionado para o dashboard;
3. a rota de cadastro deixou de existir (`GET /register` responde 404).

O terceiro é o que impede alguém religar `Features::registration()` sem perceber.

Verificação de fechamento: suíte PHP completa, Pint, PHPStan, vue-tsc, ESLint, Prettier, vitest e
`npm run build`. O build é obrigatório aqui — é ele que regenera as rotas do Wayfinder sem o
`register`.

## Riscos

| Risco | Mitigação |
|---|---|
| Wayfinder ainda exportar `register()` e quebrar o type-check | O build regenera `resources/js/routes`; o `vue-tsc` acusa qualquer import órfão |
| Algum lugar fora das telas de auth linkar para `register` | Varredura por `register` em `resources/js` antes de fechar |
| Remover os dois layouts órfãos quebrar um import esquecido | `vue-tsc` e build acusam; a varredura confirma que ninguém importa |
| Cadastro precisar voltar um dia | Os marcadores `@chisel-registration` são o mecanismo do Chisel para religar; fica registrado na nota do Obsidian |
