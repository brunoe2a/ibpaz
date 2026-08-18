# Auth no Adminator 2026 — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Levar as 7 telas de autenticação do `ibpaz` para o design system Adminator 2026 e para o português, desligar o cadastro público e transformar a rota `/` em redirecionamento.

**Architecture:** Nenhum CSS novo — tudo sai do kit já existente em `resources/css/app.css`. O `AuthLayout` deixa de apontar para o `AuthSimpleLayout` e passa a usar o `AuthSplitLayout`, reescrito com um painel de marca à esquerda. As páginas trocam os componentes shadcn (`Label`, `Input`) por marcação nativa com `.field-label` / `.field-input`, que é como as telas internas do projeto já fazem.

**Tech Stack:** Laravel 13 + Fortify, Inertia v3, Vue 3.5 `<script setup>` + TypeScript, Tailwind CSS 4, lucide-vue-next, PHPUnit, Vitest.

**Spec:** `docs/superpowers/specs/2026-08-18-auth-adminator-design.md`

## Global Constraints

- **Idioma:** todo texto visível em **pt-BR**. Isso inclui `aria-label` e `title` — são lidos por leitor de tela.
- **Nada de CSS novo.** Só o kit existente: `.adm-card`, `.adm-title`, `.adm-eyebrow`, `.field-label`, `.field-input`, `.field-error`. Se uma tela parecer pedir classe nova, o desenho da tela está errado.
- **Sem cor em hex cravado.** Só tokens (`var(--primary)`, `bg-primary`, `text-muted-foreground` etc.). Dark mode tem que continuar funcionando.
- **Marcação de formulário:** `<label class="field-label">` + `<input class="field-input mt-1">` nativos, como em `resources/js/pages/Usuarios/Index.vue:516-522`. Não usar `Label`/`Input` do shadcn nas telas de auth.
- **Não tocar** em `resources/js/components/PasskeyRegister.vue` (registro de **passkey**, feature ativa) nem no `ChartJS.register` de `GraficoCard.vue`. Uma varredura por "register" bate nos dois; nenhum tem relação com cadastro de usuário.
- **Não tocar** nas telas de `settings/` — são starter kit também, mas ficaram para tarefa própria.
- **Os 6 testes de auth sobreviventes são a rede de segurança.** A mudança é visual e de texto: nenhum deles deve precisar de ajuste. Se algum quebrar, a mudança passou do escopo — pare e reavalie.
- **PHP:** usar o binário do Herd, `/c/Users/creci.com/.config/herd/bin/php84/php.exe` (o PHP não está no PATH do bash).

---

## File Structure

| Arquivo | Responsabilidade |
|---|---|
| `routes/web.php` | Rota `/` decide para onde mandar conforme autenticação |
| `config/fortify.php` | Catálogo de features do Fortify; sai o cadastro |
| `resources/js/layouts/AuthLayout.vue` | Ponte fina: escolhe qual layout de auth o app usa |
| `resources/js/layouts/auth/AuthSplitLayout.vue` | O desenho das telas públicas: painel de marca + área de formulário |
| `resources/js/components/PasswordInput.vue` | Campo de senha com alternância de visibilidade — implementação única |
| `resources/js/components/PasskeyVerify.vue` | Botão de entrar com passkey + separador |
| `resources/js/pages/auth/*.vue` | Uma tela cada, só conteúdo — layout e estilo vêm de fora |
| `tests/Feature/Auth/RotaInicialTest.php` | Trava o comportamento da `/` e a ausência do cadastro |

---

### Task 1: Rota `/` e fim do cadastro público

**Files:**
- Create: `tests/Feature/Auth/RotaInicialTest.php`
- Modify: `routes/web.php:6`
- Modify: `config/fortify.php:169-172`
- Delete: `resources/js/pages/Welcome.vue`
- Delete: `resources/js/pages/auth/Register.vue`
- Delete: `tests/Feature/Auth/RegistrationTest.php`

