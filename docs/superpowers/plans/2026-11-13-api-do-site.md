# API do Site — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** O ibpaz passa a gerenciar o conteúdo do site institucional e entrega tudo por uma API pública de leitura em `/api/site/v1`.

**Architecture:** Rotas em `routes/api.php`, fora do grupo `web`, com controllers finos em `app/Http/Controllers/Site/Api/` e API Resources que listam campo por campo o que sai. Um middleware exige `Authorization: Bearer {token}` (tabela `site_tokens`, só hash), outro resolve a congregação (padrão: sede) e outro aplica cache HTTP e `X-Robots-Tag`. O conteúdo que o sistema ainda não tem ganha três tabelas novas (`site_configuracoes`, `site_banners`, `site_lideres`) e colunas de vitrine em `departamentos`, editados por um módulo de permissão novo `site`.

**Tech Stack:** Laravel 13 · PHP 8.4 · Vue 3 `<script setup>` + TypeScript · Inertia v3 · Tailwind v4 · MySQL 8 (produção) / SQLite in-memory (testes) · Spatie Permission · Spatie Activitylog · mews/purifier

**Spec:** `docs/superpowers/specs/2026-11-13-api-do-site-design.md`

## Global Constraints

- **Idioma:** código, comentário, validação, texto de tela e chaves do JSON em pt-BR. Comentário explica o porquê.
- **PHP no bash:** `PHP="/c/Users/creci.com/.config/herd/bin/php84/php.exe"`. No PowerShell, `php` do Herd resolve.
- **Testes são classes PHPUnit:** `namespace Tests\Feature\Site;`, `class XTest extends TestCase`, `use RefreshDatabase;` (mais `CriaUsuariosComPapel` nas telas de gestão), métodos `test_nome_em_snake_case(): void`.
- **Banco de teste é SQLite in-memory.** Migration precisa rodar em SQLite e MySQL.
- **Testes por task:** só os do arquivo da task (`php artisan test --filter=...`). A suíte completa (`composer test`) roda uma vez, no fim, depois de perguntar ao Bruno (regra do `CLAUDE.md` da raiz).
- **PHPStan nível 7, zero erros.** Array com shape em `@param`/`@return`.
- **Componentes de tela:** `SimpleSelect`/`SearchableSelect`, `CheckboxField`, `RadioField`, `RichTextField`, `ArquivoField`, `Modal`, `PageHero`, `useSwal`. Nunca controle nativo. Ícones de `lucide-vue-next` (o ibpaz ainda não migrou).
- **Permissão sempre na rota** (`permission:site.{acao}`), e `CongregacaoPermitida` em todo `congregacao_id` recebido.
- **Texto rico** passa por `App\Support\TextoRico::limpar()` na gravação.
- **Upload de imagem** só por `ImagemDoSite` (Task 2). Nunca URL do bucket.
- **Versão:** `config/app.php` → `'versao'` sobe de `1.20.1` para `1.21.0` na Task 1, no mesmo commit. As demais tasks não sobem.
- **Branch:** `feature/api-do-site` a partir do `dev`. O `dev` local tem alterações não commitadas que não são deste trabalho (`CONTEXT.md`, `Dockerfile`, comandos). Perguntar ao Bruno antes de criar o branch, ou usar um workspace do Herd.
- **`git push` e `git merge` exigem confirmação.**
- **Nunca sai na API:** programação `interna`, `endereco`/`lat`/`lng`/anfitrião de PG, telefone de líder, nada de membro além de nome.

## Review Focus

1. Congregação passada como texto, negativo ou de filial inativa → 404 JSON, nunca 500 nem a sede por engano. Teste na Task 1.
1. Token com espaço sobrando, em minúsculas no `bearer`, revogado ou enviado como `?token=` na URL → 401 nos três últimos casos, aceito só no header. Teste na Task 1.
2. Requisição com `Origin` de outro domínio → resposta sem `Access-Control-Allow-Origin`. Teste na Task 1.
3. `?inicio=2026-13-40` ou intervalo de 400 dias na agenda → 422 com mensagem em pt-BR, sem consulta pesada. Teste na Task 6.
4. Série mensal com duas semanas e hora diferente (DEJOCA 20h na 1ª e 19h na 3ª) → dois itens, sem fundir horários diferentes. Teste na Task 7.
5. Banner com `fim_em` ontem ou imagem apagada do disco → some da lista / imagem 404, sem quebrar o resto. Teste na Task 3.

