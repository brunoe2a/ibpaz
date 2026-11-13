# Banco de dados

MySQL 8, um único banco (`ibpaz`). As congregações convivem nele separadas por
`congregacao_id` — ver [Arquitetura](README.md#uma-igreja-várias-congregações--em-um-banco-só).

Convenções em todas as tabelas do sistema:

- chave estrangeira `congregacao_id` em tudo que é dado da igreja;
- `created_at`/`updated_at` sempre;
- **soft delete** onde apagar destruiria histórico (membros, eventos, chamados);
- enums do PHP gravados como `string` — o rótulo em português mora no enum, não no banco.

---

## Plataforma e acesso

| Tabela | O que guarda |
|---|---|
| `users` | login, papel, `congregacao_id`, `ativo`, foto |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Spatie Permission |
| `sessions`, `password_reset_tokens`, `passkeys` | sessão e autenticação (Fortify) |
| `activity_log` | Spatie Activity Log — quem mexeu e quem **abriu** cada ficha |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | infraestrutura do Laravel |

---

## Congregações

`congregacoes` — `nome`, `tipo` (`sede`/`filial`), endereço, contato, `ativa`.

Só existe **uma** com `tipo = sede`.

---

## Membros

| Tabela | O que guarda |
|---|---|
| `membros` | a ficha completa: 40+ colunas em 6 blocos, `status`, `forma_entrada`, `foto`, `conjuge_membro_id` |
| `membro_filhos` | filhos do membro (nome e nascimento) |
| `membro_historico_status` | toda mudança de status: anterior, novo, data, motivo, autor |
| `transferencias_saida` | saída para outra igreja, com a data e a igreja de destino |

`membros` tem soft delete: quem sai continua para efeito de histórico e estatística.

**Colunas acrescentadas pelo pré-cadastro:** `cpf` (`char(11)`, nullable, **unique** — a única
chave confiável para dizer se duas fichas são da mesma pessoa; nullable porque membro antigo
pode não ter CPF, e o índice único aceita `NULL` repetido), `cargo` (cargo eclesiástico,
nullable, só em `membros` — a ficha de batismo não pergunta isso), `cidade` e `estado` (a ficha
já tinha `endereco`/`bairro`/`cep`, mas não cidade — sem essa coluna, 409 registros da
importação se perderiam). `sexo` **passou a ser nullable**: as 740 fichas do sistema antigo não
trazem o campo, e a aprovação em lote não tem como perguntar 740 vezes; inferir pelo primeiro
nome foi descartado (509 nomes distintos, 398 aparecendo uma única vez — seria palpite sobre
dado pessoal). O link público, onde a pessoa se declara, é agora a fonte natural do dado.

---

## Batismo

| Tabela | O que guarda |
|---|---|
| `turmas_batismo` | nome, professor, período, status |
| `candidatos_batismo` | **os mesmos campos da ficha de membro**, mais inscrição e `membro_id` |
| `candidato_batismo_filhos` | filhos do candidato |
| `aulas_batismo` | aulas da turma (data e tema) |
| `presencas_aula_batismo` | presença por aula × candidato |

`candidatos_batismo.membro_id` é o que impede um batismo de virar dois membros — e, preenchido
**na inscrição**, é o que permite inscrever quem já é membro sem redigitar a ficha.

`membros.conjuge_membro_id` e `candidatos_batismo.conjuge_membro_id` ligam o cônjuge à ficha
dele quando ele também é da igreja; `conjuge_nome` continua valendo para quem não é. As duas FKs
usam `nullOnDelete`: apagar a ficha de um não pode apagar a do outro.

`candidatos_batismo` também ganhou `cpf`, `cidade` e `estado`, pelo mesmo motivo de `membros` —
mas **sem unique** em `cpf`, de propósito: a mesma pessoa pode ter ficha de candidato e ficha de
membro com o mesmo CPF, e pode se inscrever em mais de uma turma ao longo dos anos.

---

## Pré-cadastro

| Tabela | O que guarda |
|---|---|
| `pre_cadastros` | uma **proposta** de ficha esperando aprovação — os mesmos blocos de `membros`/`candidatos_batismo` (via `CamposDaFicha`), mais controle: `membro_id` nullable, `congregacao_id`, `origem`, `status`, `cpf_pendente`, `foto`, `consentimento_em`/`consentimento_ip`, `revisado_por`/`revisado_em`, `motivo_recusa` |
| `pre_cadastro_filhos` | filhos da proposta (nome e nascimento), apagados em cascata com a proposta |

`membro_id` nulo é proposta de ficha nova; preenchido é proposta de atualização de uma ficha que
já existe — a ficha viva só é tocada na aprovação, nunca antes, o que é o que permite a tela de
revisão comparar valor atual e valor proposto. `pre_cadastros` **não tem soft delete**: proposta
resolvida é histórico, não rascunho para restaurar, e as linhas são de fato apagáveis. `sexo` é
nullable aqui pelo mesmo motivo de `membros`.

### `cpf_pendente` — a parte não óbvia

`cpf_pendente` (`char(11)`, nullable, **unique**) não é o CPF da proposta — é uma cópia dele que
só existe **enquanto a proposta está pendente**. Um hook `saving` no model mantém a coluna em
dia sozinho: grava o CPF quando `status = Pendente` e grava `NULL` em qualquer outro status
(aprovado, recusado, **quarentena**). Como um índice único do MySQL/SQLite aceita `NULL`
repetido, mas nunca aceita o mesmo valor não-nulo duas vezes, o resultado é exatamente a garantia
que a fila precisa: **no máximo uma proposta aberta por pessoa**, ao mesmo tempo em que o
histórico acumula quantas linhas resolvidas quiser para o mesmo CPF (uma aprovada de anos atrás,
várias recusadas, uma em quarentena) sem nenhuma delas brigar pelo índice — porque nenhuma delas
ocupa `cpf_pendente`.

É por isso que o campo mora no model, não no service que grava a proposta: se a manutenção dele
dependesse de cada caller lembrar de zerá-lo, um caminho novo esquecendo faria o unique virar
decoração. A colisão de verdade (duas abas enviando ao mesmo tempo) ainda é resolvida no banco,
não na aplicação — um `updateOrCreate` sozinho perderia essa corrida; é o `QueryException` do
próprio índice que `PreCadastroPublicoController::enviar()` captura para decidir quem venceu.

---

## Departamentos

| Tabela | O que guarda |
|---|---|
| `departamentos` | nome, congregação, `ativo`, mais a vitrine do site: `exibir_no_site`, `site_rotulo`, `site_publico`, `site_lema`, `site_horario`, `site_descricao`, `site_imagem` (UUID), `site_ordem` |
| `departamento_lideres` | líder, por `membro_id` do cadastro **ou** nome livre; `cargo` é o título que o site mostra |
| `departamento_participantes` | membro, função, `data_entrada`, `data_saida` |

Participação encerrada não é apagada: ganha `data_saida`.

---

## Manutenção

| Tabela | O que guarda |
|---|---|
| `setores` | os 14 setores do patrimônio |
| `chamados_manutencao` | título, descrição, setor, prioridade, status, datas, custo |
| `chamado_movimentos` | linha do tempo: status anterior, novo, observação, autor |
| `chamado_anexos` | fotos do problema (até 6) |

---

## Cozinha

| Tabela | O que guarda |
|---|---|
| `escalas_refeicao` | data, turno, responsável (departamento **ou** membro), cardápio |
| `escala_refeicao_equipe` | quem serve naquela escala |

Índice único em (`congregacao_id`, `data`, `turno`): não existem duas escalas para o mesmo
turno do mesmo dia.

---

## Calendário e eventos

| Tabela | O que guarda |
|---|---|
| `programacoes` | agenda anual: título, tipo, cor, período, local, `evento_id` opcional |
| `eventos` | nome, período, local, vagas, status, `inscricao_publica`, `publico_inscricao`, `slug` |
| `evento_equipes` / `evento_equipe_membros` | equipes do evento e quem está em cada uma |
| `evento_inscricoes` | membro **ou** visitante, valor, status; pelo link público guarda também token, e-mail, `documento_hash`, aceite LGPD e prazo de pagamento |
| `evento_pagamentos` | uma linha por tentativa de pagamento: id da ordem, método (Pix ou cartão), status, valor, dados do Pix, `requer_revisao` |
| `evento_cardapios` | cardápio por dia do evento |
| `evento_compras` | compras do evento (item, quantidade, valor) |
| `evento_cantina_itens` | itens vendidos na cantina |
| `evento_movimentos` | caixa do evento — entrada/saída, categoria e **origem polimórfica** |
| `evento_presencas` | lista de presença por dia; a portaria grava aqui `entrada_em`, `entrada_por` e `entrada_origem` (`qr` ou `busca`) |

`evento_movimentos.origem_type` + `origem_id` é o que liga o lançamento à inscrição, à compra ou
ao item de cantina que o gerou. É por isso que cancelar uma inscrição encontra o lançamento
certo sem procurar texto na descrição.

`evento_inscricoes.documento_hash` é um HMAC de CPF + data de nascimento com a `APP_KEY`. Serve
só para barrar inscrição repetida: o CPF de quem se inscreve pelo link não é gravado. Trocar a
`APP_KEY` não quebra nada além disso, a pessoa conseguiria se inscrever de novo no mesmo evento.

`evento_pagamentos.evento_inscricao_id` usa `restrictOnDelete`, porque registro de dinheiro não
some junto com a inscrição.

## Visitantes

**`visitantes`:** categoria (`visitante` ou `congregado`), situação, nome, contatos, datas de primeira e
última visita e de último contato, `membro_id` depois da conversão, origem, consentimento e
`anonimizado_em`. Fica depois da conversão, como histórico de como a pessoa chegou.

**`visitante_visitas`:** uma por dia, pelo unique em visitante e data.

**`visitante_acompanhamentos`:** cada contato, com tipo, resultado e próximo contato.

`evento_inscricoes` e `candidatos_batismo` ganharam `visitante_id`. Toda tabela com `membro_id` e
`visitante_id` entra em `VinculosDePessoa`.

## Comunicação

**`campanhas`:** assunto, corpo sanitizado, `publico` em JSON, status, agendamento e quem criou e enviou.

**`campanha_destinatarios`:** uma linha por pessoa, com o endereço usado, status e motivo. Os uniques em
campanha e pessoa impedem linha duplicada.

**`recados`** e **`recado_leituras`:** mural e quem leu.

**`lembretes_enviados`:** unique em tipo, referência, destinatário e canal.

**`comunicacao_configuracoes`:** chave e valor em JSON. **`parabens_enviados`:** membro e ano.

`membros` e `visitantes` ganharam `email_optout_em` e `whatsapp_optout_em`. O sino usa a tabela
`notifications` do Laravel.

## Agenda e tarefas

**`programacao_series`:** regra de recorrência, com frequência, dia da semana, semana do mês, início, fim
`ativa` e `visibilidade` (`publica`, `lideranca` ou `interna`, padrão `publica`; a migration `2026_11_13_000300` preencheu as séries antigas com a visibilidade da ocorrência mais recente). `programacoes` ganhou `serie_id`, `editada_manualmente`, `setor_id` e `visibilidade`.

**`programacao_responsaveis`:** função e membro, departamento ou `nome_livre`.

**`tarefas`:** tipo, status, prioridade, prazo, responsável, origem polimórfica e `serie_id`. Usa soft delete.
Filhas: `tarefa_itens`, `tarefa_comentarios`, `tarefa_anexos` e `tarefa_movimentos`. `tarefa_series` guarda
só a frequência.

## Financeiro

**`contas_financeiras`:** por congregação, com saldo inicial e data. **`plano_contas`:** da igreja toda, em árvore. Só folha aceita lançamento, e `automatica` não aceita lançamento à mão. **`fundos`:** dinheiro com destino.

**`lancamentos`:** `valor` sempre positivo em `decimal(12,2)`, `tipo` dá o sinal. Status `previsto`, `realizado` ou `estornado`. Usa soft delete, só para previsto.

**`contribuicoes`** e **`contagem_itens`:** pessoa no padrão `membro_id` + `visitante_id`, nulos quando anônima. `contribuicoes.estornada_em` marca a que saiu. **`contribuicao_tipos`:** liga tipo a plano e fundo. **`contagens_culto`:** status e os dois contadores, que são usuários.

**`fechamentos`:** único por congregação e mês. Reaberto continua na linha, com `fechado_em` vazio. **`financeiro_configuracoes`:** linha única com `data_inicio`, conta padrão por congregação e forma, e sobreposição opcional do plano por categoria de evento.

## Contas a pagar, orçamento e conciliação

**`fornecedores`:** da igreja toda. **`contas_pagar`:** `grupo_id` liga parcelas, `serie_id` liga recorrentes, `origem` aponta o chamado. **`conta_pagar_anexos`:** nota e comprovante.

**`orcamentos`** é único por congregação e ano. **`orcamento_itens`:** plano, departamento, mês e valor. Como departamento nulo não entra na unique do MySQL, salvar troca a grade inteira daquele departamento.

**`extratos_importados`** e **`extrato_linhas`:** `valor` assinado, negativo é débito. Unique em conta e documento. `contas_financeiras` ganhou `codigo_contabil`, e `financeiro_configuracoes` ganhou `alcada_aprovacao`.

## Contribuição online

**`contribuicao_pagamentos`:** token de 48 caracteres, congregação, pessoa nula quando anônima, tipo, valor, método, canal (`portal` ou `publico`), status, `gateway_id`, `ordem_criada_em` (trava de clique duplo), Pix, `conferir`, nome e e-mail informados e consentimento. Entra em `VinculosDePessoa`.

**`contribuicao_configuracoes`:** linha única com valores mínimo e máximo, tipos online, texto, interruptor do cartão público e alerta de recusas por hora. `membros` ganhou `lembrete_contribuicao`.

## Departamento infantil

**`criancas`:** campos de saúde criptografados no model, consentimento com data e autor. `data_nascimento` só fica nula depois de anonimizada. **`crianca_responsaveis`:** membro, visitante ou nome e telefone livres, com `principal` e `pode_retirar`. Entra em `VinculosDePessoa`.

**`infantil_salas`**, **`infantil_sessoes`**, **`infantil_checkins`** (único por sessão e criança, `codigo_retirada` é hash, `tentativas_codigo`, `sem_consentimento`) e **`infantil_chamados`**.

## Escola Dominical

`ebd_periodos`, `ebd_classes`, `ebd_classe_professores`, `ebd_matriculas` (membro, visitante ou criança, com `chave_ativa` única), `ebd_aulas` (única por classe e data, `contagem_id` marca a oferta enviada) e `ebd_presencas` (única por aula e matrícula). `ebd_matriculas` entra em `VinculosDePessoa`.

## Pequenos grupos

`pg_redes`, `pg_regioes`, `pequenos_grupos` (com `origem_pg_id`), `pg_lideres`, `pg_participantes` (entra em `VinculosDePessoa`), `pg_temas`, `pg_reunioes` (única por PG e data, `importado_do_legado`) e `pg_presencas`.

## Gabinete pastoral

- `gabinete_disponibilidades`: pastor, dia da semana, início, fim, duração.
- `gabinete_bloqueios`: pastor, início e fim em UTC.
- `gabinete_agendamentos`: congregação, pastor, pessoa (`membro_id`, `visitante_id` ou `nome_livre`), `inicio_em`, `fim_em`, tipo, status, `categoria` cifrada, `solicitado_por`, `programacao_id` e `chave_horario` (única, nula quando cancelado).
- `gabinete_atendimentos`: autor, agendamento, pessoa, data, tipo, `compartilhado`, `responsavel_presente`, `resumo` e `encaminhamentos` cifrados.
- `gabinete_acompanhamentos`: autor, pessoa, `motivo` cifrado, início, fim, status, `proximo_contato_em`, `compartilhado`.

Sem exclusão lógica: a exclusão de pessoa apaga as linhas de verdade (`VinculosDePessoa::APAGADAS`).

## Patrimônio

- `patrimonio_categorias`: nome, tipo, `vida_util_meses`, ativa.
- `patrimonio_sequencias`: linha única com `ultimo`, contador das plaquetas.
- `bens`: cadastro, aquisição, status, baixa (`baixado_em`, `motivo_baixa`, `valor_baixa`, `baixa_solicitada_por`, `lancamento_baixa_id`), `previsao_devolucao`, `lancamento_id`, `conta_pagar_id`, soft deletes.
- `bem_fotos`, `bem_documentos`: `caminho`, `nome_original`, `enviado_por`.
- `bem_movimentos`: tipo, origem e destino (setor, congregação, `destino_membro_id` ou `destino_pessoa`), data, previsão, observação, autor.
- `inventarios` e `inventario_itens` (único por inventário e bem).
- `chamados_manutencao.bem_id`, `financeiro_configuracoes.patrimonio_alcada_baixa` e `patrimonio_plano_venda_id`.

## WhatsApp

**`whatsapp_conexoes`:** URL, `api_key` criptografada, instância, sha256 do token do webhook, estado,
número e `proximo_envio_em`, que espaça as mensagens.

**`whatsapp_mensagens`:** uma por envio, com pessoa, telefone, status e id externo. `texto` só existe até
sair. `campanhas` ganhou `whatsapp_conexao_id`.

## Galeria e portal do membro

Migration `2026_10_31_000400_create_galeria_tables`.

| Tabela | Campos | Observação |
|---|---|---|
| `albuns` | `congregacao_id`, `evento_id` (único, null on delete), `titulo`, `slug` (único), `descricao`, `data`, `publico`, `capa_foto_id` | Nasce com `publico = false`. Apagar o evento não apaga o álbum |
| `album_fotos` | `album_id` (cascade), `caminho`, `caminho_miniatura`, `largura`, `altura`, `bytes`, `analisada_em`, `enviada_por` | Arquivos em `ibpaz/galeria/{album}/` |
| `album_foto_membros` | `album_foto_id`, `membro_id`, `origem` (`facial`, `manual`), `status` (`sugerido`, `confirmado`, `recusado`), `distancia`, `caixa`, `revisado_por`, `revisado_em` | Único por foto e membro. `recusado` fica gravado para a pessoa não voltar como sugestão |
| `membro_rostos` | `membro_id` (único), `descritor` | Dado biométrico, cifrado pelo cast `encrypted:array` |

`membros` ganhou `consentimento_facial_em` e `consentimento_facial_por`. `users` ganhou `membro_id` (único, null on delete), que é o que abre o portal.

---

## Site

Migrations `2026_11_13_000050` a `2026_11_13_000300`. Imagens guardam só o UUID; o arquivo fica em `ibpaz/site/{uuid}.jpg` e a URL é montada na resposta da API.

| Tabela | Campos | Observação |
|---|---|---|
| `site_tokens` | `nome`, `token_hash` (char 64, único), `ultimo_uso_em`, `revogado_em`, `criado_por` (null on delete) | Só o hash SHA-256 do token. O texto não é guardado |
| `site_configuracoes` | `congregacao_id` (único, cascade), `apresentacao`, `missao`, `visao`, `valores` (json), `notas` (json), `whatsapp`, `instagram_url`, `facebook_url`, `youtube_url`, `grupo_whatsapp_url`, `mapa_url`, `latitude`, `longitude`, `pix_tipo`, `pix_chave`, `pix_recebedor`, `cnpj`, `pix_qr_imagem` (UUID), `pg_coordenacao_nome`, `pg_coordenacao_whatsapp`, `pg_texto` | Um registro por congregação. Endereço, telefone e e-mail vêm de `congregacoes` |
| `site_banners` | `congregacao_id` (cascade), `rotulo`, `titulo`, `texto`, `botao_texto`, `botao_url`, `imagem` (UUID), `ordem`, `ativo`, `inicio_em`, `fim_em` | Índice em `congregacao_id`, `ativo`, `ordem` |
| `site_lideres` | `congregacao_id` (cascade), `membro_id` (null on delete), `nome`, `cargo`, `descricao`, `foto` (UUID), `instagram`, `ordem`, `ativo` | `membro_id` é só referência interna e não sai na API |

Colunas acrescentadas a tabelas que já existiam:

| Tabela | Colunas |
|---|---|
| `departamentos` | `exibir_no_site` (padrão `false`), `site_rotulo`, `site_publico`, `site_lema`, `site_horario`, `site_descricao`, `site_imagem`, `site_ordem` |
| `departamento_lideres` | `cargo` (60) |
| `programacao_series` | `visibilidade` (12, padrão `publica`) |

As colunas `site_*` de `departamentos` não são `fillable`: só a tela da vitrine grava. As mudanças de vitrine, de cargo e de `site_lideres` entram no Activity Log.