**Interfaces:**
- Consumes: nada (primeira task).
- Produces: a rota nomeada `home` continua existindo e passa a redirecionar. As rotas `register` e `register.store` deixam de existir — a Task 5 depende disso para remover o link do Login.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/Auth/RotaInicialTest.php`:

```php
<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A rota `/` deixou de servir uma landing.
 *
 * O IBPaz e um sistema interno: ninguem chega nele por busca, chega pelo link.
 * Uma landing seria uma tela a mais para manter sem servir a ninguem.
 */
class RotaInicialTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_e_mandado_para_o_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_usuario_autenticado_e_mandado_para_o_dashboard(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->get('/')->assertRedirect(route('dashboard'));
    }

    /**
     * O cadastro publico foi desligado: usuario no IBPaz nasce pelo modulo de
     * Usuarios, com papel e congregacao definidos por quem administra. Este
     * teste existe para que religar `Features::registration()` sem querer
     * quebre a suite em vez de reabrir a porta em silencio.
     */
    public function test_a_rota_de_cadastro_nao_existe_mais(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test --filter=RotaInicialTest
```

Esperado: os três falham. Os dois primeiros porque `/` responde 200 (renderiza a `Welcome`), o terceiro porque `/register` responde 200.

- [ ] **Step 3: Trocar a rota `/`**

Em `routes/web.php`, substituir a linha 6:

```php
Route::inertia('/', 'Welcome')->name('home');
```

por:

```php
// Sistema interno: nao existe pagina publica. Quem chega na raiz vai para onde
// pode ir. O nome `home` fica porque o layout de auth referencia `home()`.
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');
```

- [ ] **Step 4: Desligar o cadastro no Fortify**

Em `config/fortify.php`, dentro do array `'features'`, remover estas três linhas — o marcador de abertura, a chamada e o marcador de fechamento:

```php
        /* @chisel-registration */
        Features::registration(),
        /* @end-chisel-registration */
```

O array `'features'` continua com `resetPasswords`, `emailVerification`, `twoFactorAuthentication` e `passkeys`.

- [ ] **Step 5: Apagar os arquivos órfãos**

```bash
rm resources/js/pages/Welcome.vue
rm resources/js/pages/auth/Register.vue
rm tests/Feature/Auth/RegistrationTest.php
```

- [ ] **Step 6: Rodar o teste novo e a suíte de auth**

```bash
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test --filter=RotaInicialTest
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test tests/Feature/Auth
```

Esperado: RotaInicialTest 3/3 verdes; a pasta Auth inteira verde.

- [ ] **Step 7: Commit**

```bash
git add routes/web.php config/fortify.php tests/Feature/Auth/
git commit -m "Desliga o cadastro publico e faz a rota / redirecionar"
```

---

### Task 2: Layout split no Adminator

**Files:**
- Modify: `resources/js/layouts/AuthLayout.vue`
- Modify: `resources/js/layouts/auth/AuthSplitLayout.vue`
- Delete: `resources/js/layouts/auth/AuthCardLayout.vue`
- Delete: `resources/js/layouts/auth/AuthSimpleLayout.vue`

**Interfaces:**
- Consumes: da Task 1, o fato de `home()` agora redirecionar (por isso o logo não é link).
- Produces: o layout aceita as props `title?: string` e `description?: string`, exatamente como hoje — as páginas continuam passando via `defineOptions({ layout: { title, description } })`. Nenhuma página precisa mudar por causa desta task.

- [ ] **Step 1: Reescrever o `AuthSplitLayout.vue`**

Conteúdo completo do arquivo:

```vue
<script setup lang="ts">
import { Church } from 'lucide-vue-next';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,420px)_1fr]">
        <!--
            Painel de marca. Some abaixo de `lg`: em tela de celular o que
            importa e o formulario, e a marca ja aparece no topo dele.
        -->
        <aside
            class="relative hidden flex-col justify-between bg-primary p-10 text-primary-foreground lg:flex"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex aspect-square size-11 items-center justify-center rounded-xl bg-primary-foreground/15"
                >
                    <Church class="size-6 stroke-[1.9]" />
                </div>
                <div class="grid">
                    <span
                        class="font-display text-lg leading-tight font-bold tracking-[-0.01em]"
                    >
                        IBPaz
                    </span>
                    <span
                        class="font-mono text-[9px] tracking-[0.16em] text-primary-foreground/70 uppercase"
                    >
                        Igreja Batista da Paz
                    </span>
                </div>
            </div>

            <p
                class="max-w-[26ch] font-display text-2xl leading-snug font-bold tracking-[-0.02em]"
            >
                Gestão da igreja em um lugar só.
            </p>

            <p class="font-mono text-[10px] tracking-[0.16em] text-primary-foreground/60 uppercase">
                Acesso restrito
            </p>
        </aside>

        <!-- Area do formulario -->
        <main class="flex items-center justify-center px-6 py-12">
            <div class="w-full max-w-[380px]">
                <!-- Marca compacta: so aparece onde o painel nao cabe. -->
                <div class="mb-8 flex items-center gap-2.5 lg:hidden">
                    <div
                        class="flex aspect-square size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                    >
                        <Church class="size-5 stroke-[1.9]" />
                    </div>
                    <div class="grid">
                        <span
                            class="font-display text-sm leading-tight font-bold tracking-[-0.01em]"
                        >
                            IBPaz
                        </span>
                        <span class="adm-eyebrow">Igreja Batista da Paz</span>
                    </div>
                </div>

                <div v-if="title || description" class="mb-7">
                    <h1 v-if="title" class="adm-title text-2xl">{{ title }}</h1>
                    <p
                        v-if="description"
                        class="mt-1.5 text-sm text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>

                <slot />
            </div>
        </main>
    </div>