---

## File Structure

**Rotas:** `routes/api.php` (novo, só a API do site), registro em `bootstrap/app.php`. Gestão em `routes/ibpaz.php`, grupo `site`.

**Infra da API** (`app/Http/Middleware/`): `ResolverCongregacaoDoSite`, `RespostaDoSite`. Limitador `site-api` em `FortifyServiceProvider::configureRateLimiting()`. `config/cors.php` publicado.

**Imagens:** `app/Services/ImagemDoSite.php`.

**Models:** `SiteConfiguracao`, `SiteBanner`, `SiteLider`. Colunas novas em `Departamento` e `DepartamentoLider`.

**API** (`app/Http/Controllers/Site/Api/`): `CongregacoesController`, `InstitucionalController`, `BannersController`, `LiderancaController`, `MinisteriosController`, `PequenosGruposController`, `ProgramacaoSemanalController`, `AgendaController`, `ImagemController`. Resources em `app/Http/Resources/Site/`.

**Regra de agrupamento:** `app/Services/Site/GradeSemanal.php`.

**Gestão** (`app/Http/Controllers/Site/`): `ConfiguracaoController`, `BannerController`, `LiderController`. Requests em `app/Http/Requests/Site/`. Telas em `resources/js/pages/Site/`: `Configuracao.vue`, `Banners.vue`, `Lideranca.vue`. Card `resources/js/components/departamentos/VitrineNoSite.vue` na tela `Departamentos/Show.vue`.

**Testes:** `tests/Feature/Site/`.

**Docs:** `docs/api-site.md`, `docs/rotas-e-permissoes.md`, notas do Obsidian.

---

### Task 1: Fundação da API, token e lista de congregações

**Files:**
- Create: `routes/api.php`, migration `2026_11_13_000050_create_site_tokens_table.php`, `app/Models/SiteToken.php`, `app/Http/Middleware/AutenticarTokenDoSite.php`, `app/Http/Middleware/ResolverCongregacaoDoSite.php`, `app/Http/Middleware/RespostaDoSite.php`, `app/Console/Commands/GerarTokenDoSite.php`, `app/Http/Controllers/Site/Api/CongregacoesController.php`, `app/Http/Resources/Site/CongregacaoResource.php`, `config/cors.php`
- Modify: `bootstrap/app.php` (withRouting `api:` + aliases `site.token`, `site.congregacao`, `site.resposta`), `app/Providers/FortifyServiceProvider.php` (limitador), `.env.example` (`SITE_ORIGENS`), `config/app.php` (versão 1.21.0)
- Test: `tests/Feature/Site/FundacaoDaApiTest.php`, `tests/Feature/Site/TokenDoSiteTest.php`

**Schema `site_tokens`:** `nome` string(80), `token_hash` char(64) unique, `ultimo_uso_em` timestamp null, `revogado_em` timestamp null, `criado_por` foreignId null → users (nullOnDelete), timestamps. Model com `LogsActivity` (`log_name: site`), sem nunca registrar o hash no log.

**Interfaces:**
- Produces: `SiteToken::gerar(string $nome, ?User $autor = null): array{token: SiteToken, texto: string}` (texto = 48 caracteres de `Str::random`, guardado só como `hash('sha256', ...)`); `SiteToken::revogar(): void`; scope `ativos()`. Alias `site.token`; alias `site.congregacao` que grava a `Congregacao` em `$request->attributes->get('congregacao')`; helper `App\Http\Middleware\ResolverCongregacaoDoSite::da(Request $request): Congregacao`; grupo de rotas `Route::prefix('site/v1')->name('api.site.')->middleware(['site.resposta', 'throttle:site-api', 'site.token'])`. Comando `php artisan ibpaz:site-token {nome}` imprime o token uma vez.

