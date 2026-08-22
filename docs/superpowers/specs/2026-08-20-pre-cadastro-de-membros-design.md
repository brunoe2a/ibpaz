# Pré-cadastro de membros — importação das fichas antigas e link público

**Data:** 2026-08-20
**Projeto:** `Aplicativos/ibpaz`
**Status:** aprovado, pronto para o plano de implementação

---

## Problema

Duas necessidades que compartilham a mesma peça central.

**Primeira:** a igreja tem 740 pessoas cadastradas num sistema antigo, exportadas em
`storage/app/private/ficha-1.xls` e `ficha-2.xls`. Hoje entrariam no IBPaz uma a uma, digitadas à
mão. Precisam entrar como **pré-cadastro pendente**, sob responsabilidade do Administrador ou da
Secretaria aprovar.

**Segunda:** não existe caminho para uma pessoa se cadastrar sozinha. Toda ficha nasce de alguém
digitando por dentro do sistema. Um **link público** resolveria isso: a pessoa informa o CPF, e daí
ou atualiza a ficha que já tem, ou preenche uma nova — e nos dois casos o resultado vai para a mesma
fila de aprovação.

A peça compartilhada é a fila. Importação e link público são duas origens de uma mesma coisa: uma
**proposta de ficha** que ainda não é ficha.

## Levantamento dos dados

Medido com PhpSpreadsheet sobre os dois arquivos reais.

### `ficha-1.xls` — 312 pessoas

Aba `Consulta`, **cabeçalho na linha 3**. Colunas: `Código`, `Nome`, `Cargo`,
`Data de nascimento`, `CPF`, `Celular`, `Email`, `Iniciar Aprovação`, `Excluir Cadastro`.

A coluna `Iniciar Aprovação` vale `"Pendente"` em 100% das linhas e `Excluir Cadastro` vale
`"Excluir"` — são botões da tela do sistema antigo que vazaram para a exportação, não dados.

Preenchimento: `Código` 312/312, `Nome` 312/312, `CPF` 310/312, `Data de nascimento` 312/312,
`Celular` 300/312, `Email` 287/312, `Cargo` 248/312.

Datas vêm como **serial do Excel** (`33239` → 01/01/1991) em 311 linhas; uma linha traz a string
`0977-01-05`.

### `ficha-2.xls` — 428 pessoas

Aba `Consulta`, **cabeçalho na linha 1**. Colunas: `Endereço`, `Data de Nasc`, `Fone Res.`,
`Código`, `Foto`, `Bairro`, `RG`, `CPF`, `Cep`, `Cidade`, `Nome`, `Cargo`, `Celular`, `Batismo`,
`Familiares`, `Histórico`, `Inativar`.

`Foto`, `Familiares`, `Histórico` e `Inativar` estão **100% vazias** — botões da tela antiga.

Preenchimento: `Nome`/`CPF`/`RG`/`Data de Nasc`/`Código` 428/428, `Celular` 419/428,
`Bairro` 410/428, `Endereço` 409/428, `Cidade` 409/428, `Cep` 405/428, `Cargo` 383/428,
`Batismo` 322/428, `Fone Res.` 80/428.

Datas em `dd/mm/aaaa`, 100% consistentes nas duas colunas de data.

### Relação entre os dois arquivos

| Medida | Resultado |
|---|---|
| CPFs em comum | **0** |
| Nomes em comum (normalizados) | **0** |
| `Código` em comum | 112 |

Os arquivos são **complementares, não sobrepostos**: 740 pessoas distintas. Os 112 `Código`
coincidentes são sequências independentes de dois módulos diferentes do sistema antigo — **`Código`
não serve como chave**. O CPF serve.

### Qualidade

| Verificação | Resultado |
|---|---|
| CPFs válidos no dígito verificador | **740/740** |
| CPFs duplicados (dentro ou entre arquivos) | 0 |
| CPFs ausentes | 2, ambos na ficha-1 |
| Datas de nascimento inválidas | 1 |
| Cargos distintos | Membro (538), Cooperador (57), Diácono (32), Presbítero (1), Missionário (1), Pastor (2), vazio (109) |