</template>
```

- [ ] **Step 2: Apontar o `AuthLayout.vue` para o split**

Trocar a linha 2 de `resources/js/layouts/AuthLayout.vue`:

```ts
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';
```

por:

```ts
import AuthLayout from '@/layouts/auth/AuthSplitLayout.vue';
```

- [ ] **Step 3: Confirmar que ninguém mais importa os outros dois layouts**

```bash
grep -rn "AuthCardLayout\|AuthSimpleLayout" resources/js/
```

Esperado: nenhuma saída. Se aparecer algo, **pare** — há um consumidor que este plano não previu.

- [ ] **Step 4: Apagar os layouts órfãos**

```bash
rm resources/js/layouts/auth/AuthCardLayout.vue
rm resources/js/layouts/auth/AuthSimpleLayout.vue
```

- [ ] **Step 5: Verificar tipos e build**

```bash
npm run types:check
```

Esperado: sem erros. (As páginas ainda estão em inglês nesta altura — isso é esperado, a tradução vem nas tasks 5 a 8.)

- [ ] **Step 6: Commit**

```bash
git add resources/js/layouts/
git commit -m "Layout de auth vira split com painel de marca"
```

---

### Task 3: `PasswordInput` no design system

**Files:**
- Modify: `resources/js/components/PasswordInput.vue`
- Test: `resources/js/components/PasswordInput.test.ts`

**Interfaces:**
- Consumes: nada das tasks anteriores.
- Produces: o componente mantém a mesma API pública de hoje — aceita `class`, repassa `$attrs` para o input, e expõe `focus()` e `$el`. `DeleteUser.vue` e `settings/Security.vue` continuam funcionando sem alteração.

**Por que esta task existe:** o componente embrulha o `Input` do shadcn, cujas classes utilitárias vencem o `.field-input` (no Tailwind a camada `utilities` ganha da `components`). Sem migrar, o campo de senha do login sairia com visual shadcn ao lado de campos de e-mail com visual Adminator.

- [ ] **Step 1: Escrever o teste que falha**

Criar `resources/js/components/PasswordInput.test.ts`:

```ts
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import PasswordInput from './PasswordInput.vue';