- [ ] **Step 1: Testes que falham**

```php
public function test_lista_so_congregacoes_ativas(): void
// sede ativa + filial inativa → getJson('/api/site/v1/congregacoes')
// assertOk, assertJsonCount(1, 'data'), assertJsonPath('data.0.tipo', 'sede')
// assertJsonStructure(['data' => [['id', 'nome', 'tipo', 'cidade', 'estado']]])

public function test_resposta_tem_cache_publico_e_noindex_e_nao_abre_sessao(): void
// assertHeader('Cache-Control', 'max-age=300, private'); assertHeader('X-Robots-Tag', 'noindex, nofollow')
// assertCookieMissing(config('session.cookie'))

public function test_cors_libera_so_a_origem_do_site(): void
// config(['cors.allowed_origins' => ['https://ibpaz.kinghost.net']])
// withHeader('Origin', 'https://ibpaz.kinghost.net') → assertHeader('Access-Control-Allow-Origin', 'https://ibpaz.kinghost.net')
// withHeader('Origin', 'https://outro.com') → assertHeaderMissing('Access-Control-Allow-Origin')

public function test_congregacao_invalida_responde_404_em_json(): void
// rota de teste registrada no próprio teste com middleware site.congregacao
// ?congregacao=abc, ?congregacao=-1, ?congregacao={filial inativa} → assertNotFound + assertJsonStructure(['message'])
// sem parâmetro → resolve a sede

// TokenDoSiteTest
public function test_sem_token_ou_com_token_invalido_responde_401_em_json(): void
// sem header → 401 + assertJsonPath('message', 'Token de acesso ausente ou inválido.'); 'Bearer xyz' → 401

public function test_token_valido_libera_e_marca_ultimo_uso(): void
// ['texto' => $t] = SiteToken::gerar('Site KingHost'); withToken($t) → 200; ultimo_uso_em preenchido

public function test_token_revogado_responde_401(): void

public function test_token_na_query_string_nao_vale(): void
// getJson('/api/site/v1/congregacoes?token='.$t) → 401

public function test_banco_guarda_so_o_hash(): void
// assertDatabaseMissing('site_tokens', ['token_hash' => $t]); token_hash === hash('sha256', $t)

public function test_preflight_cors_aceita_o_header_authorization(): void
// OPTIONS com Origin permitida e Access-Control-Request-Headers: authorization → 204 e Allow-Headers contém authorization

public function test_comando_gera_token_e_mostra_uma_vez(): void
// artisan('ibpaz:site-token', ['nome' => 'Site'])->expectsOutputToContain('guarde')->assertSuccessful(); 1 linha em site_tokens
```

Os testes da `FundacaoDaApiTest` mandam um token válido (`withToken`) criado no `setUp`.

- [ ] **Step 2:** `php artisan test --filter="FundacaoDaApiTest|TokenDoSiteTest"` → FAIL (rota inexistente).

- [ ] **Step 3: Implementar**
  - `bootstrap/app.php`: `api: __DIR__.'/../routes/api.php'` (prefixo padrão `api`). O grupo `api` não recebe `CabecalhosDeSeguranca` nem sessão.
  - `routes/api.php`: grupo do Interfaces + `GET congregacoes` (`api.site.congregacoes`).
  - `AutenticarTokenDoSite`: lê só `$request->bearerToken()`, compara pelo hash (consulta por `token_hash` com `revogado_em` nulo), grava `ultimo_uso_em` no máximo uma vez por minuto por token (evita uma escrita por requisição). Falha → `response()->json(['message' => 'Token de acesso ausente ou inválido.'], 401)`.
  - `RespostaDoSite`: `Cache-Control: private, max-age=300` (o token torna a resposta pessoal; cache compartilhado não pode guardá-la) e `X-Robots-Tag: noindex, nofollow` em resposta 200.
  - `config/cors.php`: `allowed_headers => ['Authorization', 'Accept', 'Content-Type']`, `allowed_methods => ['GET', 'OPTIONS']`.
  - `ResolverCongregacaoDoSite`: `congregacao` ausente → sede ativa; presente → `ctype_digit` e `ativa = true`, senão `abort(404)`.
  - Limitador `site-api`: `Limit::perMinute(120)->by($request->ip())`.
  - `php artisan config:publish cors`; `paths => ['api/*']`, `allowed_methods => ['GET']`, `allowed_origins => array_filter(explode(',', (string) env('SITE_ORIGENS', '')))`.
  - Versão `1.21.0`.

