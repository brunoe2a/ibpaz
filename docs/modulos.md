# Módulos e regras de negócio

Catorze módulos. Cada um tem sua permissão (`{modulo}.{acao}`) e todos respeitam o mesmo escopo de
congregação.

---

## Congregações

Sede e filiais. **Só pode existir uma sede** — a regra é validada no Form Request e no banco, e
a listagem sempre traz a sede primeiro.

Congregação **inativa** não recebe cadastro novo, mas continua visível para quem já está nela —
desativar não é apagar.

Não se apaga congregação com registro vinculado: ela é inativada. A lista está em
`Congregacao::VINCULOS` e cobre toda tabela com `congregacao_id`. Um teste derruba quem criar tabela
nova sem somar o model ali.

---

## Membros

O coração do sistema. A ficha reproduz o **"MODELO FICHA DE MEMBRO"** em papel, com 6 blocos:
dados pessoais, endereço e contato, dados profissionais, formação, igreja e batismo, família,
preferências e observações.

**Formas de entrada:** cadastro inicial, batismo, transferência, aclamação, reconciliação.
**Status:** ativo, inativo, transferido, desligado, falecido.

Regras:

1. **Trocar o status sempre gera uma linha de histórico** — com data, motivo e quem registrou.
   As duas coisas acontecem na mesma transação: não existe status mudado sem registro.
2. Só membro **ativo** aparece nas seleções de departamento, cozinha e evento.
3. **Cônjuge que também é membro vira vínculo, não texto.** O campo de nome continua valendo
   para quem não é da IBPaz. O vínculo é recíproco: ligar a ficha da Ana ao João liga a do João
   à Ana, e trocar de cônjuge desfaz o vínculo anterior dos dois.
4. A **foto** vai para o storage com nome aleatório (`ibpaz/membros/`); trocar apaga a anterior.
5. A ficha em PDF leva o aviso de uso exclusivo da LGPD.
6. **Abrir a ficha completa fica registrado no Activity Log** — é dado sensível.
7. A ficha reúne, na seção **"Vida na igreja"**, a candidatura ao batismo e as transferências —
   lidas das próprias tabelas pelo vínculo, sem cópia de dado.

Saídas: ficha individual em PDF, listagem filtrada em Excel.

---

## Pré-cadastros

Fila de **propostas de ficha** esperando aprovação — a única forma de dado entrar em
`membros` sem uma secretaria digitando direto na tela de cadastro. Uma linha aqui é uma
proposta, não uma ficha: enquanto ela não é aprovada, a ficha viva (se existir) nunca é tocada,
o que é o que permite a tela de revisão mostrar valor atual e valor proposto lado a lado.

**As duas origens:**

1. **Importação** — o comando `php artisan ibpaz:importar-fichas` lê as planilhas do sistema
   antigo e entra 740 propostas de uma vez, todas com `membro_id` nulo (ficha nova).