describe('PasswordInput', () => {
    it('usa o input do design system', () => {
        const wrapper = mount(PasswordInput);

        expect(wrapper.find('input').classes()).toContain('field-input');
    });

    it('comeca escondendo a senha', () => {
        const wrapper = mount(PasswordInput);

        expect(wrapper.find('input').attributes('type')).toBe('password');
        expect(wrapper.find('button').attributes('aria-label')).toBe(
            'Mostrar senha',
        );
    });

    it('revela a senha ao clicar e troca o rotulo', async () => {
        const wrapper = mount(PasswordInput);

        await wrapper.find('button').trigger('click');

        expect(wrapper.find('input').attributes('type')).toBe('text');
        expect(wrapper.find('button').attributes('aria-label')).toBe(
            'Ocultar senha',
        );
    });

    it('repassa atributos para o input', () => {
        const wrapper = mount(PasswordInput, {
            attrs: { name: 'password', autocomplete: 'current-password' },
        });

        expect(wrapper.find('input').attributes('name')).toBe('password');
    });
});
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
npx vitest run resources/js/components/PasswordInput.test.ts
```

Esperado: falha em `field-input` e nos `aria-label` (hoje são "Show password" / "Hide password").

- [ ] **Step 3: Reescrever o componente**

Conteúdo completo de `resources/js/components/PasswordInput.vue`:

```vue
<script setup lang="ts">
import { Eye, EyeOff } from 'lucide-vue-next';
import { ref, useTemplateRef } from 'vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();

const showPassword = ref(false);
const inputRef = useTemplateRef<HTMLInputElement>('inputRef');

defineExpose({
    $el: inputRef,
    focus: () => inputRef.value?.focus(),
});
</script>

<template>
    <div class="relative">
        <input
            ref="inputRef"
            :type="showPassword ? 'text' : 'password'"
            :class="cn('field-input pr-10', props.class)"
            v-bind="$attrs"
        />
        <button
            type="button"
            class="absolute inset-y-0 right-0 flex items-center px-3 text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none"
            :aria-label="showPassword ? 'Ocultar senha' : 'Mostrar senha'"
            :tabindex="-1"
            @click="showPassword = !showPassword"
        >
            <EyeOff v-if="showPassword" class="size-4" />
            <Eye v-else class="size-4" />
        </button>
    </div>
</template>
```

> Atenção ao `defineExpose`: o componente deixou de embrulhar um componente Vue e passou a ter um elemento nativo. Por isso `focus()` virou `inputRef.value?.focus()` em vez de `inputRef.value?.$el?.focus()`. `DeleteUser.vue` chama esse `focus()` — se não ajustar, o foco no modal de exclusão para de funcionar em silêncio.

- [ ] **Step 4: Rodar o teste**

```bash
npx vitest run resources/js/components/PasswordInput.test.ts
```

Esperado: 4/4 verdes.

- [ ] **Step 5: Conferir os dois consumidores internos**

```bash
grep -rn "passwordInput\|\$el" resources/js/components/DeleteUser.vue resources/js/pages/settings/Security.vue
npm run types:check
```

Esperado: `types:check` sem erros. Se algum consumidor acessar `.$el.focus()` diretamente, corrigir para `.focus()`.

- [ ] **Step 6: Commit**

```bash
git add resources/js/components/PasswordInput.vue resources/js/components/PasswordInput.test.ts
git commit -m "PasswordInput passa a usar o input do design system"
```

---

### Task 4: `PasskeyVerify` em português

**Files:**
- Modify: `resources/js/components/PasskeyVerify.vue:50-54,68-70`

**Interfaces:**
- Consumes: nada.
- Produces: os textos padrão do componente em pt-BR. As páginas que passam `label`, `loading-label` e `separator` por prop continuam mandando os seus — a Task 7 traduz os do `ConfirmPassword`.

- [ ] **Step 1: Traduzir os textos padrão**

Em `resources/js/components/PasskeyVerify.vue`, no bloco do botão:

```vue
                {{
                    isLoading
                        ? (props.loadingLabel ?? 'Autenticando...')
                        : (props.label ?? 'Entrar com passkey')
                }}