- [ ] **Step 4:** `php artisan test --filter=FundacaoDaApiTest` → PASS.
- [ ] **Step 5: Commit** `feat(site): fundação da API do site e lista de congregações`

### Task 2: Imagens do site

**Files:**
- Create: `app/Services/ImagemDoSite.php`, `app/Http/Controllers/Site/Api/ImagemController.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Site/ImagemDoSiteTest.php`

**Interfaces:**
- Produces: `ImagemDoSite::guardar(UploadedFile $arquivo, int $ladoMaximo = 1920): ?string` (devolve UUID), `ImagemDoSite::substituir(?UploadedFile $nova, ?string $anterior, int $ladoMaximo = 1920): ?string`, `ImagemDoSite::apagar(?string $uuid): void`, `ImagemDoSite::url(?string $uuid): ?string` (rota absoluta `api.site.imagem`). Arquivo em `{config('ibpaz.storage.prefixo')}/site/{uuid}.jpg`.

- [ ] **Step 1: Testes que falham**

```php
public function test_guarda_como_jpeg_com_nome_uuid(): void
// Storage::fake(config('filesystems.default')); UploadedFile::fake()->image('x.png', 3000, 2000)
// uuid casa Str::isUuid; arquivo existe em ibpaz/site/{uuid}.jpg; getimagesize do conteúdo → largura 1920

public function test_recusa_arquivo_que_nao_e_imagem(): void
// UploadedFile::fake()->create('a.pdf', 10, 'application/pdf') → guardar devolve null

public function test_serve_imagem_com_cache_imutavel(): void
// getJson(route('api.site.imagem', $uuid)) → assertOk, Content-Type image/jpeg, Cache-Control contém 'immutable'

public function test_imagem_inexistente_ou_nome_invalido_da_404(): void
// UUID aleatório → 404; '../../.env' → 404 (whereUuid)
```

