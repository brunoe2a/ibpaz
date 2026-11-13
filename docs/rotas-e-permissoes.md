# Rotas e permissões

## O catálogo

Uma permissão por módulo e ação, no formato `{modulo}.{acao}`. O catálogo vive em
`app/Support/Permissoes.php` — módulo novo entra ali e o seeder cria as quatro permissões.

**Módulos (17):** `usuarios`, `congregacoes`, `membros`, `pre-cadastros`, `visitantes`, `batismo`,
`transferencias`, `departamentos`, `manutencao`, `cozinha`, `calendario`, `eventos`, `portaria`,
`galeria`, `comunicacao`, `whatsapp`, `relatorios`.

**Ações (4):** `visualizar`, `cadastrar`, `editar`, `deletar`. Módulo pode ter ações além dessas, em
`Permissoes::ACOES_EXTRAS`, como `comunicacao.enviar`.

São 69 permissões. O `PermissionSeeder` é idempotente e roda em todo deploy.

## Os papéis

| Papel | O que pode |
|---|---|
| **Administrador** | tudo, menos os módulos restritos que não o incluem |
| **Pastor** | tudo, menos apagar usuários — quem some com conta é o administrador — e os módulos restritos que não o incluem |
| **Secretaria** | CRUD completo em membros, **pré-cadastros**, visitantes, batismo, transferências, calendário, eventos, portaria, galeria e comunicação; **leitura** no resto |
| **Líder de departamento** | ler membros, ler e editar departamentos, ler relatórios, comunicação para o próprio departamento |
| **Portaria** | ver a portaria e registrar entradas |
| **Recepção** | ver e cadastrar visitantes, registrar visita e contato |
| **Membro** | nenhuma permissão de módulo: entra só no portal, pelo vínculo com a ficha |

`pre-cadastros` entra no CRUD completo da secretaria porque aprovar ficha nova é,
literalmente, o trabalho dela — o administrador aprova também, por herdar tudo. **O líder de
departamento não recebe nem `pre-cadastros.visualizar`**: ao contrário dos outros módulos, onde
ele tem ao menos leitura, a fila fica de fora por completo — é fila de dado pessoal ainda não
confirmado, não uma listagem operacional do departamento.

Papel é atribuído ao usuário; o **recorte de congregação** é separado disso e vem do campo
`congregacao_id` do usuário. Usuário sem congregação vê a igreja inteira.

### Módulos restritos

Módulo novo em `MODULOS` herda sozinho: tudo para administrador e pastor, leitura para a secretaria.
`Permissoes::MODULOS_RESTRITOS` tira da herança o que não pode vir assim, e só os papéis listados
recebem:

| Módulo | Quem recebe |
|---|---|
| `gabinete` | pastor |
| `contribuicoes` | administrador |
| `financeiro` | administrador e pastor |
| `whatsapp` | administrador |

`gabinete`, `contribuicoes` e `financeiro` ainda não existem em `MODULOS`, e a regra não concede nada até lá. A matriz completa de papel
por módulo está em `tests/Feature/Usuarios/MatrizDePermissoesTest.php`: módulo novo sem linha nela
derruba o teste.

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

127 rotas nomeadas. `php artisan route:list --except-vendor` mostra a lista viva; o resumo por
módulo:

### Membros
`membros.index` · `membros.create` · `membros.store` · `membros.show` · `membros.edit` ·
`membros.update` · `membros.destroy` · `membros.status` · `membros.ficha` (PDF) ·
`membros.exportar` (Excel)

### Pré-cadastros

Seis rotas internas, todas atrás do grupo padrão (`auth`, `verified`, `usuario.ativo`,
`throttle:escrita`) mais a permissão do módulo:

| Rota | Middleware |
|---|---|
| `pre-cadastros.index` | `permission:pre-cadastros.visualizar` |
| `pre-cadastros.foto` | `permission:pre-cadastros.visualizar` |
| `pre-cadastros.show` | `permission:pre-cadastros.visualizar` |
| `pre-cadastros.lote` | `permission:pre-cadastros.editar` |
| `pre-cadastros.aprovar` | `permission:pre-cadastros.editar` |
| `pre-cadastros.recusar` | `permission:pre-cadastros.editar` |

`pre-cadastros.foto` fica registrada antes de `pre-cadastros.show` por leitura, não por
necessidade — as duas URIs têm número de segmentos diferentes
(`/pre-cadastros/{id}` vs. `/pre-cadastros/{id}/foto`), então o padrão do parâmetro de rota do
Laravel (que exclui `/`) já as distingue em qualquer ordem. Já `pre-cadastros.lote` **precisa**
vir antes de `pre-cadastros.aprovar`: invertida, o Laravel casaria `lote` como se fosse o
`{preCadastro}` da rota de aprovar, e a rota de lote nunca seria alcançada.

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

