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

---

## Departamentos

| Tabela | O que guarda |
|---|---|
| `departamentos` | nome, congregação, `ativo` |
| `departamento_lideres` | líder — `membro_id` do cadastro **ou** nome livre |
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
| `eventos` | nome, período, local, vagas, status |
| `evento_equipes` / `evento_equipe_membros` | equipes do evento e quem está em cada uma |
| `evento_inscricoes` | membro **ou** visitante, valor, status |
| `evento_cardapios` | cardápio por dia do evento |
| `evento_compras` | compras do evento (item, quantidade, valor) |
| `evento_cantina_itens` | itens vendidos na cantina |
| `evento_movimentos` | caixa do evento — entrada/saída, categoria e **origem polimórfica** |
| `evento_presencas` | lista de presença por dia |

`evento_movimentos.origem_type` + `origem_id` é o que liga o lançamento à inscrição, à compra ou
ao item de cantina que o gerou. É por isso que cancelar uma inscrição encontra o lançamento
certo sem procurar texto na descrição.