- [ ] **Step 2:** `--filter=ImagemDoSiteTest` → FAIL.
- [ ] **Step 3: Implementar** com `RecodificadorDeImagem::recodificar($arquivo->getRealPath(), $ladoMaximo, 82)`, no mesmo molde de `ComunicacaoController::imagem()`. Rota `GET imagens/{uuid}` com `whereUuid` e `withoutMiddleware(['site.resposta', 'site.token'])`: `<img src>` não manda header, e o UUID já é imprevisível. Cache próprio de 1 ano, `public`.
- [ ] **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(site): imagens do site servidas pelo backend`

### Task 3: Configuração, banners e liderança (banco, gestão e API)

**Files:**
- Create: migration `2026_11_13_000100_create_site_tables.php`; models `SiteConfiguracao`, `SiteBanner`, `SiteLider`; controllers de gestão `Site/ConfiguracaoController`, `Site/BannerController`, `Site/LiderController`; requests `Site/ConfiguracaoRequest`, `Site/BannerRequest`, `Site/LiderRequest`; API `InstitucionalController`, `BannersController`, `LiderancaController` + resources `InstitucionalResource`, `BannerResource`, `LiderResource`; telas `Site/Configuracao.vue`, `Site/Banners.vue`, `Site/Lideranca.vue`
- Modify: `app/Support/Permissoes.php` (módulo `site` em `MODULOS`, depois de `galeria`), `routes/ibpaz.php`, `routes/api.php`, `resources/js/components/AppSidebar.vue` (item "Site" com os três subitens, `can('site.visualizar')`)
- Test: `tests/Feature/Site/GestaoDoSiteTest.php`, `tests/Feature/Site/InstitucionalApiTest.php`

**Schema:**

| Tabela | Colunas |
|---|---|
| `site_configuracoes` | `congregacao_id` (unique, cascade), `apresentacao` text null (HTML limpo), `missao` text null, `visao` text null, `valores` json null (`list<{titulo, texto}>`), `notas` json null (mesmo formato), `whatsapp` string(13) null, `instagram_url`, `facebook_url`, `youtube_url`, `grupo_whatsapp_url`, `mapa_url` string null, `latitude`/`longitude` decimal(10,7) null, `pix_tipo` string(10) null (`email`, `cnpj`, `telefone`, `aleatoria`), `pix_chave` string null, `pix_recebedor` string null, `cnpj` string(14) null, `pix_qr_imagem` uuid null, `pg_coordenacao_nome` string null, `pg_coordenacao_whatsapp` string(13) null, `pg_texto` string null, timestamps |
| `site_banners` | `congregacao_id`, `rotulo` string(60) null, `titulo` string(120), `texto` string(300) null, `botao_texto` string(40) null, `botao_url` string null, `imagem` uuid, `ordem` unsignedSmallInteger default 0, `ativo` bool default true, `inicio_em`/`fim_em` date null, timestamps; índice `(congregacao_id, ativo, ordem)` |
| `site_lideres` | `congregacao_id`, `membro_id` null (nullOnDelete), `nome` string, `cargo` string(80), `descricao` string(300) null, `foto` uuid null, `instagram` string(60) null, `ordem` unsignedSmallInteger default 0, `ativo` bool default true, timestamps |

Os três models com `LogsActivity` (`log_name: site`).

**Rotas de gestão** (grupo autenticado de `routes/ibpaz.php`):

| Método | URI | Nome | Permissão |
|---|---|---|---|
| GET | `/site/configuracao` | `site.configuracao.edit` | `site.visualizar` |
| PUT | `/site/configuracao` | `site.configuracao.update` | `site.editar` |
| GET | `/site/banners` | `site.banners.index` | `site.visualizar` |
| POST | `/site/banners` | `site.banners.store` | `site.cadastrar` |
| PUT | `/site/banners/{banner}` | `site.banners.update` | `site.editar` |
| DELETE | `/site/banners/{banner}` | `site.banners.destroy` | `site.deletar` |
| GET/POST/PUT/DELETE | `/site/lideranca[/{lider}]` | `site.lideranca.*` | mesmo padrão |
| POST | `/site/tokens` | `site.tokens.store` | `site.editar` |
| POST | `/site/tokens/{token}/revogar` | `site.tokens.revogar` | `site.editar` |

A tela `Configuracao.vue` ganha o card "Acesso da API": lista nome, criado em, último uso e situação de cada token (nunca o hash), botão "Gerar token" que mostra o texto uma única vez num modal com botão de copiar, e "Revogar" com `confirmAction`. O token gerado volta para a tela por flash do Inertia, padrão do commit `cd1d64a`.

A congregação da gestão vem do filtro `?congregacao=` validado por `CongregacaoPermitida`, padrão a do usuário. Banner e líder de outra congregação que o usuário não alcança → 403.

**API:** `GET /institucional`, `GET /banners`, `GET /lideranca`, todos com `site.congregacao`.

- [ ] **Step 1: Testes que falham**

```php
// GestaoDoSiteTest
test_secretaria_salva_configuracao_e_texto_rico_e_limpo()
// PUT apresentacao '<p>Oi</p><script>x</script>' → banco guarda '<p>Oi</p>'
test_sem_permissao_site_recebe_403()
test_nao_edita_banner_de_congregacao_que_nao_alcanca()   // usuário da filial → PUT banner da sede → 403
test_trocar_imagem_do_banner_apaga_a_anterior()
test_excluir_banner_apaga_a_imagem()
test_valida_url_do_botao_e_whatsapp_so_digitos()        // 'javascript:alert(1)' → erro em botao_url
test_gera_token_pela_tela_e_mostra_o_texto_so_uma_vez()  // POST store → flash com o texto; GET seguinte não traz o texto
test_tela_nunca_envia_o_hash_do_token()                   // assertInertia: props dos tokens sem token_hash
test_revogar_token_corta_o_acesso_na_api()