`/agenda/series` cria e encerra séries; `/agenda/{programacao}/responsaveis` mantém a escala. Pedem os
módulos `agenda.cadastrar` e `agenda.editar`.

### Tarefas

`/tarefas` não exige o módulo, porque o escopo está em `Tarefa::visiveisPara`. Criar pede
`tarefas.cadastrar`. Editar vale para responsável, criador ou `tarefas.editar`. Remover, para criador ou
`tarefas.deletar`. Secretaria tem CRUD dos dois módulos novos.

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

### Financeiro

Tudo sob `/financeiro`. Telas com `financeiro.visualizar`; escrita com `financeiro.cadastrar`, `editar` e `deletar`. Fechar e reabrir pedem `financeiro.fechar`. Escrever na contagem e em contribuição pede `contribuicoes.cadastrar`, porque a contagem traz envelope com nome. `/financeiro/contribuicoes`, recibo, informe e Excel pedem `contribuicoes.visualizar`.

Papéis novos: `tesoureiro` (`financeiro.*` e `contribuicoes.*`) e `conselho-fiscal` (só `financeiro.visualizar`). Fundos e a configuração do financeiro só mudam com `veTodasCongregacoes()`.

Contas a pagar, conciliação, orçamento, fornecedores e exportação seguem a mesma regra sob `/financeiro`. Aprovar conta e orçamento pede `financeiro.aprovar`. `/financeiro/relatorios/{relatorio}` pede `financeiro.visualizar`, e a central `/relatorios` abre com `relatorios.visualizar` ou `financeiro.visualizar`.

`/financeiro/contribuicoes-online` pede `contribuicoes.visualizar`; configurar e resolver pedem `contribuicoes.editar`. As rotas públicas `contribuicao.*` estão em `routes/publico.php`, com `noindex`, e as do portal em `/portal/contribuir` e `/portal/contribuicoes/*`.

### Infantil

Módulo restrito a administrador e pastor, com as ações extras `infantil.excepcional` e `infantil.exportar`. O papel `kids` tem só `visualizar` e `cadastrar`: entrada, saída, cadastro mínimo e chamado. Lista de crianças, ficha e salas pedem `infantil.editar`. A tela `/infantil/sessoes/{sessao}/checkin` libera câmera, e por isso se chega a ela por link comum. No portal, `/portal/filhos/*` parte do vínculo da ficha logada, e só o responsável principal altera.

### Escola Dominical

Módulo `ebd`, CRUD para a secretaria. `lider-departamento` tem visualizar, cadastrar e editar, mas o controller só deixa entrar quem lidera o departamento chamado EBD. Professor age só por `/portal/ebd/{classe}`.

### Pequenos grupos

Módulo `pequenos-grupos`, sob `/pgs`. Secretaria lê. `lider-departamento` tem CRUD, mas só passa quem lidera o departamento PG's (`RecorteDeLider`, que a EBD também usa). Líder, supervisor e coordenador agem por `/portal/pg/*`, pelo vínculo da ficha (`AcessoAoPg`). PG alheio dá 404.

| Rotas | Acesso |
|---|---|
| `GET /pgs/relatorios`, `/pgs/relatorios/{reuniao}`, `/pgs/participantes`, `/pgs/lideres` | `pequenos-grupos.visualizar` |
| `GET /pgs/{grupo}/reunioes/lancar` | `pequenos-grupos.cadastrar` |
| `PUT /pgs/temas/{tema}`, `/pgs/regioes/{regiao}`, `/pgs/participantes/{participante}/observacao` | `pequenos-grupos.editar` |
| `DELETE /pgs/temas/{tema}`, `/pgs/regioes/{regiao}` | `pequenos-grupos.deletar` |

Todas passam pelo recorte de `RecorteDeLider` e pela congregação do registro. Excel, consolidado e PDF de reunião usam `throttle:relatorios`.

## Gabinete pastoral

| Rotas | Acesso |
|---|---|
| `/gabinete`, `/gabinete/disponibilidade`, `/gabinete/atendimentos`, `/gabinete/acompanhamentos`, `/gabinete/pessoas/{tipo}/{id}` | `gabinete.visualizar`, e a Policy por registro |
| `/gabinete/secretaria` | `gabinete-agenda.*` |
| `/gabinete/transferencia` | papel administrador |
| `/portal/gabinete` | membro com ficha, só o próprio agendamento |

O administrador não recebe `gabinete` nem `gabinete-agenda`.

## Patrimônio