Casos nomeados que exigem decisão humana:

- **Sem CPF:** Antônio dos Santos Mendonça, João Felipe Freire de Souza
- **Data absurda:** Lauana Wobeto, `0977-01-05`

Telefones variam entre 8 e 11 dígitos (fixos antigos sem o nono dígito); há valores de 2 dígitos em
`Fone Res.`, que são lixo. CEPs: 405 com 8 dígitos, 23 vazios. Nomes vêm predominantemente em CAIXA
ALTA. Cidade tem variações de grafia (`Várzea Grande`, `Várzea grande`, `Varzea Grande`, `CUIABA`).

### O que falta nos dois arquivos

Nenhum dos dois traz **sexo** — que hoje é `NOT NULL` em `membros` e obrigatório no `MembroRequest`.
Também não trazem estado civil, filiação, cônjuge, escolaridade nem qualquer campo de preferência.

## Decisões

| Decisão | Escolha | Porquê |
|---|---|---|
| Destino da importação | Tudo como pré-cadastro pendente, com aprovação em lote | Fiel à regra do negócio: nenhuma ficha entra sem alguém aprovar. O lote é o que impede que 740 aprovações virem trabalho braçal |
| Onde mora a proposta | Tabela `pre_cadastros` (staging) | Ver "Por que staging" abaixo |
| Identidade no link público | CPF **+ data de nascimento** | CPF sozinho transformaria a rota pública num consultor de dados pessoais alheios |
| Resposta a identificação falha | **Indistinguível** de CPF inexistente | Ver "Por que indistinguível" abaixo |
| RG | **Não importado** | Minimização LGPD: nenhum módulo do sistema usa RG. 428 documentos sob guarda sem finalidade são passivo puro |
| Cargo eclesiástico | Campo de primeira classe (enum) | 631 registros trazem o dado e ele é útil à igreja (liderança, escalas, relatórios) |
| Cidade e estado | Colunas novas em `membros` | A ficha tem `endereco`, `bairro` e `cep` mas **não tem cidade**; 409 registros da ficha-2 trazem o dado e ele se perderia |
| `membros.sexo` | Passa a ser **nullable** | Ver "Por que sexo opcional" abaixo |
| Foto no link público | Incluída, com re-encodificação obrigatória | Ver "Segurança da foto" |
| E-mail de confirmação | **Fora do escopo** | O projeto está com `MAIL_MAILER=log`. Prometer e-mail que não sai é pior que não prometer |

### Por que staging, e não um status dentro de `membros`

A alternativa barata seria acrescentar `pre_cadastro` ao `StatusMembro` e aprovar mudando o status.
Foi rejeitada por duas razões.

A primeira é o raio de alcance. Existem cerca de 15 pontos que leem `Membro` — `scopePresentes`,
`opcoesDeSelect`, estatísticas do dashboard, `MembrosExport`, escala de cozinha, participantes de
departamento, candidatos a batismo, os selects de evento. Cada um passaria a precisar de um filtro
novo, e **esquecer um significa pré-cadastro não aprovado entrando na escala de refeição** ou
contando como membresia no relatório. Com staging, `membros` continua contendo só membro de verdade
e nenhum desses pontos muda.

A segunda é fatal: **não cabe o caso da atualização**. Quando alguém que já é membro atualiza os
próprios dados pelo link público, a ficha viva não pode ser tocada antes da aprovação — mas os dados
propostos precisam existir em algum lugar. Na mesma linha isso é impossível. A abordagem acabaria
exigindo uma tabela de alterações pendentes de qualquer jeito, ou seja, chegaria à mesma solução
por um caminho pior.

### Por que espelhar colunas, e não guardar a ficha em JSON

