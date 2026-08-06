# Rotas e permissões

## O catálogo

Uma permissão por módulo e ação, no formato `{modulo}.{acao}`. O catálogo vive em
`app/Support/Permissoes.php` — módulo novo entra ali e o seeder cria as quatro permissões.

**Módulos (11):** `usuarios`, `congregacoes`, `membros`, `batismo`, `transferencias`,
`departamentos`, `manutencao`, `cozinha`, `calendario`, `eventos`, `relatorios`.

**Ações (4):** `visualizar`, `cadastrar`, `editar`, `deletar`.

São 44 permissões. O `PermissionSeeder` é idempotente e roda em todo deploy.

## Os papéis

| Papel | O que pode |
|---|---|
| **Administrador** | tudo |
| **Pastor** | tudo, menos apagar usuários — quem some com conta é o administrador |
| **Secretaria** | CRUD completo em membros, batismo, transferências, calendário e eventos; **leitura** no resto |
| **Líder de departamento** | ler membros, ler e editar departamentos, ler relatórios |

Papel é atribuído ao usuário; o **recorte de congregação** é separado disso e vem do campo
`congregacao_id` do usuário. Usuário sem congregação vê a igreja inteira.

## Como a proteção é aplicada

```php
Route::middleware(['auth', 'verified', 'usuario.ativo', 'throttle:escrita'])->group(function () {
    Route::prefix('membros')->name('membros.')->group(function () {
        Route::get('/', [MembroController::class, 'index'])
            ->middleware('permission:membros.visualizar')->name('index');
        Route::post('/', [MembroController::class, 'store'])
            ->middleware('permission:membros.cadastrar')->name('store');
        // ...
    });
});
```

Middlewares que valem para o sistema todo:

| Middleware | Faz |
|---|---|
| `auth`, `verified` | sessão válida e e-mail verificado |
| `usuario.ativo` | derruba na hora quem foi desativado — sem esperar a sessão expirar |
| `permission:{modulo}.{acao}` | a autorização de verdade |
| `throttle:escrita` | 120 requisições/min por usuário |
| `throttle:relatorios` | 30/min — cada PDF monta o documento inteiro na memória |
| `CabecalhosDeSeguranca` | CSP com nonce, HSTS, X-Frame-Options, nosniff |

## As rotas

115 rotas nomeadas. `php artisan route:list --except-vendor` mostra a lista viva; o resumo por
módulo:

### Membros
`membros.index` · `membros.create` · `membros.store` · `membros.show` · `membros.edit` ·
`membros.update` · `membros.destroy` · `membros.status` · `membros.ficha` (PDF) ·
`membros.exportar` (Excel)

### Batismo
`batismo.index` · `batismo.create` · `batismo.store` · `batismo.edit` · `batismo.update` ·
`batismo.destroy` · `batismo.registrar` · `batismo.ficha` (PDF)
`turmas-batismo.store` · `.show` · `.update` · `.destroy` · `.aulas.store` · `.aulas.destroy` ·
`.chamada` · `.batizar`

### Transferências
`transferencias.index` · `transferencias.saida` · `transferencias.carta` (PDF)

### Congregações
`congregacoes.index` · `.store` · `.update` · `.destroy`

### Departamentos
`departamentos.index` · `.show` · `.store` · `.update` · `.destroy` ·
`departamentos.participantes.store` · `.participantes.saida` · `departamentos.exportar` (Excel)

### Manutenção
`manutencao.index` · `.show` · `.store` · `.update` · `.destroy` · `.mover` ·
`manutencao.anexos.store` · `.anexos.destroy` · `manutencao.setores.store` · `.setores.update` ·
`.setores.destroy` · `manutencao.exportar` (Excel)

### Cozinha
`cozinha.index` · `.store` · `.update` · `.destroy` · `cozinha.sugestao-equipe` ·
`cozinha.pdf`

### Calendário
`calendario.index` · `.store` · `.update` · `.destroy` · `calendario.pdf`

### Eventos
`eventos.index` · `.show` · `.store` · `.update` · `.destroy`
`eventos.equipes.*` · `eventos.inscricoes.*` · `eventos.cardapios.*` · `eventos.compras.*` ·
`eventos.cantina.*` · `eventos.movimentos.*` · `eventos.presencas.*`
`eventos.financeiro.pdf` · `eventos.inscritos.exportar`

### Relatórios
`relatorios.index` · `relatorios.membros.excel` · `.membros.aniversariantes` ·
`.membros.por-departamento` · `.membros.sem-departamento` · `.membros.entradas-e-saidas` ·
`.batismo.turmas` · `.batismo.batizados` · `.manutencao.por-setor` · `.eventos.consolidado`

### Usuários e conta
`usuarios.index` · `.store` · `.update` · `.destroy` · `usuarios.status` ·
`usuarios.redefinir-senha`
`profile.edit` · `profile.update` · `security.edit` · `user-password.update`

### Dashboard
`dashboard` (aceita `?congregacao_id=` para quem vê todas)

## No frontend

As rotas chegam tipadas pelo Wayfinder:

```ts
import * as membrosRoutes from '@/routes/membros';

router.get(membrosRoutes.show.url(membro.id));
```

Regenerar depois de mexer em rotas:

```bash
php artisan wayfinder:generate --with-form
```

O `--with-form` não é opcional — sem ele os helpers `.form` que o starter kit usa somem.