| Rotas | Acesso |
|---|---|
| `/patrimonio`, `/patrimonio/{bem}`, `/patrimonio/plaqueta/{plaqueta}`, `/patrimonio/relatorios/{relatorio}` | `patrimonio.visualizar`, com recorte de congregação e departamento |
| `POST /patrimonio` | `patrimonio.cadastrar` |
| tombamento, etiquetas, categorias, inventários, movimentos, anexos | `patrimonio.editar` |
| baixa e remoção | `patrimonio.deletar` |
| `POST /patrimonio/{bem}/venda` | `financeiro.cadastrar` |

Transferência entre congregações exige `CongregacaoPermitida` no destino e acesso ao bem na origem. A rota de conferência libera a câmera no `Permissions-Policy`.

## Reenvio de credencial

`eventos.inscricoes.reenviar-credencial` (POST), com `eventos.editar` e checagem de congregação. Só para
inscrição confirmada. Salva o e-mail informado e registra o reenvio no Activity Log.

## Portaria

| Rota | Método | Permissão |
|---|---|---|
| `portaria.index` (`/portaria`) | GET | `portaria.visualizar` |
| `portaria.show` (`/portaria/{evento}`) | GET | `portaria.visualizar` |
| `portaria.validar` | POST | `portaria.cadastrar` |
| `portaria.registrar` | POST | `portaria.cadastrar` |

O papel **Portaria** só tem essas duas permissões: serve para o voluntário da porta, que não vê
membros, financeiro nem o módulo de eventos. Secretaria, pastor e administrador também têm acesso.
Todas as rotas conferem a congregação do evento.

## Rotas públicas

`routes/publico.php` é o **único arquivo de rotas do sistema que roda sem `auth`** — tudo nele é
alcançável por qualquer pessoa na internet. Continua dentro do grupo `web` (sessão, CSRF,
`CabecalhosDeSeguranca`), porque o arquivo é incluído por `web.php`; o que falta é só o portão de
login. São dois grupos, o link de pré-cadastro e o link de inscrição em evento:

| Rota | Método | Limitador |
|---|---|---|
| `pre-cadastro.inicio` | GET | — |
| `pre-cadastro.identificar` | POST | `pre-cadastro-identificacao`: 5/hora por CPF **e** 10/hora por IP |
| `pre-cadastro.ficha` | GET | — |
| `pre-cadastro.enviar` | POST | `pre-cadastro-envio`: 3/hora por IP |
| `pre-cadastro.recibo` | GET | — |
| `inscricao-evento.evento` (`/inscricoes/{slug}`) | GET | — |
| `inscricao-evento.identificar` | POST | `evento-identificacao`: 5/hora por CPF **e** 60/hora por IP |
| `inscricao-evento.dados` | GET | — |
| `inscricao-evento.inscrever` | POST | `evento-inscricao`: 30/hora por IP |
| `inscricao-evento.acompanhar` (`/inscricao/{token}`) | GET | `evento-acompanhamento`: 60/min por IP |
| `inscricao-evento.pagar` (`/inscricao/{token}/pagar`) | POST | `evento-pagamento`: 10/hora por inscrição **e** 30/hora por IP |
| `webhooks.mercadopago` | POST | nenhum, autenticado por assinatura |

O teto de `pagar` existe porque a rota aceita token de cartão sem login: sem ele, a tela serviria
para testar cartões roubados. O grupo de eventos leva o middleware `noindex`. O webhook é a única rota fora do grupo `web`: sem
sessão e sem CSRF, porque quem chama é o Mercado Pago.

Na área autenticada entrou `eventos.inscricao-publica.atualizar` (PUT), com `eventos.editar`.