// InstitucionalApiTest
test_institucional_monta_contato_da_congregacao_e_textos_do_site()
// assertJsonPath('data.contato.telefone', ...), 'data.quem_somos.valores.0.titulo', 'data.doacao.qr_code_url' absoluta
test_institucional_sem_configuracao_devolve_campos_nulos_e_nao_500()
test_contribuicao_online_url_so_na_sede()                // filial → null
test_banner_fora_da_janela_ou_inativo_nao_aparece()      // fim_em ontem, inicio_em amanhã, ativo false
test_banners_vem_em_ordem_e_com_imagem_url()
test_lideranca_so_ativos_em_ordem_e_sem_membro_id()      // assertJsonMissingPath('data.0.membro_id')
```

- [ ] **Step 2:** `--filter="GestaoDoSiteTest|InstitucionalApiTest"` → FAIL.
- [ ] **Step 3: Implementar** migration, models, requests, controllers, resources e as três telas. As telas copiam o molde de `resources/js/pages/Pg/Temas.vue` (lista em `.adm-table` + `Modal.vue`). `Configuracao.vue` é uma página de formulário em cards (`SecaoConfig.vue`): Quem Somos com `RichTextField`, valores e notas como lista editável, contatos, doação (QR por `ArquivoField`) e coordenação dos PGs.
- [ ] **Step 4:** PASS. `npm run lint` e `npx vue-tsc --noEmit` sem erro.
- [ ] **Step 5: Commit** `feat(site): configuração, banners e liderança do site`

### Task 4: Ministérios (vitrine do departamento)

**Files:**
- Create: migration `2026_11_13_000200_add_vitrine_aos_departamentos.php`, `app/Http/Requests/Site/VitrineDepartamentoRequest.php`, `app/Http/Controllers/Site/Api/MinisteriosController.php`, `app/Http/Resources/Site/MinisterioResource.php`, `resources/js/components/departamentos/VitrineNoSite.vue`
- Modify: `app/Models/Departamento.php`, `app/Models/DepartamentoLider.php`, `app/Http/Controllers/DepartamentoController.php` (ação `atualizarVitrine`), `resources/js/pages/Departamentos/Show.vue`, `routes/ibpaz.php`, `routes/api.php`
- Test: `tests/Feature/Site/MinisteriosTest.php`

**Schema:** `departamentos` + `exibir_no_site` bool default false, `site_rotulo` string(40) null, `site_publico` string(40) null, `site_lema` string(120) null, `site_horario` string(120) null, `site_imagem` uuid null, `site_ordem` unsignedSmallInteger default 0. `departamento_lideres` + `cargo` string(60) null.

**Rota:** `PUT /departamentos/{departamento}/site` → `departamentos.site`, `permission:departamentos.editar`. Recebe também `lideres.*.cargo` por id de `departamento_lideres` do próprio departamento (líder de outro departamento → 422).

**API:** `GET /ministerios` → departamentos `ativo` e `exibir_no_site` da congregação, por `site_ordem`, com `lideres: [{nome, cargo}]`. Nome = `membro.nome` reduzido a primeiro e último nome, ou `lider_nome_livre`.

- [ ] **Step 1: Testes que falham**

```php
test_so_departamento_ativo_marcado_para_o_site_aparece()
test_lider_sai_com_primeiro_e_ultimo_nome_e_cargo()      // 'Marcelo Azevedo da Silva' → 'Marcelo Silva'
test_lider_com_nome_livre_sai_como_digitado()
test_nao_aparece_departamento_de_outra_congregacao()
test_atualizar_vitrine_exige_departamentos_editar()
test_cargo_de_lider_de_outro_departamento_e_recusado()
```

- [ ] **Step 2:** FAIL. **Step 3:** implementar. O nome curto vira método `App\Support\NomeCurto::de(string $nome): string` (reusado na Task 5). **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(site): vitrine dos ministérios`