O projeto **já tem esse padrão implementado**. `candidatos_batismo` é uma tabela de staging que
espelha as colunas da ficha, tem `membro_id` nullable (*"preenchido quando o candidato vira
membro"*), tem `status`, e o trait `App\Models\Concerns\CamposDaFicha` mantém a lista de campos e os
casts sincronizados entre as duas fichas — existe exatamente para impedir que um campo entre numa
ficha e falte na outra.

O argumento a favor de JSON seria o custo de manter 45 colunas em sincronia. Esse custo **já está
resolvido pelo trait**, e o projeto já pagou por ele uma vez. `pre_cadastros` espelha as colunas e
usa o mesmo trait. Regra de ouro do repositório: copiar, não recriar.

### Por que indistinguível

Se a resposta a "CPF não existe" fosse diferente da resposta a "CPF existe mas a data não bate", a
diferença seria um oráculo: bastaria testar CPFs com uma data qualquer para descobrir quem é membro
da igreja — sem autenticação, a partir de uma lista de CPFs.

Por isso os dois casos levam à **mesma tela**: a ficha em branco, com uma linha discreta *"Já é
membro e seus dados não apareceram? Confira a data de nascimento."* Uma tentativa não ensina nada.

O custo é a pessoa que erra a própria data de nascimento e redigita a ficha. Ela não fica sem
saída: a proposta chega à secretaria marcada como ficha nova para um CPF que já pertence a um
membro, e a tela de aprovação oferece vincular em vez de duplicar.

### Por que sexo opcional

`membros.sexo` é `NOT NULL`, nenhuma das duas planilhas traz o dado, e a aprovação em lote não tem
como perguntar 740 vezes. Três saídas foram consideradas:

- **Inferir pelo primeiro nome** — rejeitada. São 509 primeiros nomes distintos e 398 aparecem uma
  única vez. É palpite sobre dado pessoal, e ainda exigiria a conferência que se queria evitar.
- **Marcar M/F na tela de lote** — funciona, mas custa 740 marcações manuais.
- **Tornar o campo opcional** — escolhida.

A migration de `membros` já declara, no próprio comentário, que *"quase tudo é nullable de propósito
(minimização LGPD): a ficha pode ser preenchida aos poucos e não se obriga ninguém a informar dado
sensível para conseguir se cadastrar"*. `sexo` ser obrigatório contraria o princípio que a tabela
enuncia. A partir daqui o link público — onde a pessoa se declara — vira a fonte natural do dado.

Consequências a tratar: `MembrosExport` faz `$row->sexo->rotulo()` e quebra com null; `Show.vue`
compara `texto('sexo') === 'F'`; `MembroRequest` e `CandidatoBatismoRequest` marcam o campo como
`required`. `candidatos_batismo.sexo` fica como está — a ficha de batismo é preenchida com a pessoa
presente.

## Escopo

### Banco

**Migration 1 — `add_cpf_cargo_cidade_e_estado`**

Em `membros`:

| Coluna | Tipo | Observação |
|---|---|---|
| `cpf` | `char(11)` nullable **unique** | Chave de identidade. Nullable porque membro antigo pode não ter; no MySQL o índice único aceita vários NULL |
| `cargo` | `string(15)` nullable, index | Enum `CargoEclesiastico` |
| `cidade` | `string` nullable | — |
| `estado` | `char(2)` nullable | — |

Em `candidatos_batismo`: `cpf`, `cidade`, `estado` (mesmos tipos; `cpf` **sem** unique, porque um
candidato pode ter ficha de membro com o mesmo CPF). Sem `cargo` — não é campo da ficha de batismo.

**Migration 2 — `tornar_sexo_opcional_em_membros`**: `membros.sexo` passa a nullable.

**Migration 3 — `create_pre_cadastros_table`**

`pre_cadastros`, controle:

| Coluna | Tipo | Observação |
|---|---|---|
| `membro_id` | FK nullable, `nullOnDelete` | Preenchido = proposta de **atualização** de ficha existente |
| `congregacao_id` | FK, `restrictOnDelete` | — |
| `origem` | `string(20)` index | `importacao` \| `link_publico` |
| `origem_referencia` | `string(40)` nullable | Rastreio da linha de origem: `ficha-1.xls#5` |
| `status` | `string(15)` index, default `pendente` | Enum `StatusPreCadastro` |
| `cpf_pendente` | `char(11)` nullable **unique** | Ver abaixo |
| `foto` | `string` nullable | Caminho no disco privado |
| `consentimento_em` | `timestamp` nullable | LGPD |
| `consentimento_ip` | `string(45)` nullable | LGPD; 45 cobre IPv6 |
| `revisado_por` | FK `users` nullable, `nullOnDelete` | — |
| `revisado_em` | `timestamp` nullable | — |
| `motivo_recusa` | `text` nullable | — |

Mais **todas as colunas da ficha**, espelhando `candidatos_batismo`: os campos de `CamposDaFicha`
(pessoais, profissionais, família, vida na igreja, talentos) e `cpf`, `cargo`, `cidade`, `estado`,
`batismo_data`, `batismo_igreja`, `batismo_cidade`, `batismo_estado`, `igreja_anterior_nome`,
`igreja_anterior_cidade`, `igreja_anterior_estado`, `preferencia_esporte`, `preferencia_comida`,
`preferencia_leitura`, `observacoes`. Aqui `sexo` é nullable — é da natureza do staging segurar
ficha incompleta.

Índices: `[status, created_at]`, `[congregacao_id, status]`, `cpf`.

**`cpf_pendente` merece explicação.** Vale o CPF enquanto `status = pendente` e vira NULL ao aprovar
ou recusar. É a garantia **no banco** de que ninguém acumula duas propostas pendentes para o mesmo
CPF, sem impedir que o histórico guarde várias aprovadas e recusadas — o índice único do MySQL
aceita NULL repetido. Um `updateOrCreate` na camada de aplicação sozinho perderia a corrida entre
dois envios simultâneos.

`pre_cadastro_filhos` (`id`, `pre_cadastro_id` cascade, `nome`, `data_nascimento`, timestamps),
espelho de `candidato_batismo_filhos`.

### Enums novos

- `App\Enums\CargoEclesiastico` — Membro, Cooperador, Diácono, Presbítero, Missionário, Pastor
- `App\Enums\StatusPreCadastro` — Pendente, Aprovado, Recusado
- `App\Enums\OrigemPreCadastro` — Importação, Link público

Todos no padrão dos existentes: `rotulo()`, `tom()`, `paraSelect()`.

### Importação

Comando `php artisan ibpaz:importar-fichas {arquivos*} {--congregacao=} {--dry-run}`.

Apoiado por `App\Services\LeitorDeFichaAntiga`, que:

- **acha o cabeçalho procurando a linha que contém "Nome" e "CPF"** — é o que faz o mesmo comando
  engolir os dois layouts (cabeçalho na linha 1 e na linha 3) sem índice mágico;
- mapeia colunas **por nome normalizado, nunca por posição**;
- resolve dois mapas de campo declarativos pelas colunas efetivamente presentes.

Normalizações:

| Dado | Regra |
|---|---|
| CPF | Só dígitos; valida dígito verificador; rejeita repetidos (`111...`) |
| Nome | CAIXA ALTA → Title Case, com preposições minúsculas (`de`, `da`, `do`, `dos`, `das`, `e`) |
| Data | Serial do Excel **e** `dd/mm/aaaa`; fora disso, null + relatório |
| Telefone | Só dígitos; mantém apenas 10 ou 11 (piso do `digits_between` da ficha). Descarta 3 dos 740 |
| CEP | Só dígitos; grava se tiver 8 |
| Cargo | Mapeado para `CargoEclesiastico`; desconhecido vira null + relatório |
| Cidade | Grafia normalizada (`VARZEA GRANDE`, `Várzea grande` → `Várzea Grande`) |

Descartadas por serem botão da tela antiga: `Iniciar Aprovação`, `Excluir Cadastro`, `Foto`,
`Familiares`, `Histórico`, `Inativar`. Descartado por decisão LGPD: `RG`.

Idempotência por CPF: rodar de novo **atualiza** a proposta pendente em vez de duplicar; se já
existir `Membro` com aquele CPF (inclusive soft-deleted), pula e reporta. Sem CPF, não entra — sem
chave não há como evitar duplicata; sai nomeado no relatório para cadastro manual.

Congregação padrão: `Congregacao::sede()`, sobrescrevível por `--congregacao=`.

Relatório final no console: lidos / criados / atualizados / pulados / rejeitados, seguido da lista
nominal dos casos que precisam de olho humano. `--dry-run` roda tudo sem gravar.

### Link público

Rotas em `routes/publico.php` (novo arquivo, incluído por `routes/web.php`), fora de `auth`, sob o
limitador `pre-cadastro`:

| Método | Rota | Ação |
|---|---|---|
| GET | `/pre-cadastro` | Tela de identificação |
| POST | `/pre-cadastro/identificar` | Valida CPF + nascimento, abre a sessão |
| GET | `/pre-cadastro/ficha` | Formulário em etapas |
| POST | `/pre-cadastro/ficha` | Envia a proposta |
| GET | `/pre-cadastro/recibo` | Confirmação com protocolo |

Fluxo da identificação:

1. Recebe CPF + data de nascimento.
2. Procura `Membro` com aquele CPF (`withTrashed()`), depois `PreCadastro` pendente.
3. **Achou e a data bate** → identidade na sessão (expira em 30 min) e ficha pré-preenchida.
4. **Qualquer outro caso** → ficha em branco, com a linha sobre conferir a data de nascimento.

Sem sessão válida, `GET /pre-cadastro/ficha` redireciona para o início.

Formulário em **seis etapas client-side com um único POST no fim** — nada de ficha parcial em
sessão, e o `useForm` do Inertia segura o estado:

1. Identificação — CPF e nascimento já preenchidos, nome, sexo, estado civil, naturalidade, filiação
2. Contato e endereço — endereço, bairro, cidade, estado, CEP, telefones, e-mail
3. Família — cônjuge, data de casamento, filhos (lista dinâmica)
4. Vida na igreja — congregação, batismo, igreja anterior, PG, motivo, talentos, preferências, dados profissionais
5. Foto — opcional
6. Confirmação — revisão + consentimento LGPD

Obrigatórios: `nome`, `cpf`, `data_nascimento`, `congregacao_id`. Consentimento é checkbox obrigatório
com a finalidade do tratamento declarada; grava `consentimento_em` e `consentimento_ip`.

Layout público novo (não o `AppLayout`), mas o **conteúdo reaproveita** `SecaoFicha`,
`FichaDadosPessoais`, `FichaDadosProfissionais`, `FichaFamilia`, `CampoTexto`, `CampoSelect`,
`CampoData` e `CampoArea`.

### Segurança da foto

A validação do Laravel (`image`, `mimes:jpg,jpeg,png,webp`, `max:4096`, limite de dimensões) é a
primeira barreira, **mas não é a que protege** — extensão e MIME declarado pelo cliente são texto
que quem envia escolhe. A proteção real:

1. Conferir o **conteúdo real** com `finfo`, ignorando o MIME declarado.
2. **Re-encodificar obrigatoriamente via GD**: `imagecreatefromstring` → redimensiona para no máximo
   800×800 → `imagejpeg`. Um arquivo PHP disfarçado de JPEG não sobrevive a um decode/encode; o que
   vai para o disco é um JPEG novo gerado pelo servidor, sem EXIF, sem payload anexado, sem chunk
   estranho. GD está presente no PHP 8.4 do Herd e na imagem Alpine (verificado).
3. **Nome aleatório, extensão sempre `.jpg`** — o nome enviado nunca toca o disco.
4. Gravação no **disco privado** sob `ibpaz/pre-cadastros/`, fora de `public/` e sem link simbólico.
   Servida só por rota autenticada da tela de aprovação, com `Content-Disposition: attachment`. O
   `ArquivoDoSistema` atual usa `Storage::url()`, que no disco público geraria URL aberta — não
   serve aqui, então a gravação do pré-cadastro usa caminho próprio.

### Rate limiting

Limitador `pre-cadastro` novo em `FortifyServiceProvider::configureRateLimiting()`:

| Ação | Limite |
|---|---|
| Identificação | 5/hora por CPF, 10/hora por IP |
| Envio de proposta | 3/hora por IP |

### Aprovação

Módulo `pre-cadastros` acrescentado a `Permissoes::MODULOS`, com as quatro ações. Administrador e
pastor herdam automaticamente pela regra existente; **secretaria recebe o módulo completo** (entra
em `$modulosSecretaria`); líder de departamento não recebe.

Rotas sob `auth` + `permission:pre-cadastros.*`, no padrão de `routes/ibpaz.php`: `index`, `show`,
`aprovar`, `recusar`, `aprovarEmLote`, `foto`.

Telas — copiando o padrão do módulo de Membros (`PageHero`, `StatusTag`, filtros, paginação):

- **Index** — fila com filtros (origem, congregação, status, busca por nome/CPF), estatísticas no
  topo, seleção múltipla e ação em lote.
- **Show** — a ficha proposta. Quando `membro_id` está preenchido, mostra **valor atual × valor
  proposto lado a lado, destacando só o que mudou**. Aprovar, aprovar com edição, recusar com motivo.

Serviço `App\Services\AprovarPreCadastro`, em transação:

- Proposta nova → cria `Membro` com `forma_entrada = cadastro_inicial`, status `ativo`, registro em
  `membro_historico_status`.
- Proposta de atualização → aplica os campos sobre o `Membro` existente; o activity log do Spatie já
  registra o diff.
- Foto migra do disco privado para o destino do membro.
- Grava `status`, `revisado_por`, `revisado_em`; libera `cpf_pendente`.

**Checagem anti-duplicata antes de gravar:** se apareceu um `Membro` com aquele CPF entre o envio e
a aprovação (inclusive soft-deleted), a operação para e oferece vincular à ficha existente em vez de
criar uma segunda. No lote, os que esbarram nisso são pulados e **reportados**, nunca silenciados.

Recusa grava o motivo, libera `cpf_pendente` e mantém o registro para histórico.

### Componentes do frontend

As telas novas seguem as regras de `Aplicativos/CLAUDE.md`. Nenhuma delas é negociável aqui:

- **Nunca `<select>` nativo.** Usar `SimpleSelect` (listas fixas: sexo, estado civil, escolaridade,
  estado, cargo, status, origem) e `SearchableSelect` (dado de banco: congregação) de
  `@/components/ui/searchable-select`. A caixa de busca aparece sozinha acima de 6 opções — não
  decidir isso no local de uso.
- **Nunca `<input type="checkbox">` nativo.** O consentimento LGPD e a seleção múltipla da fila
  precisam de checkbox, e o `CheckboxField.vue` **ainda não existe no ibpaz** — está em
  `Aplicativos/alugia/resources/js/components/CheckboxField.vue`, listado no `CLAUDE.md` como
  pendência de propagação. **Copiar de lá** como primeira tarefa do frontend. Os tokens
  `*-soft-foreground` que ele usa já existem no `app.css` do ibpaz (12 ocorrências), então a cópia
  não arrasta dependência de tema.
  Para a seleção múltipla da fila, usar `hideLabel` — a coluna já identifica a ação.
- **Ícones:** o ibpaz importa de `lucide-vue-next` em 57 arquivos e não tem `@lucide/vue`
  instalado. Manter `lucide-vue-next` nestas telas. Ter os dois pacotes no mesmo projeto duplica o
  bundle de ícones — a migração do pacote inteiro é tarefa separada, não desta spec.
- **Reaproveitar, não recriar:** `PageHero`, `StatCard`, `StatusTag`, `Paginacao`, `Modal`,
  `AvatarPessoa`, `DatePicker`, `CongregacaoSelect`, `AlertError`, `InputError`, `SecaoFicha`,
  `FichaDadosPessoais`, `FichaDadosProfissionais`, `FichaFamilia`, `CampoTexto`, `CampoSelect`,
  `CampoData`, `CampoArea`.
- **Feedback de CRUD sempre pelo `useSwal`** (`confirmAction` na recusa e no lote, `toastSuccess`
  no sucesso). Vale para as telas internas; a tela pública usa mensagem em página, não toast.

### Testes

Pest, no formato de `tests/Feature/Membros`. Fixtures **pequenos, gerados em teste** — as planilhas
reais são dado pessoal de 740 pessoas e ficam fora do git (o `.gitignore` de `storage/app/private`
já cobre).

| Arquivo | Cobre |
|---|---|
| `PreCadastros/ImportacaoTest.php` | Dois layouts, normalizações, idempotência, sem CPF, data inválida, cargo desconhecido, `--dry-run`, `--congregacao` |
| `PreCadastros/LinkPublicoTest.php` | Identificação certa e errada, **indistinguibilidade das duas respostas**, rate limit, consentimento obrigatório, sessão expirada, campos obrigatórios |
| `PreCadastros/FotoTest.php` | Rejeita PHP com extensão `.jpg`, rejeita SVG, aceita JPEG real, confirma que o EXIF sumiu no re-encode, confirma que o arquivo não abre sem autenticação |
| `PreCadastros/AprovacaoTest.php` | Permissão por papel, criação, atualização com diff, recusa, lote, conflito de CPF, corrida no `cpf_pendente` |
| `Seguranca/PreCadastroPublicoTest.php` | A rota pública não expõe dado de terceiro em nenhum caminho |

Regressões esperadas a corrigir junto — todas efeito colateral de decisões desta spec, mapeadas
antes da implementação:

| Arquivo | O que quebra | Correção |
|---|---|---|
| `BatismoController.php:161` | `$membro->sexo->value` é chamada de método em null quando o membro não tem sexo. **Erro fatal**, não aviso | `$membro->sexo?->value` |
| `MembrosExport.php:68` | `$row->sexo->rotulo()` idem | `$row->sexo?->rotulo() ?? ''` |
| `Membros/Show.vue:389` | `texto('sexo') === 'F'` passa a comparar com null | Guard antes da comparação |
| `MembroRequest.php:51` | `sexo` marcado como `required` | Passa a `nullable` |
| `RegistrarBatismo.php:110` | `camposComuns()` agora carrega `cpf`, e `membros.cpf` é unique — um candidato cujo CPF já pertence a outro membro faz o `save()` estourar `QueryException` | Checar o CPF antes de criar o membro e reportar o conflito, no mesmo padrão da checagem anti-duplicata de `AprovarPreCadastro` |
| `tests/Feature/Membros`, `tests/Feature/Batismo` | Testes que assumem `sexo` obrigatório | Ajustar asserções |

O caso do `RegistrarBatismo` merece atenção: é o **único ponto onde a coluna `cpf` unique cria uma
falha nova num fluxo que já existia e funcionava**. Antes desta spec, transformar candidato em
membro não tinha como falhar por conflito de chave.

**A suíte PHP completa roda a cada task**, não só no fechamento — lição registrada em
`Obsidian/Desenvolvimento/ibpaz/visao-geral.md` depois do episódio do `ExampleTest`.

### Documentação

- `docs/modulos.md`, `docs/rotas-e-permissoes.md`, `docs/banco-de-dados.md`, `docs/seguranca.md`
- `docs/manual-usuario.md` — como aprovar e como divulgar o link
- `Obsidian/Desenvolvimento/ibpaz/` — `banco-de-dados.md`, `modulos-e-regras-de-negocio.md`,
  `frontend-vue.md`, `arquitetura-e-permissoes.md`, `visao-geral.md`

## Fora do escopo

- E-mail ou WhatsApp de confirmação (depende de mailer configurado)
- Religar o cadastro público de **usuário** do Fortify — o link público cria ficha de **membro**,
  que não tem login. Nada aqui reverte a decisão de 2026-08-18
- Importar RG
- Autoatendimento para a pessoa consultar a própria ficha depois de aprovada

## Risco assumido

Este é o **primeiro endpoint público de um sistema construído para ser fechado**: a rota `/` sempre
redireciona e o autocadastro do Fortify foi desligado de propósito. A superfície de ataque deixa de
ser zero. É por isso que rate limiting, indistinguibilidade da resposta e re-encodificação de
imagem estão no desenho, e não numa lista de melhorias futuras.

Risco residual conhecido e aceito: quem souber o CPF de alguém com proposta pendente pode
sobrescrever essa proposta (o `updateOrCreate` sobre a linha pendente). O dano é limitado — a
proposta vai para aprovação humana, que vê o diff — e o rate limit de 3 envios/hora por IP torna o
abuso em escala caro. Registrado aqui para não ser descoberto como surpresa.