Os limitadores estão em `FortifyServiceProvider::configureRateLimiting()`. Detalhe de segurança
— por que o teto de `identificar` é chaveado por CPF, por que os cabeçalhos `X-RateLimit-*` são
escondidos nessa rota, e os riscos residuais aceitos — está em
[Segurança — Superfície pública](seguranca.md#superfície-pública).

## Galeria

Módulo `galeria`, com as quatro ações. Secretaria tem tudo; líder de departamento e portaria não têm nada.

| Rota | Método | Permissão |
|---|---|---|
| `albuns.index`, `albuns.show` | GET | `galeria.visualizar` |
| `albuns.fotos.arquivo` (`/albuns/{album}/fotos/{foto}/arquivo/{tamanho}`) | GET | `galeria.visualizar` |
| `albuns.store`, `albuns.fotos.store`, `albuns.fotos.rostos` | POST | `galeria.cadastrar` |
| `albuns.update` | PUT | `galeria.editar` |
| `albuns.sugestoes.confirmar`, `albuns.fotos.capa`, `albuns.fotos.vinculos.store` | POST | `galeria.editar` |
| `albuns.fotos.vinculos.update` | PATCH | `galeria.editar` |
| `albuns.destroy`, `albuns.fotos.destroy` | DELETE | `galeria.deletar` |
| `reconhecimento-facial.index`, `.foto`, `.rosto` | GET, GET, POST | `galeria.editar` |
| `eventos.album` | POST | `galeria.cadastrar` |
| `membros.portal`, `membros.reconhecimento-facial` | POST | `membros.editar` |

Foto, envio e análise saem do limite `escrita` e usam `galeria` (1.200/min por usuário ou IP): uma tela de álbum pede dezenas de miniaturas, e cada foto da fila faz dois POSTs. Toda rota confere a congregação do álbum, e foto de outro álbum dá 404 por `scopeBindings`.

## Portal do membro

Papel `membro`, sem nenhuma permissão de módulo. O acesso vale pelo `users.membro_id`, conferido no middleware `membro.vinculado`, e por isso um pastor com ficha também tem portal. Nenhuma rota recebe id de membro.

| Rota | Método |
|---|---|
| `portal.index` (`/portal`) | GET |
| `portal.reconhecimento-facial` | PUT |
| `portal.fotos.arquivo` (`/portal/fotos/{foto}/{tamanho}`) | GET |
| `portal.fotos.nao-sou-eu` | POST |

Quem é só membro cai no portal ao abrir o dashboard.

## Galeria pública

Em `routes/publico.php`, com `noindex`. Pública por link, fora do sitemap.

| Rota | Observação |
|---|---|
| `galeria.index` (`/galeria`) | Link para colocar no site. Lista álbuns publicados com foto |
| `galeria.album` (`/galeria/{slug}`) | Link de um álbum, com preview no WhatsApp |
| `galeria.foto` (`/galeria/{slug}/fotos/{foto}/{tamanho}`) | Fora do grupo `web`, sem sessão. Só álbum publicado |

O `X-Frame-Options: DENY` continua valendo: o site da igreja usa link, não `iframe`.

## Site

Módulo `site`, com as quatro ações, que alimenta a API do site da igreja. Administrador e pastor têm tudo. A secretaria tem o CRUD completo, porque banner, liderança e textos são trabalho dela. Líder de departamento e portaria não têm nada no módulo, e por isso o líder de departamento não consegue mais publicar o próprio ministério no site: pede à secretaria.

A congregação aberta vem de `?congregacao=` e o controller confere o alcance do usuário. Banner ou líder de outra congregação dá 404.

| Rota | Método | Permissão |
|---|---|---|
| `site.configuracao.edit` (`/site/configuracao`), `site.banners.index`, `site.lideranca.index` | GET | `site.visualizar` |
| `site.banners.store`, `site.lideranca.store` | POST | `site.cadastrar` |
| `site.configuracao.update` | PUT | `site.editar` |
| `site.banners.update`, `site.lideranca.update` | PUT | `site.editar` |
| `site.banners.destroy`, `site.lideranca.destroy` | DELETE | `site.deletar` |
| `departamentos.site` (`/departamentos/{departamento}/site`) | PUT | `site.editar` e alcance da congregação do departamento |
| `site.tokens.store`, `site.tokens.revogar` | POST | `site.editar` e `User::veTodasCongregacoes()` |

O token da API vale para todas as congregações, então gerar e revogar exige, além da permissão, perfil que vê todas elas (administrador, pastor ou usuário sem congregação). Quem fica preso a uma filial recebe 403. A lista de tokens só vai para a tela de quem pode gerá-los, e o texto do token existe uma vez, no retorno de `site.tokens.store`.

## API do site

Em `routes/api.php`, sob `/api/site/v1`, fora do grupo `web`: sem sessão, sem CSRF e sem Inertia. Todas são `GET`. Cada uma tem o nome `api.site.*`. Contrato completo, parâmetros e exemplos em [API do site](api-site.md).

| Rota | Nome | Middlewares específicos |
|---|---|---|
| `/congregacoes` | `api.site.congregacoes` | `site.token` |
| `/institucional`, `/banners`, `/lideranca`, `/ministerios`, `/pequenos-grupos`, `/programacao-semanal` | `api.site.{nome}` | `site.token`, `site.congregacao` |
| `/agenda`, `/agenda/{programacao}` (só dígitos) | `api.site.agenda`, `api.site.agenda.show` | `site.token`, `site.congregacao` |
| `/imagens/{uuid}` | `api.site.imagem` | só `throttle:site-imagens`, sem token |

O grupo passa por `site.resposta` (cache privado de 5 minutos e `noindex`), `throttle:site-api` e `site.token` (header Bearer, hash conferido em `site_tokens`). Os limitadores `site-api` (600 por minuto por token ativo, 60 por IP sem token válido) e `site-imagens` (1200 por minuto por IP) estão em `FortifyServiceProvider`. Erros 401, 404, 405, 422 e 429 saem em JSON em português, tratados em `bootstrap/app.php`. O CORS fica em `config/cors.php`, lendo `SITE_ORIGENS`.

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