### Task 5: Pequenos grupos

**Files:**
- Create: `app/Support/NomeCurto.php` (se a Task 4 ainda não criou), `app/Http/Controllers/Site/Api/PequenosGruposController.php`, `app/Http/Resources/Site/PequenoGrupoResource.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Site/PequenosGruposApiTest.php`

**Interfaces:**
- Consumes: `SiteConfiguracao` (Task 3) para `coordenacao`; `NomeCurto::de()` (Task 4).
- Produces: `GET /pequenos-grupos` → `{data: {coordenacao: {nome, whatsapp, texto}, grupos: [{id, nome, publico, publico_rotulo, dia_semana, dia_semana_rotulo, horario, bairro, cidade, lideres: list<string>}]}}`.

- [ ] **Step 1: Testes que falham**

```php
test_lista_so_pg_ativo_da_congregacao()                 // status encerrado e outra congregação ficam fora
test_nao_expoe_endereco_coordenadas_nem_anfitriao()
// assertJsonMissingPath('data.grupos.0.endereco'), '...lat', '...lng', '...anfitriao_membro_id'
// e assertDontSee(o endereço e o telefone do líder)
test_lideres_so_vinculos_abertos_com_nome_curto()        // pg_lideres com fim preenchido fica fora
test_contato_e_da_coordenacao_configurada()
test_publico_rotulo_vem_de_PequenoGrupo_PUBLICOS()
```

- [ ] **Step 2:** FAIL. **Step 3:** implementar com eager load enxuto (`lideres` abertos + `membro:id,nome`). **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(site): pequenos grupos na API do site`

### Task 6: Agenda e detalhe da programação

**Files:**
- Create: `app/Http/Controllers/Site/Api/AgendaController.php`, `app/Http/Requests/Site/AgendaRequest.php`, `app/Http/Resources/Site/ProgramacaoResource.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Site/AgendaApiTest.php`

**Interfaces:**
- Produces: `ProgramacaoResource` com `{id, titulo, tipo, tipo_rotulo, data, inicio, fim, hora_inicio, hora_fim, ministerio: {id, nome}|null, local, endereco, descricao, inscricao_url}`. `inicio`/`fim` em ISO 8601 com `-04:00` (`CarbonImmutable::parse("{$data} {$hora}", 'America/Cuiaba')->toIso8601String()`).
- `GET /agenda?inicio=&fim=&tipo=&ministerio=` e `GET /agenda/{programacao}`.

**Regras:** `inicio` padrão hoje (Cuiabá), `fim` padrão `inicio + 60 dias`, `fim >= inicio`, intervalo máximo 120 dias. `tipo` in `TipoProgramacao`. `ministerio` inteiro. Ordenação `data_inicio, hora_inicio`. `endereco` = endereço completo da congregação. `inscricao_url` pela regra do spec.

- [ ] **Step 1: Testes que falham**

```php
test_lista_so_programacao_publica_no_intervalo()
test_programacao_interna_nunca_aparece_na_lista_nem_no_detalhe()   // detalhe → 404
test_detalhe_de_outra_congregacao_da_404()
test_filtra_por_tipo_e_ministerio()
test_inicio_e_fim_saem_com_fuso_de_cuiaba()              // '2026-11-14T19:30:00-04:00'
test_intervalo_invalido_ou_maior_que_120_dias_da_422()   // inicio '2026-13-40'; fim antes do inicio; 400 dias
test_inscricao_url_so_com_evento_de_inscricao_publica_aberta()
// evento inscricao_publica + status inscricoes_abertas + slug → route('inscricao-evento.evento', slug); planejamento → null
```

- [ ] **Step 2:** FAIL. **Step 3:** implementar. Rota do detalhe com `whereNumber` e `Programacao` resolvido por consulta com `congregacao_id` e `visibilidade = publica` (sem route model binding solto). **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(site): agenda pública na API do site`