```

E no separador:

```vue
                <span class="bg-background px-2 text-muted-foreground">
                    {{ props.separator ?? 'Ou continue com e-mail' }}
                </span>
```

- [ ] **Step 2: Confirmar que não sobrou inglês**

```bash
grep -n "Authenticating\|Sign in with\|Or continue with" resources/js/components/PasskeyVerify.vue
```

Esperado: nenhuma saída.

- [ ] **Step 3: Commit**

```bash
git add resources/js/components/PasskeyVerify.vue
git commit -m "Traduz os textos padrao do PasskeyVerify"
```

---

### Task 5: Tela de Login

**Files:**
- Modify: `resources/js/pages/auth/Login.vue`

**Interfaces:**
- Consumes: o layout da Task 2 (props `title`/`description`), o `PasswordInput` da Task 3 e o fato de a rota `register` não existir mais (Task 1).
- Produces: o padrão de marcação que as tasks 6 a 8 repetem.

- [ ] **Step 1: Reescrever o arquivo**

Conteúdo completo de `resources/js/pages/auth/Login.vue`:

```vue
<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
/* @chisel-passkeys */
import PasskeyVerify from '@/components/PasskeyVerify.vue';
/* @end-chisel-passkeys */

defineOptions({
    layout: {
        title: 'Entrar na sua conta',
        description: 'Informe seu e-mail e senha para entrar',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();
</script>

<template>
    <Head title="Entrar" />

    <div v-if="status" class="mb-4 text-sm font-medium text-success">
        {{ status }}
    </div>

    <!-- @chisel-passkeys -->
    <PasskeyVerify />
    <!-- @end-chisel-passkeys -->

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div>
            <label class="field-label" for="email">E-mail</label>
            <input
                id="email"
                type="email"
                name="email"
                class="field-input mt-1"
                required
                autofocus
                :tabindex="1"
                autocomplete="email"
                placeholder="nome@exemplo.com.br"
            />
            <InputError :message="errors.email" />
        </div>

        <div>
            <div class="flex items-center justify-between">
                <label class="field-label" for="password">Senha</label>
                <TextLink
                    v-if="canResetPassword"
                    :href="request()"
                    class="text-xs"
                    :tabindex="5"
                >
                    Esqueceu sua senha?
                </TextLink>
            </div>
            <PasswordInput
                id="password"
                name="password"
                class="mt-1"
                required
                :tabindex="2"
                autocomplete="current-password"
                placeholder="Sua senha"
            />
            <InputError :message="errors.password" />
        </div>

        <label for="remember" class="flex items-center gap-2.5 text-sm text-foreground">
            <Checkbox id="remember" name="remember" :tabindex="3" />
            <span>Lembrar de mim</span>
        </label>

        <Button
            type="submit"
            class="mt-1 w-full"
            :tabindex="4"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Entrar
        </Button>
    </Form>
</template>
```

Mudanças em relação ao arquivo atual, para conferência: saem os imports de `Input`, `Label` e `register`; sai o bloco `@chisel-registration` inteiro do template; `Email address` vira `E-mail`; o `text-green-600` cravado vira o token de sucesso.

- [ ] **Step 2: Rodar os testes de auth**

```bash
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test tests/Feature/Auth
npm run types:check
```

Esperado: tudo verde. `AuthenticationTest` renderiza esta tela — se ele quebrar, a marcação quebrou algum `name` de campo.

- [ ] **Step 3: Commit**

```bash
git add resources/js/pages/auth/Login.vue
git commit -m "Login no design system e em portugues"
```

---

### Task 6: ForgotPassword e ResetPassword

**Files:**
- Modify: `resources/js/pages/auth/ForgotPassword.vue`
- Modify: `resources/js/pages/auth/ResetPassword.vue`

**Interfaces:**
- Consumes: o padrão de marcação da Task 5 e o `PasswordInput` da Task 3.
- Produces: nada que outra task consuma.

- [ ] **Step 1: Reescrever o `ForgotPassword.vue`**

Trocar `defineOptions` para:

```ts
defineOptions({
    layout: {
        title: 'Esqueci minha senha',
        description: 'Informe seu e-mail para receber o link de redefinição',
    },
});
```

E o template para:

```vue
<template>
    <Head title="Esqueci minha senha" />

    <div v-if="status" class="mb-4 text-sm font-medium text-success">
        {{ status }}
    </div>

    <div class="space-y-6">
        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div>
                <label class="field-label" for="email">E-mail</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    class="field-input mt-1"
                    autocomplete="off"
                    autofocus
                    placeholder="nome@exemplo.com.br"
                />
                <InputError :message="errors.email" />
            </div>

            <Button
                class="mt-6 w-full"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                Enviar link de redefinição
            </Button>
        </Form>

        <div class="space-x-1 text-center text-sm text-muted-foreground">
            <span>Ou volte para</span>
            <TextLink :href="login()">entrar</TextLink>
        </div>
    </div>
</template>
```

Remover os imports de `Input` e `Label`, que ficam sem uso.

- [ ] **Step 2: Reescrever o `ResetPassword.vue`**

`defineOptions`:

```ts
defineOptions({
    layout: {
        title: 'Redefinir senha',
        description: 'Informe sua nova senha',
    },
});
```

Template (o `<Form>` e suas props não mudam; muda o miolo):

```vue
    <Head title="Redefinir senha" />
        <div class="grid gap-5">
            <div>
                <label class="field-label" for="email">E-mail</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    class="field-input mt-1"
                    autocomplete="email"
                    v-model="inputEmail"
                    readonly
                />
                <InputError :message="errors.email" />
            </div>

            <div>
                <label class="field-label" for="password">Nova senha</label>
                <PasswordInput
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    class="mt-1"
                    autofocus
                    placeholder="Nova senha"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div>
                <label class="field-label" for="password_confirmation">
                    Confirmar senha
                </label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                    class="mt-1"
                    placeholder="Repita a nova senha"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-1 w-full"
                :disabled="processing"
                data-test="reset-password-button"
            >
                <Spinner v-if="processing" />
                Redefinir senha
            </Button>
        </div>
```

- [ ] **Step 3: Rodar os testes**

```bash
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test --filter=PasswordResetTest
npm run types:check
```

Esperado: verde.

- [ ] **Step 4: Commit**

```bash
git add resources/js/pages/auth/ForgotPassword.vue resources/js/pages/auth/ResetPassword.vue
git commit -m "Telas de recuperacao de senha no design system e em portugues"
```

---

### Task 7: ConfirmPassword e VerifyEmail

**Files:**
- Modify: `resources/js/pages/auth/ConfirmPassword.vue`
- Modify: `resources/js/pages/auth/VerifyEmail.vue`

**Interfaces:**
- Consumes: o `PasswordInput` da Task 3 e o `PasskeyVerify` da Task 4.
- Produces: nada.

- [ ] **Step 1: `ConfirmPassword.vue` — `defineOptions` e template**

```ts
defineOptions({
    layout: {
        title: 'Confirmar senha',
        description:
            'Esta é uma área protegida. Confirme sua senha para continuar.',
    },
});
```

```vue
    <Head title="Confirmar senha" />

    <!-- @chisel-passkeys -->
    <PasskeyVerify
        :routes="{
            options: confirmOptions(),
            submit: confirmStore(),
        }"
        label="Confirmar com passkey"
        loading-label="Confirmando..."
        separator="Ou confirme com a senha"
    />
    <!-- @end-chisel-passkeys -->

    <Form v-bind="store.form()" reset-on-success v-slot="{ errors, processing }">
        <div class="space-y-5">
            <div>
                <label class="field-label" for="password">Senha</label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1"
                    required
                    autocomplete="current-password"
                    autofocus
                />
                <InputError :message="errors.password" />
            </div>

            <Button
                class="w-full"
                :disabled="processing"
                data-test="confirm-password-button"
            >
                <Spinner v-if="processing" />
                Confirmar senha
            </Button>
        </div>
    </Form>
```

Remover o import de `Label`, que fica sem uso.

- [ ] **Step 2: `VerifyEmail.vue` — `defineOptions` e template**

```ts
defineOptions({
    layout: {
        title: 'Verificação de e-mail',
        description:
            'Confirme seu e-mail pelo link que enviamos para você.',
    },
});
```

```vue
    <Head title="Verificação de e-mail" />

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-4 text-center text-sm font-medium text-success"
    >
        Enviamos um novo link de verificação para o seu e-mail.
    </div>

    <Form v-bind="send.form()" class="space-y-6 text-center" v-slot="{ processing }">
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            Reenviar e-mail de verificação
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            Sair
        </TextLink>
    </Form>
```

- [ ] **Step 3: Rodar os testes**

```bash
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test --filter="PasswordConfirmationTest|EmailVerificationTest|VerificationNotificationTest"
npm run types:check
```

Esperado: verde.

- [ ] **Step 4: Commit**

```bash
git add resources/js/pages/auth/ConfirmPassword.vue resources/js/pages/auth/VerifyEmail.vue
git commit -m "Confirmacao de senha e verificacao de e-mail no design system e em portugues"
```

---

### Task 8: TwoFactorChallenge

**Files:**
- Modify: `resources/js/pages/auth/TwoFactorChallenge.vue`

**Interfaces:**
- Consumes: o padrão das tasks anteriores.
- Produces: nada.

Esta tela é diferente das outras: o título e a descrição são **dinâmicos** (mudam conforme o usuário alterna entre código do app e código de recuperação), montados num computed e empurrados para o layout via `setLayoutProps`.

- [ ] **Step 1: Traduzir o computed dos textos**

O computed tem dois ramos. O do código de recuperação:

```ts
        return {
            title: 'Código de recuperação',
            description:
                'Informe um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas.',
            buttonText: 'usar o aplicativo autenticador',
        };
```

E o padrão, do aplicativo autenticador:

```ts
    return {
        title: 'Código de autenticação',
        description:
            'Informe o código gerado pelo seu aplicativo autenticador.',
        buttonText: 'usar um código de recuperação',
    };
```

> Confira o ramo certo antes de trocar: o texto do botão é o **destino** da alternância, não o estado atual. Quem está no código de recuperação vê "usar o aplicativo autenticador".

- [ ] **Step 2: Traduzir o template**

- `<Head title="Two-factor authentication" />` vira `<Head title="Autenticação em duas etapas" />`
- os dois `>Continue</Button>` viram `>Continuar</Button>`
- os dois `<span>or you can </span>` viram `<span>ou você pode </span>`
- o campo de código de recuperação passa a marcação nativa:

```vue
                <input
                    name="recovery_code"
                    type="text"
                    class="field-input"
                    placeholder="Digite o código de recuperação"
                    :autofocus="showRecoveryInput"
                    required
                />
```

Remover o import de `Input`, que fica sem uso. O `InputOTP` **não muda** — é o campo de 6 dígitos e já é próprio.

- [ ] **Step 3: Rodar os testes**

```bash
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test --filter=TwoFactorChallengeTest
npm run types:check
```

Esperado: verde.

- [ ] **Step 4: Commit**

```bash
git add resources/js/pages/auth/TwoFactorChallenge.vue
git commit -m "Desafio de duas etapas no design system e em portugues"
```

---

### Task 9: Varredura, verificação completa e documentação

**Files:**
- Modify: `docs/README.md` (linha da stack, se citar cadastro)
- Modify: `Obsidian/Desenvolvimento/ibpaz/visao-geral.md`
- Modify: `Obsidian/Desenvolvimento/ibpaz/frontend-vue.md`
- Modify: `Obsidian/Desenvolvimento/ibpaz/arquitetura-e-permissoes.md`

**Interfaces:**
- Consumes: todas as tasks anteriores.
- Produces: o fechamento.

- [ ] **Step 1: Varrer o que sobrou de inglês**

```bash
grep -rn "Log in\|Sign up\|Password\|Email address\|Continue\|Remember me" resources/js/pages/auth/ resources/js/layouts/auth/
```

Esperado: só ocorrências legítimas (nomes de atributo como `autocomplete="current-password"`, `name="password"`). Qualquer **texto visível** em inglês é falha — corrija antes de seguir.

- [ ] **Step 2: Varrer referências órfãs ao cadastro**

```bash
grep -rn "register" resources/js/ --include=*.vue --include=*.ts | grep -v "PasskeyRegister\|usePasskeyRegister\|ChartJS.register\|routes/"
```

Esperado: nenhuma saída. As exclusões são os falsos positivos conhecidos.

- [ ] **Step 3: Verificação completa**

```bash
npm run build
npm run types:check
npm run lint:check
npm run format:check
npm test
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" vendor/bin/pint --test
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" vendor/bin/phpstan analyse --memory-limit=1G --no-progress
"/c/Users/creci.com/.config/herd/bin/php84/php.exe" artisan test
```

O `npm run build` vem primeiro de propósito: é ele que regenera `resources/js/routes` pelo Wayfinder, sem o `register`. Sem rodar o build antes, o `types:check` valida rotas velhas.

Esperado: tudo verde, suíte PHP com 243 testes (241 de antes, menos os 4 de registro, mais os 3 novos — confira o número real e registre).

- [ ] **Step 4: Atualizar a documentação**

Em `Obsidian/Desenvolvimento/ibpaz/`:

- `visao-geral.md`: registrar que o cadastro público foi desligado e **como religar** (descomentar `Features::registration()` no `config/fortify.php`; os marcadores `@chisel-registration` são o mecanismo do Chisel).
- `frontend-vue.md`: o layout de auth virou split; `AuthCardLayout` e `AuthSimpleLayout` foram removidos; `PasswordInput` migrou para input nativo com `.field-input` e por quê.
- `arquitetura-e-permissoes.md`: usuário só nasce pelo módulo de Usuários; a rota `/` redireciona.

Registrar também a **tarefa seguinte já identificada**: `settings/Profile.vue`, `settings/Security.vue`, `settings/Appearance.vue`, `components/DeleteUser.vue` e `components/Heading.vue` continuam como starter kit (zero classes do design system).

- [ ] **Step 5: Commit**

> **As notas do Obsidian ficam fora deste repositório.** O repo do `ibpaz` tem raiz em
> `Aplicativos/ibpaz`; `Obsidian/` está acima dela. Editar os arquivos normalmente — mas
> `git add ../../Obsidian/...` falha com "outside repository". O commit leva só `docs/`.

```bash
git add docs/
git commit -m "Documenta o fim do cadastro publico e o novo layout de auth"
```

---

## Notas para quem executa

- **Não faça push.** O push dispara build e deploy no EasyPanel; quem decide isso é o dono do projeto.
- **Se um dos 6 testes de auth existentes quebrar**, pare. Eles são a rede de segurança: a mudança é visual e de texto, então quebra significa que algo saiu do escopo.
- **A tabela de tradução do spec não é exaustiva.** Ela veio de uma extração por padrão de busca. Varra cada arquivo.
- **Dark mode** precisa continuar funcionando: teste as telas com a classe `.dark` no `<html>`.