2. **Link público** — o formulário público em `/pre-cadastro` (ver
   [Segurança — Superfície pública](seguranca.md#superfície-pública)). Quem se identifica com
   CPF e data de nascimento batendo com uma ficha existente propõe uma **atualização**
   (`membro_id` preenchido); quem não bate propõe uma ficha nova.

**Aprovar** (`AprovarPreCadastro::aprovar()`) roda numa única transação: cria o `Membro` (ou
atualiza o que já existe), copia a foto do disco privado para `membros/`, sincroniza os filhos
e marca a proposta como aprovada. Três coisas podem impedir a aprovação — CPF que já pertence a
outro membro, ficha-alvo apagada entre o envio e a revisão, ou falha ao mover o arquivo da foto
— e as três compartilham a base `App\Exceptions\FalhaAoAprovarProposta`, para que uma quarta
causa futura entre no tratamento de graça. Campo nulo na proposta **não apaga** o que a ficha já
tem: quem atualiza só o endereço pelo link público não está pedindo para apagar a profissão.

**Recusar** só marca a proposta como resolvida (status, motivo, quem e quando) — nunca toca em
`Membro`. Proposta pendente **e** proposta em quarentena podem ser recusadas; só a pendente pode
ser aprovada.

**Aprovação em lote** roda o mesmo `aprovar()` proposta a proposta: uma que colide não derruba
as seguintes, entra na lista de conflitos que a tela mostra depois — nunca "aprovamos 50" quando
só 48 entraram.

**Quarentena.** Quando alguém envia a ficha pública sem confirmar a própria identidade (CPF sem
a data de nascimento batendo) e esse CPF já tem uma proposta pendente, a ficha nova não pode
sobrescrever a pendente — mas também não pode simplesmente desaparecer, porque isso apagaria em
silêncio o envio de um visitante honesto que só errou a data. Ela entra como uma segunda linha,
com status **Em quarentena**, fora da fila padrão (que abre filtrada em "Pendente") e fora do
índice único que protege o CPF — por isso as `estatísticas` da fila contam quarentena à parte, e
o filtro de status a lista quando escolhido. Só pode ser **recusada**: aprovar cunharia um
segundo `Membro` para um CPF cuja proposta pendente segue aberta. A secretaria compara as duas e
recusa a que não é a de verdade.

---

## Visitantes e congregados

Quem frequenta sem ser membro. Congregado fica em `visitantes`, e não em `membros`, porque aquela
tabela alimenta contagens e relatórios que não esperam alguém de fora da membresia.

**Situações:** novo, em acompanhamento, sem retorno, virou membro. **Entradas:** recepção, link público,
evento e pequeno grupo.

1. A recepção cadastra com nome e celular. Cada domingo conta uma visita só.
2. Registrar contato tira a pessoa de "novo". Sem contato há 7 dias, quem aceitou contato aparece em
   **Precisa de contato**.
3. **O sistema sugere, a pessoa decide:** a sugestão de congregado aparece depois de 4 visitas, e a de
   sem retorno depois de 90 dias. Nada muda sozinho.
4. **Link público em `/visitante`,** para QR Code. Celular conhecido soma uma visita e não altera o
   cadastro, porque quem digitou pode não ser o dono do número. Nome diferente vira anotação para a
   recepção conferir.
5. **Tornar membro** abre a ficha preenchida. Ao salvar, `ConverterVisitanteEmMembro` liga o visitante
   ao membro e repassa as linhas de `VinculosDePessoa`, tudo na transação do cadastro. CPF de outro
   membro impede a conversão. O batismo faz o mesmo quando nasce o membro.
6. Inscrição de visitante em evento ganha "Cadastrar como visitante", sem aceitar contato: quem se
   inscreve em evento não pediu para ser acompanhado.
7. **Retenção:** sem retorno há mais de 24 meses é anonimizado por `ibpaz:anonimizar-visitantes`, às 4h.
   O pedido do titular vai por `ibpaz:anonimizar-visitante {id}`.

**O padrão de pessoa.** Tabela que registra membro ou visitante usa as duas chaves, `membro_id` e
`visitante_id`, com o trait `TemPessoa`, e entra em `VinculosDePessoa::tabelas()`. Conversão e
anonimização leem de lá, e um teste derruba quem esquecer. `BuscaDePessoas`, em `GET /pessoas/buscar`,
e `PessoaSelect.vue` fazem a busca que respeita congregação e permissão.

---

## Comunicação

E-mail em massa, recados, lembretes automáticos e parabéns.

**Quem recebe.** `PublicoDaComunicacao` é o único lugar que decide. Só membro ativo e, se pedido,
visitante que aceitou contato. O alcance sai de quem envia: usuário de filial não alcança a sede, e
líder só alcança o próprio departamento, mesmo forjando a requisição.

**Campanhas.** Rascunho, teste para o próprio e-mail, envio agora ou agendado.

1. `ProcessarCampanha` fotografa o público em `campanha_destinatarios` e despacha um job por pessoa, na
   fila `comunicacao`, no ritmo de `COMUNICACAO_EMAILS_POR_MINUTO`.
2. Sem e-mail e opt-out ficam registrados como fora do envio, com o motivo.
3. Rodar de novo não reenvia: o job reivindica a linha pendente antes de mandar.
4. Interromper vale para quem ainda não recebeu. Só a campanha sem envio pode ser apagada.

**Opt-out.** Todo e-mail em massa leva link assinado e `List-Unsubscribe`. A página pede um clique,
porque leitor de e-mail abre links sozinho. A pessoa também escolhe no portal. Inscrição e senha
continuam chegando: não são comunicação em massa.

**Recados.** Mural com início, fim e público, no dashboard, no portal e na tela do sino. Conteúdo
editado volta a contar como não lido.

**Lembretes.** Quem quer avisar implementa `FonteDeLembretes` e entra em `DispararLembretes::FONTES`.
`ibpaz:disparar-lembretes` roda a cada 15 minutos e grava em `lembretes_enviados` antes de entregar: o
unique impede o mesmo aviso duas vezes. Fontes atuais: evento inscrito, escala da cozinha e visitante
sem contato. Por padrão só aparecem no sino: e-mail é opção da tela de configuração.

**Parabéns.** Desligado por padrão. `ibpaz:parabenizar-aniversariantes`, às 8h de Cuiabá, uma vez por
ano por pessoa. Quem nasceu em 29/02 recebe em 28/02 nos anos não bissextos.

**Texto rico.** `RichTextField.vue` é o único editor. O backend sanitiza ao gravar com `TextoRico`, e
`v-html` só aparece nesse conteúdo. Imagem sobe pelo recodificador e fica em rota pública com UUID,
porque e-mail não abre URL assinada que expirou.

---

## Agenda

Série é a regra de recorrência: semanal, quinzenal ou mensal (n-ésimo dia da semana). As datas viram
linhas em `programacoes`, porque calendário, PDF e portal consultam por data. `GerarOcorrencias` mantém
12 meses à frente e `ibpaz:estender-agenda` roda no dia 1º, às 3h30. O gerador só acrescenta: não toca
em linha existente e olha as removidas, então o culto cancelado de um domingo não volta. Mês sem quinto
domingo fica sem culto, sem pular de data.

Editar ou remover pede o alcance: só esta data, ou esta e as próximas. O passado nunca muda, e data
editada à mão fica de fora do "próximas".

Cada data pode ter responsáveis por função, e reservar um setor. Conflito de setor avisa depois de
salvar e não bloqueia. Visibilidade: `publica`, `lideranca` ou `interna`, que aparece como "Reservado"
para quem não tem o gabinete. No portal entra só o que é público, mais os compromissos da própria pessoa.

## Tarefas

`/tarefas` abre para qualquer usuário logado, com escopo: sem o módulo, vê o que é responsável ou criou.
Com o módulo, vê a congregação. Tarefa pastoral fica fora das listagens gerais, e o aviso dela não leva
o título, porque pode sair por e-mail.

Mudar status gera movimento na linha do tempo. Concluir tarefa recorrente cria a próxima com o checklist
zerado, e só se a série não tiver outra aberta: reabrir e concluir de novo não duplica. Anexo vai até 6
por tarefa; imagem é recodificada e o download passa pelo controller.

A tarefa pode nascer de um visitante ou de um chamado. A tela manda uma chave (`visitante`, `chamado`),
nunca a classe, e origem de outra congregação é ignorada.

Lembretes novos: pessoa escalada em culto (3 dias antes), tarefa perto do prazo (1 dia) e tarefa atrasada,
um por dia, até 3. A variante do `Lembrete` é o que permite repetir o aviso da mesma tarefa.

## Financeiro

O saldo nunca é guardado: sai do saldo inicial mais o que foi lançado. Toda escrita passa por `LivroCaixa`, onde moram as regras. Soma é feita em centavos.

**Estorno.** O lançamento vira `estornado` e nasce o contrário como `realizado`. O saldo conta os dois, porque os dois aconteceram, e assim um mês fechado continua batendo. Receita e despesa saem do plano de contas: o contrário de uma entrada abate a receita e não aparece como despesa.

**Transferência.** Duas linhas com o mesmo `transferencia_id` e sem plano de contas, o que já as deixa fora de receita e despesa.

**Fundo.** Saída acima do saldo pede confirmação e fica no Activity Log.

**Contagem do culto.** Aberta, conferida, lançada. Quem contou não confere: a segunda conferência precisa vir de outra conta. Lançar gera uma linha no livro por tipo e forma e uma contribuição por item. Sem nome, a contribuição é anônima. Repetir não duplica.

**Fechamento.** Mês fechado recusa lançamento novo e baixa. Estorno passa, e o contrário cai no mês aberto. Só fecha mês já encerrado, com os anteriores fechados desde `data_inicio`. Só o último mês fechado reabre, com motivo: abrir um do meio deixaria o seguinte com saldo velho.

**Eventos.** `evento_movimentos` continua sendo a origem. `EspelhoDoEvento` copia para o livro o que aconteceu a partir de `data_inicio`. Editar sem mudar valor só repõe o vínculo. Sem configuração, conta ou plano, o evento segue e nada é espelhado. Espelho em mês fechado cai no mês aberto, para não travar o evento. Espelho não se estorna pela tela do financeiro: a origem é o evento. Reembolso de inscrição paga antes de `data_inicio` entra como saída nova.

**Contribuição individual.** Nome e valor só com `contribuicoes.visualizar`. O pastor e o conselho fiscal veem totais por tipo. A descrição no livro nunca leva o nome, a grade da contagem vem somada para quem não vê pessoa e nada aparece na ficha do membro. Consulta por pessoa, recibo, informe e Excel entram no Activity Log, sem o valor. Na anonimização, a contribuição perde a pessoa e mantém o valor.

## Contas a pagar, orçamento e conciliação

**Contas a pagar.** Aberta, aprovada, paga. Até a alçada (padrão R$ 1.000,00, em **Contas**) a aprovação é automática. Acima dela, quem cadastrou não aprova e outra pessoa com `financeiro.aprovar` aprova. Em compra parcelada a alçada olha o total, e aprovar uma parcela aprova o grupo. A diferença de centavos vai na última parcela.

Baixar gera o lançamento na mesma transação. Estornar o lançamento devolve a conta para aprovada. Cancelar pede motivo, e conta paga só se desfaz pelo estorno. Conta recorrente gera a próxima ao ser paga, uma vez só por vencimento. Chamado concluído com custo tem o botão "Gerar conta a pagar", sem nada automático.

**Orçamento.** Grade anual por departamento ou da igreja toda. Copiar do ano anterior só funciona em ano vazio. Alterar orçamento aprovado fica no Activity Log. O previsto contra realizado soma os lançamentos efetivos: lançamento estornado e o contrário dele se anulam, então o efeito é contar só o que ficou realizado, e transferência fica de fora por não ter plano.

**Conciliação.** `ImportarExtrato` lê OFX por expressão regular, porque OFX é SGML, e CSV. O arquivo não é guardado. Linha sem identificador do banco ganha uma chave pelo conteúdo, com a ordem entre as iguais: dois Pix iguais no mesmo dia são dois movimentos, e o mesmo arquivo de novo não duplica. A sugestão é mesmo valor em até 3 dias, e quem confirma é a pessoa. Lançamento conciliado não estorna antes de desfazer. O fechamento avisa as linhas pendentes e não impede.

**Exportação contábil.** CSV com débito e crédito vindos de `codigo_contabil`. Faltou código, a tela lista o que falta e não gera. Contribuição avulsa sai somada por tipo, conta e dia. Célula que começa com `=`, `+`, `-` ou `@` leva apóstrofo, para a planilha não executar.

**Relatórios.** Na central, grupo Financeiro, em PDF e Excel. O conselho fiscal abre a central só por este grupo.

## Contribuição online

Dízimo e oferta por Pix e cartão à vista, no portal e em `/contribuir`. Reaproveita `MercadoPagoCliente`: `criarOrdem()` recebe agora a interface `CobrancaDoGateway`, que `EventoPagamento` e `ContribuicaoPagamento` implementam. A referência da contribuição é `contribuicao-pagamento-{id}`. O formato do evento não mudou, e `ConciliarOrdemDoMercadoPago` decide pelo prefixo.

**Uma tentativa, uma ordem.** Cartão recusado encerra aquele pagamento e a pessoa começa de novo. A chave de idempotência é fixa por pagamento, e o número de tentativas fica no limitador.

**Anônima é o padrão.** Nome e e-mail só para quem quer recibo, com consentimento. Quem se identifica como membro usa CPF e nascimento, com a resposta igual conferindo ou não. Se não conferir, a contribuição segue sem vínculo. O CPF não é gravado. Contribuição anônima usa o e-mail da igreja como pagador, porque a API exige um.

**Conciliação.** Aprovado gera contribuição `online` e lançamento na conta `online` da configuração, ou na conta com "Mercado Pago" no nome, ou na primeira digital. Sem conta, valor divergente, pagamento depois de cancelado, estorno parcial e chargeback ficam com `conferir`, e a tesouraria é avisada. Na tela, uma pessoa lança ou dispensa. Estorno pelo painel do Mercado Pago estorna lançamento e contribuição, em mês aberto. Lançamento conciliado no extrato vira `conferir` em vez de estornar.

**Tarifa do Mercado Pago.** Não é gerada automaticamente. Fica para a conciliação até o teste real mostrar se a resposta da ordem traz o valor líquido.

**Expiração.** `ibpaz:expirar-inscricoes` cobre pagamentos aguardando há mais de 24 horas, consultando a ordem antes. Mercado Pago fora do ar não cancela nada.

**Portal.** Seção Contribuir, histórico por ano, recibo, informe e lembrete mensal, dia 5, sem valor, só para quem ligou. Tudo vem da ficha logada, sem id de pessoa na URL. O portal abre o pagamento com recarga inteira, porque a CSP do Mercado Pago só vale se a página nascer na rota dele.

## Departamento infantil

Criança só sai com quem pode retirá-la. `criancas` é cadastro próprio, porque `membro_filhos` é apagada e recriada a cada edição da ficha. "Trazer filhos da ficha" copia nome e nascimento, vincula o membro e o cônjuge, não duplica e ignora quem não tem nascimento ou já fez 18 anos.

**Consentimento.** Sem autorização de um responsável, o cadastro é mínimo: nada de saúde nem imagem, e a criança aparece em pendências. No check-in ela entra só como atendimento do dia, com confirmação do operador. A autorização vem pelo portal ou pelo registro do termo em papel.

**Entrada.** Busca por criança ou responsável, ou QR. Sala sugerida pela idade em Cuiabá. Sala cheia avisa e o operador decide. Alergia e necessidade especial aparecem em destaque. O código de 4 caracteres é mostrado uma vez e impresso em duas vias. No banco fica só o hash.

**Saída.** QR do responsável, ou código mais a pessoa que está retirando. Os dois exigem `pode_retirar`, lido na hora: tirar a permissão invalida o QR sem revogar nada. Cinco códigos errados bloqueiam a criança para o código. Recusa é tela vermelha, sem atalho. Sem código, a retirada excepcional exige motivo e outro operador com `infantil.excepcional`, confirmando com a própria senha, e fica no Activity Log. A sessão não encerra com criança sem check-out.

**Chamar o responsável.** Mostra o telefone e, com WhatsApp ativo, envia texto fixo, sem dado de saúde. Fica em `infantil_chamados`.

**Proteção.** Alergias, medicamentos, necessidades e observações ficam criptografados e fora de Excel, PDF de lista, campanha e lembrete. Etiqueta leva primeiro nome, sala e código. Abrir a ficha fica no log. Foto só com `autoriza_imagem`, e tirar a autorização apaga a foto. Criança fica fora do reconhecimento facial. Responsável anonimizado sai do cadastro, e se a criança ficar sem ninguém a equipe é avisada. `ibpaz:anonimizar-criancas` roda todo dia e anonimiza aos 18 anos (`IBPAZ_INFANTIL_IDADE_LIMITE`), mantendo os check-ins para os números.

## Escola Dominical

Períodos, classes, professores, matrículas de membro, visitante ou criança, aulas e chamada. Só um período ativo por congregação. Encerrado é leitura, menos para o administrador.

**Chamada.** Idempotente, com `updateOrCreate`. Quem se matriculou depois da aula fica fora da conta dela. Justificada não entra no percentual, e sem chamada o percentual é nulo: "ainda não houve aula" é diferente de "faltou a todas".

**Matrícula.** Uma ativa por período e pessoa, garantida pela coluna `chave_ativa`, que só a ativa preenche. Transferir encerra a matrícula e abre outra, e o histórico fica na classe anterior.

**Promoção.** A tela sugere a classe da idade em Cuiabá, permite ajustar cada aluno e só grava ao confirmar, numa transação. Rodar de novo não duplica. Quem fica sem classe não segue.

**Oferta.** "Enviar oferta à tesouraria" soma as ofertas do domingo e abre uma contagem de culto, sem lançamento direto: a dupla conferência continua. Aula enviada não muda de oferta nem entra de novo na soma.

**Faltas.** Três faltas seguidas põem o aluno em "Precisa de contato", e o titular recebe lembrete. Nada vai para o aluno. Outro lembrete avisa o titular, no domingo à tarde, se a chamada não foi lançada.

**Professor.** Age pelo portal, pelo vínculo da ficha com a classe, sem papel novo. Classe alheia dá 404. Vê nome, foto e frequência. Em criança com dado de saúde vê só "ver orientação com o departamento infantil".

## Pequenos grupos

Na interface é PG. Rede, região, PG, líderes e participantes, tudo com histórico: sair ou trocar de líder fecha o vínculo com data, e nada se apaga.

**Relatório.** O líder lança pelo portal: data, tema, os quatro contadores, observações, pedidos de oração e presença. O total é sempre a soma feita no servidor. Marcar presença sugere os contadores pela idade e pelo batismo na ficha, e o líder ajusta para somar quem veio sem cadastro. Reunião não realizada também é relatório: exige motivo e zera os números. O portal aceita até 15 dias depois (`IBPAZ_PG_DIAS_PARA_LANCAR`). Mais antigo só pela tela interna, com a permissão do módulo.

A tela interna é `/pgs/{grupo}/reunioes/lancar`. Corrigir é relançar a mesma data, e o formulário abre com o que está gravado. Relatório não tem exclusão. Quem não lê pedidos, observação de presença e lista de presentes corrige sem vê-los: o que vai em branco fica como estava, no portal também. Marcar a reunião como não realizada continua limpando tudo.

Em `/pgs/relatorios` ficam todos os relatórios, com filtros, busca por PG e tema, e leitura de cada um. A busca não olha pedidos nem observações. O PDF traz o líder titular na data da reunião e os presentes, que seguem a regra da observação de presença. O Excel leva líder, região, tema e lista de presença, esta por PG e só para quem pode vê-la. Se a pessoa não vê nenhuma, a coluna não sai. Pedidos e observações continuam fora. Consolidado e Excel usam o período, a região e a rede da tela de PGs.

**Participantes e líderes.** `/pgs/participantes` lista quem está em PG, com a última reunião tirada de `pg_presencas`. O cálculo é por vínculo com o PG, então quem foi multiplicado começa do zero no PG novo. Passou de 29 dias, a linha ganha destaque. Quem nunca veio conta desde a entrada. A observação do participante segue a regra dos pedidos de oração. `/pgs/lideres` mostra os vínculos abertos, sem telefone.

**Temas e regiões.** Cada tema tem o material da semana, o PRÉ e o PÓS, em PDF de até 20 MB. Tema usado em relatório não pode ser excluído, porque a chave é `nullOnDelete` e o histórico perderia o título. Dá para editar. Região só sai sem nenhum PG, contando encerrados e excluídos.

**Localização.** Com latitude e longitude, o detalhe e o mapa mostram o link do Waze e o de compartilhar no WhatsApp, sem número. Só para quem vê o endereço.

**Vínculos.** Um titular por vez. Pessoa em outro PG ativo pede confirmação, e quem lidera outro passa direto.

**Multiplicação.** O assistente escolhe líder, anfitrião e quem vai. Cria o PG com `origem_pg_id`, muda os vínculos com data e marca `multiplicado_em`. O PG de origem continua ativo.

**Encerrar** exige destino ou saída para cada participante.

**Declarados sem vínculo.** Lista quem disse no pré-cadastro que está em PG e não tem vínculo, com sugestões por nome. Nada é automático.

**Dados sensíveis.** Pedidos de oração só para o líder titular, o supervisor e quem administra o módulo: auxiliar, em formação e secretaria não veem. Ficam fora de Excel, campanha e painel. Endereço só para quem participa, lidera, supervisiona, coordena ou administra. O mapa segue a mesma regra, porque o ponto é a casa de alguém. Observações de presença e pedidos de oração são apagados depois de 5 anos por `ibpaz:limpar-observacoes-de-pg`, e os números ficam.

**Mapa.** Leaflet (BSD-2) com blocos do OpenStreetMap, sem chave. A CSP já permitia imagens `https:`, então não precisou mudar.

**Legado.** A importação não foi feita: depende do aval do Bruno. Nada do legado entrou no repositório.

## Gabinete pastoral

Agenda, atendimentos e acompanhamentos dos pastores. É o dado mais sensível do sistema, e a regra de leitura vale por registro: o papel de pastor abre o módulo, mas quem lê é o autor. Com compartilhamento, lê quem tem `gabinete.visualizar`. O compartilhamento pede confirmação à parte e só o autor imprime.

`resumo`, `encaminhamentos`, `motivo` e `categoria` ficam cifrados com a `APP_KEY`, saem do `toArray` por `$hidden` e não vão para o Activity Log. Cada leitura e impressão gera registro no log `gabinete`, sem conteúdo. Listagens não trazem preview.

A secretaria (`gabinete-agenda`) marca, remarca e cancela vendo dia, hora, nome e status. A agenda geral recebe uma programação interna com o título "Reservado". O portal oferece "Falar com o pastor", com vagas calculadas de `gabinete_disponibilidades` menos agendamentos, bloqueios e cultos em que o pastor é responsável. O assunto é uma categoria fechada, sem texto livre. O membro pode pedir e desistir. Quem confirma é o pastor.

Excluir uma pessoa apaga agendamentos, atendimentos e acompanhamentos dela, e a reserva na agenda. Pastor desligado perde o acesso no ato. O administrador transfere os registros para outro pastor em uma tela que mostra só a quantidade.

## Patrimônio

Cadastro de bens com plaqueta (`IBP-000123`), QR, fotos, documentos, movimentos e inventário. A plaqueta sai de um contador próprio dentro de transação com trava, então bem excluído nunca devolve o número. O QR leva só a URL `/patrimonio/plaqueta/{plaqueta}`, que exige login.

Compra realizada em conta do plano com `imobilizado` aparece em Aguardando tombamento. A fila não é uma tabela: sai da consulta ao livro-caixa dos lançamentos que ainda não têm bem. Quem tomba escolhe nome, categoria, setor e unidades. O valor é rateado com a sobra dos centavos na última unidade, e a trava no lançamento impede tombar duas vezes. Se a conta a pagar for estornada e paga de novo, o novo lançamento não volta à fila. O estorno de bem já tombado avisa a equipe do patrimônio e mantém o bem.

Todo movimento (transferência, empréstimo, devolução, manutenção, retorno, baixa) grava histórico e muda o bem na mesma transação, em `MovimentarBem`. Baixa exige motivo. Acima da alçada (padrão R$ 1.000,00, em Categorias de bens) fica pedida até outra pessoa aprovar. Venda gera a entrada na tesouraria por um botão, uma vez só.

Inventário fotografa os bens na abertura. A conferência por QR grava `outro_setor` sem mudar o cadastro, e concluir marca o resto como `nao_encontrado` sem baixar nada. O relatório de divergências tem ação em lote para atualizar o setor. Depreciação linear só para relatório.

Chamado ganha `bem_id`. O bem só sai de uso se a pessoa marcar. Setor com bem não pode ser excluído. Valor de aquisição só para quem tem `patrimonio.editar` ou `financeiro.visualizar`. Líder vê os bens do próprio departamento.

## WhatsApp

Integração com a Evolution API, porte do `alugia`. A igreja cadastra quantas conexões quiser em
**Comunicação > WhatsApp**, cada uma com URL, chave e instância. Só o administrador acessa.

**Status.** `ClienteDaEvolution::estado()` é o único lugar que interpreta a resposta. Erro 5xx, 429,
rede fora e reconexão do Baileys são inconclusivos e não mudam a conexão: oscilação não é queda.
`ibpaz:verificar-whatsapp` confere a cada 5 minutos, e a queda confirmada avisa o administrador no sino.

**Webhook.** O botão gera um token, grava só o sha256 e chama `webhook/set`. **Conferir** compara URL e
eventos com o que está na Evolution. A URL parte do `APP_URL`. No boot,
`ibpaz:atualizar-webhooks-whatsapp` reconfigura quem está com a lista de eventos antiga.

**Envio.** Toda saída passa por `EnfileirarWhatsApp`, e o job segue esta ordem: reivindica a linha,
campanha interrompida, opt-out, conexão fora do ar e só então a chamada. Telefone que não normaliza não
vira tentativa, e resposta 200 sem `key.id` é falha. Sem conexão, a mensagem fica guardada por até 7 dias
e sai na reconexão. O texto é apagado depois do envio.

**Ritmo.** A Evolution usa protocolo não oficial, e rajada derruba o número. `AgendaDeEnvio` reserva um
horário por mensagem: intervalo de 30 a 90 segundos, das 8h às 20h de Cuiabá, até 300 por dia por conexão.
Com esse teto, 400 pessoas levam 2 dias, e a tela avisa antes do envio.

**Opt-out.** Quem responde PARAR, SAIR ou similar sai da lista em todas as fichas com aquele número, com
e sem o nono dígito. Texto de conversa recebida nunca é gravado. O sistema não responde ao pedido.

Campanhas e lembretes podem sair por WhatsApp. Parabéns continua só por e-mail.

---

## Batismo

Turmas com aulas, candidatos, chamada de presença e batismo em lote.

O candidato preenche **a mesma ficha do membro** — literalmente os mesmos componentes Vue e os
mesmos campos no banco (`CandidatoBatismo::camposComuns()`). É o que garante que, ao batizar,
nada seja redigitado.

**Quem já é membro** é inscrito pelo atalho "Inscrever membro": a ficha vem preenchida do
cadastro e o batismo é gravado na ficha que já existe — não nasce uma segunda pessoa. Cada
membro só pode ter uma candidatura viva por vez.

**Fluxo:** candidato inscrito → em aulas → batizado.

Ao registrar o batismo:

- se o candidato marcou **"deseja ser membro"**, `RegistrarBatismo` copia os campos comuns para
  a tabela `membros`, com `forma_entrada = batismo`;
- o `membro_id` gravado no candidato impede que o mesmo batismo vire dois membros;
- quem não quis ser membro fica registrado como batizado e pronto.

A **chamada** é feita numa grade aula × candidato. O rascunho vive no navegador até o envio —
numa turma de 30, uma requisição por clique seria insuportável.

---

## Transferências

**Saída:** o membro sai para outra igreja. Gera a carta de transferência em PDF e muda o status
para `transferido`.

**Entrada:** membro novo com `forma_entrada = transferencia`, registrando a igreja anterior.

A tela mostra entradas e saídas lado a lado, no mesmo período.

---

## Departamentos

Os **21 departamentos** da IBPaz vêm de seeder idempotente, já com os líderes atuais: Atitude
Jovens, Atitude Mulher, Atitude Solidária, Atitude Teen, Coral, Dep. Dança Restaurar, Dep.
Infantil Kid's, Bom Samaritano, Dep. Teatro, Diáconos, EBD, Dejoca, Livraria, Louvor, Mídia,
PG's, Projeto de Deus, Recepção, Secretaria, Tesouraria e Geral.

Cada departamento tem **líderes** e **participantes**. Participação tem entrada e saída: quem
sai continua no histórico com a data de saída, não desaparece.

A liderança é escolhida **entre os membros cadastrados** da mesma congregação do departamento;
o campo de nome livre fica para quem ainda não tem ficha. Vincular apaga o nome livre — os dois
preenchidos deixariam a tela mostrando um nome e o banco guardando outro.

O **líder de departamento** enxerga membros e edita o próprio departamento — o recorte "o meu
departamento" é aplicado na consulta, não na permissão.

Saída: lista de participantes em Excel.

---

## Manutenção

Chamados sobre os **14 setores** do patrimônio: Templo Principal, Recepção Principal, Corredor
Principal, Salão Maria Kleim, Salas Corredor Principal, Secretaria e Gabinetes, Sala Parte
Superior, Departamento Infantil — Bloco 1 e Bloco 2, Espaço Gourmet, Studio, Cozinha e
Almoxarifado, Quadra e Estacionamento, Guarita e Apartamento.

**Prioridades:** baixa, média, alta, urgente.
**Fluxo:** aberto → em andamento → concluído (ou cancelado a qualquer momento).

Regras:

1. O fluxo é validado pelo enum (`StatusChamado::permiteIrPara()`) — não se pula de "aberto"
   para "concluído" sem passar por "em andamento".
2. **Cada movimento vira linha na linha do tempo**, com status anterior, novo, observação e
   autor. A abertura é o primeiro movimento.
3. Concluir exige **data de conclusão**; o **custo** é opcional e entra no total por setor.
4. A fila é ordenada por prioridade e depois por data de abertura.
5. Fotos do problema: até 6 por chamado, validadas por tipo e tamanho.

---

## Cozinha

Escala de refeições por dia e turno (manhã, tarde, noite), com responsável, equipe e cardápio.

- A grade do mês traz os **domingos**, os dias que já têm escala e os dias abertos pelo botão
  "Escalar em outro dia" — sábado de evento, semana santa e virada do ano são escala de verdade.
- Não existem **duas escalas para o mesmo dia e turno** na mesma congregação.
- O responsável pode ser um departamento (a escala do mês costuma girar entre eles) ou um
  membro.
- A equipe é montada a partir dos membros ativos; há um atalho que sugere a equipe puxando os
  participantes do departamento escolhido.
- Saída: escala do mês em PDF, do jeito que vai para o mural.

---

## Calendário

Programação anual da igreja: cultos, ensaios, reuniões, eventos, datas comemorativas.

- Cada tipo de programação tem cor própria, e é ela que aparece no calendário.
- Programação criada por um **evento** aparece automaticamente e some junto com ele.
- Uma programação que **toca** o período pertence a ele: um retiro de 28/12 a 03/01 aparece nos
  dois anos.
- Saída: calendário anual ou mensal em PDF.

---

## Eventos

O módulo mais completo, com 7 abas: **dados, equipes, inscrições, cardápios, compras, cantina e
financeiro**.

Regras que importam:

1. **Cada origem tem no máximo um lançamento financeiro vivo.** Inscrição, compra e item de
   cantina geram o movimento sozinhas, ligadas por relação polimórfica — não por texto na
   descrição.
2. **Cancelar não apaga.** O lançamento original fica como histórico e entra uma saída de
   estorno. Quem olha o relatório vê o que aconteceu, não uma versão limpa.
3. Categorias automáticas não podem ser lançadas à mão — o valor entraria duas vezes.
4. **Evento concluído ou cancelado é somente leitura**, exceto para o administrador, que precisa
   poder corrigir depois.
5. Inscrição respeita as **vagas**; canceladas liberam vaga.
6. Inscrição exige membro **ou** nome de visitante — não os dois vazios.
7. A **lista de presença** sai das inscrições confirmadas, por dia, e gerar duas vezes não
   duplica ninguém.

Saídas: ficha de inscrição, lista de presença em PDF, inscritos em Excel, relatório financeiro
em PDF.

---

### Inscrição pelo link e pagamento

Na aba Inscrições o evento pode abrir um link público, para membros e visitantes ou só para
membros. O link recebe inscrição com o evento em "Inscrições abertas" ou "Em andamento".

1. **Membro é conferido na ficha.** CPF e data de nascimento são comparados com `membros`, sem
   API externa. Vale para status ativo ou inativo, de qualquer congregação. Transferido,
   desligado e falecido contam como visitante, e num evento só de membros são recusados.
2. **Evento gratuito** confirma na hora. **Evento pago** reserva a vaga como pendente por
   `MERCADOPAGO_PRAZO_PAGAMENTO_DIAS` (2 dias, sem passar do fim do evento).
3. **O pagamento acontece na tela do IBPaz** (Checkout Transparente), em `/inscricao/{token}`, com
   Pix ou cartão à vista. O Pix mostra QR Code e copia e cola, e a tela confirma sozinha. O cartão
   usa o Card Payment Brick: os campos são do Mercado Pago, e só o token chega ao servidor. O CPF
   segue para o Mercado Pago e não é gravado. Boleto ficou de fora: exige endereço completo e prazo
   de pelo menos 3 dias, maior que a reserva da vaga.
4. **Cada tentativa é uma ordem.** Cartão recusado não derruba a inscrição, e a pessoa tenta de
   novo. Só há uma tentativa aberta por vez: trocar de Pix para cartão cancela a ordem anterior, e
   se o cancelamento falhar a nova não é criada, porque o Pix pode já estar pago.
   O status sai sempre da API: o webhook só avisa que a ordem mudou, e
   `ConciliarOrdemDoMercadoPago` consulta `GET /v1/orders/{id}` antes de decidir.
5. **Dinheiro que não encaixa vai para revisão.** Pagamento de inscrição já cancelada, valor menor
   que o devido, estorno parcial e chargeback ficam marcados com "Conferir no Mercado Pago". Uma
   pessoa decide.
6. **Cancelar inscrição paga pelo link estorna de verdade.** Se o Mercado Pago recusar, a
   inscrição continua ativa e o financeiro não muda.
7. **`ibpaz:expirar-inscricoes`** roda de hora em hora e é quem libera a vaga no fim do prazo.
   Consulta a ordem antes de cancelar, então um webhook perdido não derruba quem pagou. Com o
   Mercado Pago fora do ar, nada é cancelado.

### Credencial e portaria

Inscrição confirmada ganha um QR Code: `IBP1.{evento}.{inscricao}.{assinatura}`, assinado com chave
por evento (`CredencialDoEvento`). Não há tabela de credenciais: o código é derivado da inscrição, e
quem decide se ele vale é o status dela. Cancelou, o QR para de abrir a porta. O QR aparece em
`/inscricao/{token}`, vai no e-mail de confirmação como PNG incorporado e sai na ficha em PDF, o que
cobre também quem foi inscrito pela secretaria.

Em **Agenda > Portaria** (`/portaria`) o operador escolhe o evento e confere as credenciais pela
câmera, por leitor USB ou pela busca por nome.

1. **Verde:** inscrição confirmada, primeira entrada do dia. A presença é registrada.
2. **Amarelo:** já entrou hoje. Mostra a hora e quem registrou, e não grava nada.
3. **Vermelho:** QR inválido ou de outro evento, inscrição pendente ou cancelada, evento cancelado ou
   fora da data.
4. A entrada grava em `evento_presencas`, a mesma lista da aba Presença, para não existirem duas
   contagens. Evento de vários dias aceita uma entrada por dia, no fuso de Cuiabá.
5. Ficou de fora do que o `app-eventos-crecimt` tem: modo offline, liberação manual com motivo,
   2ª via e revogação de credencial.

## Usuários

Quem entra no sistema. Cada usuário tem **um papel** e, opcionalmente, uma congregação.

- Usuário **sem congregação** vê a igreja inteira (é o caso de administrador e pastor).
- Desativar um usuário vale **na hora**: o middleware `usuario.ativo` derruba a sessão na
  requisição seguinte, sem esperar o logout.
- O administrador pode redefinir a senha de qualquer usuário.
- Ninguém apaga a própria conta pela tela de usuários.

---

## Relatórios

Central com 9 relatórios, agrupados por módulo e filtrados pela permissão de quem abriu:

| Relatório | Formato |
|---|---|
| Membros (listagem filtrada) | Excel |
| Aniversariantes do mês | PDF |
| Membros por departamento | PDF |
| Membros sem departamento | PDF |
| Entradas e saídas por período | PDF |
| Turmas de batismo | PDF |
| Batizados no período | PDF |
| Chamados de manutenção por setor | PDF |
| Consolidado financeiro dos eventos | PDF |

Todos passam pelo escopo de congregação, e os que trazem dado pessoal levam o aviso de LGPD no
rodapé.

---

## Dashboard

Quatro indicadores, quatro gráficos e três listas rápidas. **Cada bloco só é calculado para quem
pode vê-lo** — quem não tem `manutencao.visualizar` não paga a consulta dos chamados nem recebe
o dado. Cache de 5 minutos por bloco, com a congregação na chave.

## Galeria de fotos

Álbuns por congregação, privados até alguém publicar. O envio é em lote: o navegador comprime cada foto para no máximo 2000 px e 900 KB, no mesmo desenho do site do CRECI-MT, e o servidor recodifica para 2000 px e gera miniatura de 480 px. Formatos aceitos: JPG, PNG e WebP. HEIC só abre no Safari.

Cada evento pode ter um álbum, criado na aba Fotos. Ele nasce com o nome e a data do evento.

## Reconhecimento facial

Roda no navegador de quem opera, com `@vladmandic/face-api` (MIT, última versão de fevereiro de 2025) e os modelos em `public/modelos-faciais/` (12 MB, cacheados pelo navegador). A foto não vai para serviço de terceiros.

1. A secretaria registra a autorização na ficha, ou o próprio adulto no portal.
2. Em Galeria > Reconhecimento facial, **Preparar rostos** calcula o descritor da foto da ficha, que precisa ter um rosto só.
3. Cada foto enviada é analisada ali mesmo. O servidor compara com os membros autorizados da congregação do álbum.
4. Distância até 0,5 e pelo menos 0,05 de folga para o segundo colocado viram sugestão. Quase empate não sugere nada.
5. Alguém da equipe confirma ou recusa. O portal só mostra o que foi confirmado.

Trocar a foto da ficha descarta o descritor. Marcação manual continua disponível para quem não autorizou.

## Site da igreja

O sistema é a fonte do conteúdo do site institucional, que o lê pela [API do site](api-site.md). O módulo `site` tem três telas, todas por congregação (seletor no topo quando o usuário vê mais de uma): **Configuração**, **Banners** e **Liderança**. Os campos de vitrine dos ministérios ficam na tela do departamento.

**Configuração.** Um registro por congregação em `site_configuracoes`: apresentação (texto formatado, limpo no servidor), missão, visão, valores e notas da programação (listas de título e texto), WhatsApp, links de Instagram, Facebook, YouTube, grupo de WhatsApp e mapa, latitude e longitude, dados do PIX (tipo da chave, chave, recebedor, CNPJ e imagem do QR code) e a coordenação dos PGs (nome, WhatsApp e texto de convite). Endereço, telefone e e-mail não se repetem aqui: vêm do cadastro da congregação.

**Banners.** Título, rótulo, texto, botão (texto e link), imagem, ordem, "No ar" e janela de datas. O site só recebe o banner ativo e dentro da janela. Apagar o banner apaga a imagem.

**Liderança.** Nome, cargo, descrição, foto, Instagram e ordem. O vínculo com um membro é opcional e serve só de referência interna: a API nunca devolve o `membro_id`.

**Ministérios.** No card **Vitrine no site** do departamento, o campo **Mostrar no site** liga a vitrine, e o departamento só aparece se também estiver ativo. Rótulo, público, lema, horário, descrição para o site, imagem e ordem são próprios da vitrine. A descrição interna do departamento nunca é publicada. Cada líder ganha um **cargo** exclusivo do site. Líder cadastrado como membro só aparece enquanto a ficha tiver status de membro atual (desligado, anonimizado, falecido ou transferido some do site); nome livre sai como foi digitado. Editar a vitrine exige `site.editar` e alcance sobre a congregação do departamento, não `departamentos.editar`.

**Programação.** A agenda do site mostra só as ocorrências com **Quem vê** igual a "Pública (igreja e site)". "Só a liderança" e "Interna" nunca saem. A série recorrente também tem esse campo, e o gerador de datas o copia para cada ocorrência nova, de modo que uma série interna não volta a ficar pública quando o horizonte de 12 meses avança. "Esta e as próximas" propaga a visibilidade.

**Tokens.** Gerados e revogados em Configuração, no card **Acesso da API**, só por quem vê todas as congregações. Guardam hash SHA-256, nome, último uso (atualizado no máximo uma vez por minuto), criador e data de revogação. O texto aparece uma única vez e não vai para log nem para o histórico de atividades.

**Imagens.** Banner, líder, ministério e QR code passam pelo recodificador: viram JPEG de até 1920 px, com nome UUID em `ibpaz/site/`, entregues pelo sistema em `/api/site/v1/imagens/{uuid}`. O bucket continua privado. Trocar ou apagar uma imagem remove o arquivo antigo.

**Anonimização e LGPD.** `ibpaz:anonimizar-membro` também limpa `site_lideres` do membro e o histórico de atividades desse líder. PG sai com `bairro` e `cidade` apenas, e líder com primeiro e último nome.

**Congregação.** Conteúdo do site conta como vínculo: congregação com banner, líder ou configuração não pode ser apagada.

## Portal do membro

Em `/portal`, a pessoa vê os departamentos em que lidera ou participa, os próximos compromissos ligados a eles ou aos seus eventos, as inscrições e equipes de eventos, as escalas da cozinha e as fotos em que foi confirmada. A secretaria libera na ficha, que precisa ter e-mail, e recebe uma senha temporária para entregar. Quem já tem conta com o mesmo e-mail só ganha o vínculo.