### Task 7: Programação semanal

**Files:**
- Create: `app/Services/Site/GradeSemanal.php`, `app/Http/Controllers/Site/Api/ProgramacaoSemanalController.php`
- Modify: `routes/api.php`
- Test: `tests/Unit/Site/GradeSemanalTest.php`, `tests/Feature/Site/ProgramacaoSemanalApiTest.php`

**Interfaces:**
- Produces: `GradeSemanal::montar(Collection<int, ProgramacaoSerie> $series): array{semanal: list<array{dia_semana: int, dia_rotulo: string, itens: list<array<string, mixed>>}>, quinzenal: list<array<string, mixed>>, mensal: list<array{titulo: string, tipo: string, dia_semana: int, semanas_do_mes: list<int>, rotulo: string, hora_inicio: string, hora_fim: ?string, ministerio: ?string}>}`.
- `GET /programacao-semanal` → `{data: {...grade, atualizado_em}}`, só séries `ativa` e `visibilidade = publica` da congregação. `atualizado_em` = maior `updated_at` das séries.

- [ ] **Step 1: Testes que falham**

```php
// Unit
test_semanal_agrupa_por_dia_e_ordena_por_hora()          // domingo 07:30, 09:00, 10:15, 18:00
test_mensal_funde_series_com_mesmo_titulo_dia_e_hora()    // DEJOCA sex 20:00 semanas 1 e 3 → um item, rotulo '1ª e 3ª sexta-feira'
test_mensal_nao_funde_horarios_diferentes()               // 20:00 sem 1 e 19:00 sem 3 → dois itens
test_rotulo_de_uma_semana()                               // semana 3, quinta → '3ª quinta-feira'; semana 4, sábado → '4º sábado'
// Feature
test_serie_inativa_ou_interna_nao_aparece()
```

- [ ] **Step 2:** FAIL. **Step 3:** implementar. O ordinal é feminino para dias que terminam em "feira" e masculino para "sábado"/"domingo". **Step 4:** PASS.
- [ ] **Step 5: Commit** `feat(site): programação semanal na API do site`

### Task 8: Documentação, notas e fechamento

**Files:**
- Create: `docs/api-site.md` (contrato final: rota, parâmetros, exemplo de resposta real de cada endpoint, códigos de erro, CORS, cache, limite)
- Modify: `docs/rotas-e-permissoes.md`, `docs/modulos.md`, `docs/banco-de-dados.md`, `docs/manual-usuario.md` (seção "Site": como editar banners, liderança, textos, ministérios), notas `Obsidian/Desenvolvimento/ibpaz/visao-geral.md`, `banco-de-dados.md`, `modulos-e-regras-de-negocio.md`, `frontend-vue.md` (acrescentar, nunca reescrever)

- [ ] **Step 1:** Gerar os exemplos com `php artisan tinker` em banco local com seeders, ou `curl` no `ibpaz.test`. Nada de dado pessoal real nos exemplos.
- [ ] **Step 2:** Atualizar o artefato de documentação da API com o contrato final.
- [ ] **Step 3:** Perguntar ao Bruno se pode rodar `composer test` (suíte completa), com a previsão de término em horário de Cuiabá. Rodar, registrar a duração na nota do app.
- [ ] **Step 4: Commit** `docs(site): contrato da API do site e manual`
- [ ] **Step 5:** Antes do deploy, incluir `SITE_ORIGENS` no EasyPanel do dev (`https://ibpaz.kinghost.net`), gerar um token pela tela e conferir com `curl -sI -H "Origin: https://ibpaz.kinghost.net" -H "Authorization: Bearer {token}" {APP_URL}/api/site/v1/congregacoes`. `docs/api-site.md` traz um exemplo de proxy PHP para a hospedagem do site guardar o token fora do JavaScript.
