# Manual do usuário — Sistema IBPaz

Este manual é para quem usa o sistema no dia a dia da igreja. Não é preciso entender nada de
tecnologia para acompanhar.

> **Como ler:** procure o seu perfil no índice e vá direto para a parte que interessa. Cada
> tarefa está em passos numerados, na ordem em que aparecem na tela.

> **Capturas de tela:** este manual está escrito para funcionar sem imagens. As telas devem ser
> capturadas com dados reais de treinamento, depois da instalação em produção, e inseridas ao
> lado dos passos correspondentes (cadastro de membro, turma de batismo, evento completo, escala
> da cozinha e chamado de manutenção).

## Índice

- [Primeiros passos](#primeiros-passos)
- [A tela inicial](#a-tela-inicial)
- [Para a secretaria](#para-a-secretaria)
- [Para o pastor](#para-o-pastor)
- [Para o líder de departamento](#para-o-líder-de-departamento)
- [Site da igreja](#site-da-igreja)
- [Perguntas frequentes](#perguntas-frequentes)

---

## Primeiros passos

### Entrar no sistema

1. Abra o endereço do sistema no navegador.
2. Digite seu **e-mail** e sua **senha**.
3. Clique em **Entrar**.

Se errar a senha cinco vezes seguidas, o sistema bloqueia novas tentativas por um minuto. É
proteção — espere e tente de novo.

### Trocar a senha

1. Clique no seu nome, no canto superior direito.
2. Escolha **Configurações → Segurança**.
3. Informe a senha atual, a nova senha duas vezes, e salve.

> **Troque a senha do primeiro acesso.** A senha inicial foi criada pelo administrador e ele a
> conhece.

### Tema claro e escuro

No mesmo menu do seu nome existe a opção de aparência: **claro**, **escuro** ou **seguir o
sistema**. Não muda nada no funcionamento — só o conforto da vista.

### No celular

O sistema funciona no celular. O menu lateral vira um botão no canto superior esquerdo; toque
nele para abrir a lista de módulos.

---

## A tela inicial

O **Dashboard** mostra o retrato da igreja hoje:

- **Membros ativos** — com a variação em relação ao mês passado.
- **Batizados no ano** e **em aulas de batismo**.
- **Chamados abertos** — fica vermelho quando existe algo urgente.
- **Gráficos** — crescimento de membros, como as pessoas entraram, participação por
  departamento e o resultado financeiro dos eventos do ano.
- **Listas rápidas** — aniversariantes do mês, o que acontece nos próximos 7 dias, a próxima
  escala da cozinha e os chamados na fila.

Você só vê os blocos dos módulos aos quais tem acesso. Se algo não aparece, é porque seu perfil
não usa aquele módulo — não é erro.

Quem tem acesso a todas as congregações pode trocar a congregação no seletor do topo; os números
todos mudam junto.

---

## Para a secretaria

É o perfil que mais usa o sistema. Você tem acesso completo a **membros, batismo,
transferências, calendário e eventos**, e pode consultar os demais módulos.

### Cadastrar um novo membro

1. No menu lateral, clique em **Membros**.
2. Clique em **Novo membro**.
3. Preencha os blocos da ficha — são os mesmos do formulário de papel:
   - **Dados pessoais** — nome, sexo, estado civil, nascimento, naturalidade, pai e mãe;
   - **Endereço e contato** — CEP, endereço, bairro, telefone, celular, e-mail;
   - **Dados profissionais** — ocupação, empresa, contatos do trabalho;
   - **Formação** — escolaridade e curso;
   - **Igreja e batismo** — data, igreja, cidade e estado do batismo; igreja anterior, se houver;
   - **Família** — cônjuge e filhos (clique em **Adicionar filho** para cada um);
   - **Preferências e observações** — dons e talentos, o que a pessoa gosta, por que escolheu a
     IBPaz.
4. Escolha a **forma de entrada** (cadastro inicial, batismo, transferência, aclamação ou
   reconciliação).
5. Se tiver foto, clique em **Selecionar foto**.
6. Clique em **Salvar**.

> Só o **nome** e a **congregação** são obrigatórios. O resto pode ser completado depois — é
> melhor ter a pessoa cadastrada com pouca informação do que não ter.

### Fila de pré-cadastro

Além do cadastro direto, existe uma **fila de propostas** esperando aprovação: fichas que
chegaram prontas pela importação do sistema antigo ou pelo link público de autocadastro, e que
só viram membro de verdade depois que alguém confere.

**Divulgar o link.** O endereço `/pre-cadastro` (ex.: `https://sistema.ibpaz.org.br/pre-cadastro`)
pode ser compartilhado por WhatsApp, redes sociais ou QR code na recepção — não precisa de login
para preencher. A pessoa se identifica com CPF e data de nascimento; se já for membro, a ficha
aparece preenchida para ela conferir e atualizar. Ao final, ela recebe um **protocolo** (por
exemplo `PC-2026-000123`) — é só um número para citar na secretaria se precisar acompanhar o
pedido, não uma senha nem uma chave de acesso.

**Aprovar uma ficha.**

1. No menu lateral, clique em **Pré-cadastros**.
2. Abra a proposta. Se for atualização de alguém que já é membro, a tela mostra **lado a lado**
   só o que mudou — o resto da ficha não precisa ser reconferido.
3. O único campo editável nesta tela é o **sexo** (as fichas importadas do sistema antigo não
   trazem esse dado) — o restante vem exatamente como a pessoa preencheu ou como veio da
   importação. Para corrigir qualquer outro campo, aprove primeiro e edite depois na ficha do
   membro, no módulo **Membros**.
4. Clique em **Aprovar**.

Se o CPF da proposta já pertencer a outro membro cadastrado, o sistema recusa a aprovação e
mostra o conflito, com um link direto para a ficha existente — confira se não é a mesma pessoa
com uma ficha duplicada antes de decidir o que fazer.

**Aprovar em lote.** Na listagem, marque várias propostas **pendentes** e clique em **Aprovar
selecionadas**. O sistema processa uma por uma; se alguma tiver problema (CPF duplicado, por
exemplo), ela fica na fila sem travar as demais, e a mensagem final avisa quantas ficaram
pendentes de conferência — a lista logo abaixo mostra o nome e o motivo de cada uma que ficou de
fora, para não precisar adivinhar quais.

**Conflito de CPF.** Quando a aprovação (individual ou em lote) aponta um CPF que já existe em
outro membro, **não** force nada — o link ao lado do erro leva direto para a ficha existente;
abra os dois cadastros e confirme se são pessoas diferentes (recuse a proposta errada, com o
motivo) ou a mesma pessoa duas vezes (recuse a proposta e, se for o caso, complete os dados que
faltam direto na ficha do membro que já existe).

**Uma linha "Em quarentena".** Aparece quando alguém tentou usar o link público com um CPF que
já tinha uma proposta pendente, **sem** acertar a própria data de nascimento — o sistema não
sabe se é a mesma pessoa tentando de novo ou outra pessoa qualquer, então guarda os dois envios
separados em vez de escolher um sozinho. Essa linha **não pode ser aprovada** — só recusada:
abra as duas propostas (a pendente e a de quarentena), compare os dados e recuse a que não deve
virar cadastro. Se as duas parecerem a mesma pessoa, é sinal de que ela errou a data de
nascimento na tela de identificação.

### Encontrar um membro

Na tela de **Membros**, use a barra de busca (nome, e-mail ou telefone) e os filtros de
**status**, **congregação** e **forma de entrada**. Os filtros ficam guardados enquanto você
navega.

### Imprimir a ficha de um membro

1. Abra o membro.
2. Clique em **Ficha em PDF**.

O arquivo baixa pronto para imprimir, com o aviso de uso exclusivo da igreja no rodapé.

### Mudar o status de um membro

1. Abra o membro.
2. Clique em **Alterar status**.
3. Escolha o novo status (ativo, inativo, transferido, desligado, falecido), a **data** e o
   **motivo**.
4. Confirme.

O sistema guarda todas as mudanças no histórico da ficha, com a data e quem fez. **Nada se
perde.**

### Turma de batismo, do começo ao fim

**1. Criar a turma**

1. Menu **Batismo** → **Nova turma**.
2. Nome da turma, professor e data de início. Salvar.

**2. Inscrever os candidatos**

1. Ainda em **Batismo**, clique em **Novo candidato**.
2. Preencha a ficha — é **a mesma ficha do membro**. O que for preenchido aqui não precisará ser
   digitado de novo depois do batismo.
3. Marque **"deseja ser membro da IBPaz"** se for o caso.
4. Escolha a turma e salve.

**3. Registrar as aulas e a presença**

1. Abra a turma.
2. Em **Aulas**, clique em **Nova aula** e informe data e tema.
3. Para fazer a chamada, clique na aula: abre a lista de candidatos. Marque quem veio e clique em
   **Salvar chamada**.

A grade da turma mostra, de relance, quem está acompanhando e quem está faltando.

**4. Batizar**

- **Um por vez:** abra o candidato e clique em **Registrar batismo**.
- **A turma toda:** na tela da turma, clique em **Batizar em lote**, marque quem foi batizado,
  informe data e local, e confirme.

Quem marcou "deseja ser membro" **vira membro automaticamente**, com forma de entrada
"batismo" e todos os dados já preenchidos. Você não redigita nada.

### Transferências

**Membro que sai para outra igreja:**

1. Abra o membro → **Transferir membro**.
2. Informe a data e a igreja de destino. Confirme.
3. Vá em **Transferências** e clique em **Carta** para baixar a carta de transferência em PDF.

O status do membro passa a "transferido" automaticamente.

**Membro que chega de outra igreja:** cadastre normalmente em **Membros**, escolhendo forma de
entrada **transferência** e preenchendo a igreja anterior.

### Calendário anual

1. Menu **Calendário**.
2. Clique no dia desejado (ou em **Nova programação**).
3. Informe título, tipo (culto, ensaio, reunião, evento, data comemorativa), horário e local.
4. Salvar.

Cada tipo tem uma cor, e é ela que aparece no calendário. Para imprimir o mês ou o ano inteiro,
clique em **PDF**.

### Organizar um evento

O módulo de **Eventos** tem sete abas. A ordem natural de uso:

1. **Dados** — nome, período, local, vagas e valor da inscrição.
2. **Equipes** — quem trabalha no evento, por frente (cozinha, recepção, som…).
3. **Inscrições** — inscreva membros ou visitantes. O sistema controla as vagas e lança o valor
   no caixa do evento sozinho.
4. **Cardápios** — o que será servido em cada dia.
5. **Compras** — o que foi comprado. Cada compra vira uma saída no caixa.
6. **Cantina** — os itens vendidos durante o evento.
7. **Financeiro** — o caixa completo: entradas, saídas e saldo.

> **Cancelar uma inscrição não apaga o lançamento.** Entra um estorno, e o registro original
> continua visível. É assim que a prestação de contas fica honesta.

**Lista de presença:** na aba de inscrições, clique em **Gerar lista** e escolha o dia. Só entram
as inscrições confirmadas. Gerar duas vezes não duplica ninguém. O botão **PDF** imprime a lista
para conferência na porta.

### Escala da cozinha

1. Menu **Cozinha**.
2. Clique no dia e escolha o turno (manhã, tarde ou noite).
3. Escolha o responsável — um **departamento** ou um **membro**.
4. Monte a equipe. Se escolheu um departamento, clique em **Sugerir equipe** para trazer os
   participantes dele.
5. Escreva o cardápio e salve.

Para o mural: **PDF do mês**.

---

### Abrir inscrições pelo link

1. Abra o evento e fique na aba **Inscrições**.
2. Marque **Inscrição pelo link** e escolha quem pode se inscrever: membros e visitantes, ou
   somente membros.
3. Clique em **Salvar** e depois em **Copiar link de inscrição**. É esse link que vai para o grupo
   da igreja.

O link só recebe inscrições com o evento em "Inscrições abertas" ou "Em andamento".

A pessoa informa CPF e data de nascimento. Se for membro, o sistema acha a ficha sozinho e pede só
o e-mail. Visitante preenche nome e telefone. Em evento gratuito a inscrição já sai confirmada.

Em evento pago, a pessoa tem 2 dias para pagar ali mesmo, na tela do sistema, com Pix ou cartão à
vista. Boleto não está disponível. Enquanto isso a vaga fica reservada e a linha aparece como
**Pendente**. Quando o pagamento entra, a inscrição vira **Confirmada**, o valor cai no financeiro do
evento e a pessoa recebe um e-mail. Cartão recusado não perde a vaga: dá para tentar de novo até o
fim do prazo. Se o prazo acabar sem pagamento, a inscrição é cancelada e a vaga volta.

**Cancelar uma inscrição paga pelo link devolve o dinheiro de verdade**, e o sistema pede
confirmação antes. Se o Mercado Pago não aceitar o estorno, a inscrição continua ativa e aparece um
aviso.

A etiqueta **Conferir no Mercado Pago** indica um pagamento que o sistema não conseguiu encaixar,
por exemplo alguém que pagou depois de a inscrição expirar. Abra o painel do Mercado Pago e decida
entre devolver o valor ou inscrever a pessoa à mão.

### Ver um inscrito e reenviar a credencial

Na aba **Inscrições** do evento, clique no nome da pessoa ou no ícone de olho. A janela mostra contato,
situação, pagamento e as entradas registradas na portaria.

Em inscrição confirmada aparece **Reenviar credencial**. Confira o e-mail antes de enviar: se a pessoa
disse que não recebeu, ele pode estar errado, e o endereço corrigido fica salvo na inscrição. Também
funciona para quem foi inscrito pela secretaria: basta preencher o e-mail.

### Credencial e entrada no evento

Quando a inscrição é confirmada, a pessoa vê o QR Code na tela da inscrição e recebe o mesmo código por
e-mail. Quem foi inscrito pela secretaria recebe o QR impresso na ficha de inscrição em PDF.

No dia do evento, abra **Agenda > Portaria** e escolha o evento. Pelo celular, toque em **Ligar
câmera** e aponte para o QR. Com leitor USB, é só ler: o campo já fica selecionado. Quem esqueceu a
credencial é encontrado em **Buscar por nome**.

- **Verde:** pode entrar. A presença já foi marcada.
- **Amarelo:** a credencial já foi usada hoje. A tela mostra a hora e quem registrou. Veja se é a
  mesma pessoa.
- **Vermelho:** não entra por aqui. A tela diz o motivo, como pagamento pendente ou inscrição
  cancelada. Encaminhe para a secretaria.

Para um voluntário cuidar da porta, crie um usuário com o papel **Portaria**. Ele só enxerga essa tela.
A câmera exige o sistema em HTTPS.

### Galeria de fotos

Em **Galeria > Álbuns**, clique em **Novo álbum**. O álbum nasce privado. Para colocar no site, edite o álbum, marque **Publicar no link público** e use **Copiar link**. O link com todos os álbuns publicados fica no botão **Copiar link público**, na lista.

Para enviar fotos, abra o álbum e arraste ou escolha os arquivos. Pode ser um lote grande: o sistema reduz cada foto no seu computador antes de enviar. Fotos de iPhone em HEIC só abrem no Safari. Nos outros navegadores, converta para JPG antes.

Para o álbum de um evento, abra o evento, vá na aba **Fotos** e clique em **Criar álbum do evento**.

### Reconhecimento de pessoas nas fotos

Só entra quem autorizou. Na ficha do membro, clique em **Registrar autorização**. Para menor de idade, quem autoriza é o responsável. Depois, em **Galeria > Reconhecimento facial**, clique em **Preparar rostos**. A foto da ficha precisa mostrar só aquela pessoa.

Nas próximas fotos enviadas, o sistema sugere quem está nelas. Abra a foto para ver a marcação no rosto e confirme ou recuse cada nome, ou use **Confirmar todas** depois de conferir. Quem não autorizou pode ser marcado à mão, em **Marcar membro**. Só as marcações confirmadas aparecem no portal.

Fotos enviadas antes de preparar os rostos ficam sem análise. Use **Procurar rostos** no álbum.

### Portal do membro

Na ficha, clique em **Liberar portal**. A ficha precisa ter e-mail. Anote a senha temporária, que aparece uma vez só, e entregue à pessoa. Ela pode trocar a senha depois por **Esqueceu sua senha?**. Se perder, **Gerar nova senha** cria outra.

A pessoa entra pelo mesmo endereço do sistema e vê departamentos, compromissos, eventos, escalas da cozinha e as próprias fotos. Se uma foto não for dela, clica em **Não sou eu** e ela sai do portal. Para tirar a foto do álbum, fale com a secretaria.

## Para o pastor

Você enxerga a igreja inteira — todas as congregações — e tem acesso a todos os módulos.

### Acompanhar pelo dashboard

O dashboard já responde as perguntas do dia: quantos membros ativos, quantos batizados no ano,
quantos em aulas, o que está previsto na semana e o que está parado na manutenção.

Use o seletor de congregação no topo para olhar sede e filiais separadamente.

### Relatórios

Menu **Relatórios**. Escolha o período, a congregação e clique no relatório:

| Preciso saber… | Relatório |
|---|---|
| Quem faz aniversário este mês | Aniversariantes do mês |
| Quem entrou e quem saiu no período | Entradas e saídas |
| Como está a participação nos departamentos | Membros por departamento |
| Quem ainda não serve em lugar nenhum | Membros sem departamento |
| Como andam as turmas de batismo | Turmas de batismo |
| Quem foi batizado no período | Batizados no período |
| O que está custando na manutenção | Chamados por setor |
| Se os eventos do ano fecharam no azul | Consolidado dos eventos |

Os relatórios saem em PDF prontos para imprimir; a listagem de membros sai em Excel para quem
quiser trabalhar os dados.

> **Membros sem departamento** é o relatório mais útil para o trabalho pastoral: é a lista de
> quem pode ser convidado a servir.

### Congregações

Menu **Congregações**. Cadastre filiais, atualize endereço e contato, ative ou desative.

Desativar não apaga: quem está na congregação continua lá, só não entram cadastros novos.

### Usuários

Menu **Usuários**. Aqui você cria o acesso de quem vai usar o sistema:

1. **Novo usuário** — nome, e-mail, senha inicial.
2. Escolha o **papel**: administrador, pastor, secretaria ou líder de departamento.
3. Escolha a **congregação** — deixe em branco para quem precisa ver a igreja toda.
4. Salvar.

Para tirar o acesso de alguém, use **Desativar**. Vale na hora: se a pessoa estiver com o
sistema aberto, ela é desconectada na ação seguinte.

**Quando alguém esquece a senha**, use **Redefinir senha** na linha do usuário. O sistema sorteia
uma senha nova e mostra ela na tela **uma única vez**, num aviso que você precisa fechar:

> **Anote antes de fechar.** A senha não fica guardada em lugar nenhum — nem o administrador
> consegue vê-la de novo depois. Se a janela fechar antes de você anotar, é só redefinir outra vez.

Passe a senha para a pessoa e peça que ela troque no primeiro acesso (**Perfil → Segurança**).

---

## Para o líder de departamento

Você acompanha o seu departamento e consulta a lista de membros.

### Ver quem está no departamento

1. Menu **Departamentos**.
2. Clique no seu departamento.

A tela mostra os líderes, os participantes ativos e o histórico de quem já passou por ali.

### Incluir alguém

1. Na tela do departamento, clique em **Adicionar participante**.
2. Busque o membro pelo nome (só aparecem membros ativos).
3. Informe a **função** e a **data de entrada**. Salvar.

### Registrar a saída de alguém

1. Encontre a pessoa na lista.
2. Clique em **Registrar saída** e informe a data.

A pessoa sai da lista de ativos, mas continua no histórico — o departamento não perde a memória
de quem serviu.

### Levar a lista para a reunião

Clique em **Exportar** para baixar a lista de participantes em Excel.

---

## Site da igreja

O site da igreja lê os textos, os banners, a liderança, os ministérios e a agenda direto do sistema. Mudou aqui, o site mostra em poucos minutos. Não precisa chamar ninguém para mexer no código.

Os itens ficam no menu **Site**, com **Configuração**, **Banners** e **Liderança**. Quem tem acesso a mais de uma congregação escolhe, no alto da tela, de qual está cuidando. Cada congregação tem o próprio conteúdo, e o site de cada uma mostra só o que é dela.

### Editar os textos, os contatos e a doação

1. Abra **Site > Configuração**.
2. Em **Quem somos**, escreva a apresentação da igreja, a missão, a visão e os valores. Para cada valor, clique em **Adicionar valor** e preencha o título e o texto.
3. Em **Notas da programação**, coloque os avisos fixos que aparecem junto dos horários, como estacionamento ou culto infantil.
4. Em **Contatos e redes**, preencha o WhatsApp e os links do Instagram, do Facebook, do YouTube, do grupo de WhatsApp e do mapa. Endereço, telefone e e-mail não ficam aqui: vêm do cadastro da congregação, em **Congregações**.
5. Em **Doação**, escolha o tipo da chave PIX, digite a chave, o nome de quem recebe e o CNPJ, e envie a imagem do QR code.
6. Em **Coordenação dos PGs**, informe o nome e o WhatsApp de quem recebe os interessados em pequeno grupo e o texto de convite. O site não mostra o telefone dos líderes de PG. As pessoas falam com essa coordenação.
7. Clique em **Salvar configuração** no fim da tela.

### Banners

Banner é cada slide grande do início do site.

1. Abra **Site > Banners** e clique em **Novo banner**.
2. Preencha o título e envie a imagem. Rótulo, texto e botão são opcionais. Se quiser botão, preencha o texto e o link.
3. Em **Ordem**, o número menor aparece primeiro.
4. Para o banner valer só num período, preencha **Mostrar a partir de** e **Mostrar até**. Fora dessas datas ele some sozinho.
5. Clique em **Cadastrar banner**.

Para tirar um banner do ar sem perdê-lo, abra o banner e desmarque **No ar**. Para apagar de vez, use a opção de excluir na lista.

### Liderança

1. Abra **Site > Liderança** e clique em **Novo líder**.
2. Preencha nome e cargo. Foto, descrição e Instagram são opcionais.
3. Se a pessoa for membro, escolha a ficha em **Membro da igreja**. Isso só liga as duas coisas aqui dentro. O site não recebe nenhum dado da ficha.
4. Ajuste a **Ordem** e salve.

Quem sai da liderança pode ser escondido com **No ar** desmarcado, e o cadastro fica guardado.

### Pôr um ministério no site

1. Abra **Departamentos** e entre no departamento.
2. No card **Vitrine no site**, marque **Mostrar no site**. O departamento precisa estar ativo.
3. Preencha o rótulo (a palavra curta acima do nome), o público, o horário, o lema e a descrição para o site. A descrição interna do departamento nunca vai para o site. Só vale o que você escrever aqui.
4. Envie a imagem do ministério, se houver.
5. Em **Cargo de cada líder no site**, escreva como cada líder aparece: Líder, Diretor, Ministro. Membro que saiu da igreja deixa de aparecer sozinho.
6. Clique em **Salvar vitrine**.

Quem só lidera o departamento e não tem acesso ao menu Site vê o card, mas não consegue editá-lo. Peça à secretaria.

### Agenda e programação: o que vai para o site

Na programação do calendário e nas séries (cultos que se repetem toda semana), o campo **Quem vê** decide o que o site mostra.

- **Pública (igreja e site):** aparece na agenda e na programação semanal do site.
- **Só a liderança:** fica dentro do sistema.
- **Interna (aparece como Reservado):** fica dentro do sistema, e o site nem sabe que existe.

Ao criar uma programação nova, confira o campo antes de salvar. Numa série, a escolha vale para as próximas datas dela. Se for mudar uma data só, edite apenas aquela.

### Gerar e revogar o token do site

O token é a senha que o site usa para ler o sistema. Só administrador e pastor gerenciam isso. Quem cuida de uma filial não vê esse card.

1. Abra **Site > Configuração** e role até **Acesso da API**.
2. Clique em **Gerar token**, dê um nome que lembre qual site o usa e confirme.
3. Copie o token na janela que abre, com o botão de copiar. **Ele aparece uma única vez.** Se fechar sem copiar, gere outro.
4. Entregue o token a quem cuida da hospedagem do site. Ele não deve ser colado em página nem em arquivo que o público consiga abrir.

Para trocar o token, gere o novo, coloque-o no site e só então clique em **Revogar** no antigo. O site perde o acesso assim que o token é revogado. A tabela mostra a data do último uso de cada um, o que ajuda a saber se algum token ainda está em uso.

## Perguntas frequentes

**Apaguei alguém sem querer. E agora?**
Praticamente nada é apagado de verdade no sistema — membros, eventos e chamados ficam
arquivados. Fale com o administrador: dá para recuperar.

**Cadastrei o mesmo membro duas vezes.**
Abra o cadastro errado e mude o status para **desligado**, explicando no motivo. Se preferir
apagar, o administrador consegue.

**A pessoa foi batizada, mas continua como candidata.**
O batismo precisa ser registrado: abra o candidato e clique em **Registrar batismo**, ou use
"Batizar em lote" na tela da turma.

**O valor da inscrição não apareceu no caixa do evento.**
Ele aparece quando a inscrição está **confirmada**. Inscrição pendente ou cancelada não entra.

**Não consigo abrir um módulo — aparece "acesso negado".**
Seu perfil não tem permissão para ele. Fale com o administrador ou com o pastor.

**Cadastrei um membro na congregação errada.**
Se você tem acesso a mais de uma congregação, edite o membro e troque o campo. Se não tem, peça
a quem tem — o sistema impede, de propósito, cadastrar fora da sua congregação.

**O sistema saiu sozinho.**
Ou a sessão expirou por inatividade, ou o acesso foi desativado. Entre de novo; se não conseguir,
fale com o administrador.

**Alguém pediu para apagar os dados dele (LGPD).**
É um direito previsto em lei. Encaminhe ao administrador: existe um procedimento que apaga tudo
que identifica a pessoa e mantém só os números que a igreja precisa para estatística.

## Visitantes e congregados

Em **Secretaria > Visitantes** ficam as pessoas que chegaram à igreja.

**No domingo.** Clique em **Novo visitante**, escreva o nome e o celular e salve. Na ficha, **Registrar
visita** marca cada volta da pessoa, e **Registrar contato** guarda como foi a conversa e quando falar
de novo.

**Link e QR Code.** Na mesma tela, **Link e QR Code** mostra o código para o telão e gera um cartaz em
PDF. A pessoa preenche pelo celular, e o cadastro aparece aqui.

**Quem falar primeiro.** A aba **Precisa de contato** lista quem aceitou contato e está há mais de uma
semana sem receber nenhum.

**Congregado e membro.** O sistema avisa depois de quatro visitas, mas quem decide é você, em **Tornar
congregado**. **Tornar membro** abre a ficha de membro já preenchida, e **Inscrever no batismo** leva os
dados para a ficha de batismo.

## Comunicação

**Campanhas.** Em **Comunicação > Campanhas**, clique em **Nova campanha**, escreva a mensagem e escolha
quem recebe. A contagem ao lado mostra quantas pessoas recebem e quantas ficaram de fora. Use `{nome}`,
`{primeiro_nome}` e `{congregacao}` para personalizar. Salve o rascunho, use **Enviar para mim** para ver
como ficou e depois **Enviar agora**, ou escolha uma data.

**Recados.** Em **Comunicação > Recados**, publique avisos com data de início e de fim. Eles aparecem no
painel e no portal do membro.

**Sino.** O número no alto da tela conta recados e lembretes que você ainda não abriu.

**Parabéns e lembretes.** Em **Comunicação > Configurações**, ligue o parabéns por e-mail, edite o texto e
escolha quais lembretes saem, com quantos dias de antecedência e por onde.

**No portal.** O membro escolhe em **Comunicações** se quer receber e-mails e WhatsApp da igreja.

## Agenda e tarefas

Para cadastrar o culto de todo domingo, abra **Agenda > Calendário anual** e clique em **Cultos
recorrentes**. Informe dia, horário e frequência: o sistema preenche os próximos 12 meses.

Para escalar pregador, louvor ou recepção, abra o menu da data e escolha **Responsáveis**. Quem tem
acesso ao portal recebe um aviso três dias antes.

Mudou o horário? Edite a data e escolha **Esta e as próximas**. Datas passadas não mudam.

As tarefas ficam em **Agenda > Tarefas**, em lista ou em quadro. No quadro, use **Mover para** para trocar
a coluna. A ficha de um visitante e a de um chamado têm o botão **Criar tarefa**. Tarefa com repetição
cria a próxima sozinha quando você conclui a atual.

## Tesouraria

Antes de começar, abra **Financeiro > Contas**, cadastre o caixa e os bancos com o saldo de hoje e defina a **data de início**. O que aconteceu antes dessa data já está no saldo inicial.

**Depois do culto.** Em **Contagem do culto**, clique em **Nova contagem**, preencha a grade de tipo por forma e registre os envelopes com nome. Salve. Outra pessoa entra com o próprio login e clica em **Conferir**. Por último, **Lançar no financeiro**.

**Contribuição fora do culto.** Em **Contribuições**, use **Nova contribuição**. Sem pessoa, ela fica anônima. Pelo menu da linha saem o recibo e o informe do ano passado.

**Lançamento errado não se apaga.** Use **Estornar**: o sistema cria o lançamento contrário. Só previsto pode ser removido.

**Fim do mês.** Em **Fechamento**, feche os meses em ordem. Precisa corrigir algo? Reabra o último, informando o motivo. O balancete em PDF fica no painel do financeiro.

Quem contribuiu com quanto é sigiloso. Pastor e conselho fiscal veem totais por tipo, e cada consulta por pessoa fica registrada.

### Contas, orçamento e banco

**Conta a pagar.** Em **Contas a pagar**, clique em **Nova conta**. Informe o total e o número de parcelas, ou marque **Repete todo mês** para luz, água e internet. Acima da alçada, outra pessoa precisa aprovar. Depois de aprovada, use **Dar baixa** para registrar o pagamento. Pagou errado? Estorne o lançamento: a conta volta a esperar pagamento.

**Extrato do banco.** Em **Conciliação**, escolha a conta e importe o OFX ou o CSV. Pode importar o mesmo período de novo, sem medo de duplicar. Para cada linha, clique na sugestão, crie um lançamento (tarifa, por exemplo) ou ignore com motivo.

**Orçamento.** Preencha a grade, salve e peça a aprovação. Na virada do ano, **Copiar do ano anterior** aceita um percentual de reajuste. Abaixo da grade fica o previsto contra o realizado.

**Contador.** Em **Exportação contábil**, escolha o período. Se faltar código, a tela mostra quais. Preencha em **Contas** e em **Plano de contas**.

**Assembleia.** Em **Relatórios**, a prestação de contas sai em linguagem simples e sem nomes.

### Contribuição online

Em **Contribuição online** ficam o link, o QR em PNG e o cartaz em PDF para o telão. A pessoa escolhe tipo, valor e forma. Sem pedir recibo, a contribuição é anônima.

Tudo o que for aprovado entra sozinho em Lançamentos e em Contribuições. Antes de usar, confira em **Contas** se existe a conta do Mercado Pago.

Um pagamento com a marca **Conferir** precisa da sua decisão: **Lançar** registra a contribuição, **Dispensar** tira da fila. Se notar muitas recusas de cartão, desligue **Cartão no link público**. O Pix continua funcionando.

Reembolso se faz no painel do Mercado Pago. O sistema percebe e estorna o lançamento.

## Voluntários do Kid's

**Abrir o domingo.** Em **Infantil > Sessão do dia**, clique em **Abrir sessão** e depois em **Entrada e saída**.

**Entrada.** Busque pelo nome ou leia o QR do responsável. Confira a sala sugerida. Se aparecer um aviso vermelho de alergia, leia com atenção e avise quem está na sala. Clique em **Fazer check-in**, anote o código e imprima a etiqueta: uma via fica na criança, a outra com o responsável. O código não aparece de novo.

Criança nova? Use o cadastro mínimo, com nome, nascimento, responsável e telefone. Ela entra como atendimento do dia, e a secretaria pede a autorização depois.

**Saída.** Na aba **Saída**, toque na criança. Leia o QR do responsável, ou escolha quem está retirando e digite o código da etiqueta. Se a tela ficar vermelha, não entregue a criança. Chame o líder.

**Perdeu a etiqueta?** Use a retirada excepcional. Escreva o motivo e peça a um líder com permissão para confirmar com o login dele.

**Criança chorando.** Na sessão do dia, **Chamar responsável** mostra o telefone e avisa pelo WhatsApp, se estiver ligado.

**Fim do culto.** A sessão só encerra quando todas as crianças tiverem saído.

## Professores da EBD

Abra o portal. Em **Minhas classes**, toque na sua classe.

**Chamada.** Toque no aluno para trocar entre Presente, Justificada e Falta. O que você marca fica salvo no celular, mesmo sem sinal, até clicar em **Enviar chamada**. Preencha também tema, lição, números da aula e oferta.

**Aluno novo.** Digite o nome completo, igual ao cadastro. Se não encontrar, peça à secretaria.

**Precisa de contato.** Quem faltou às três últimas aulas aparece no topo. O aviso vai só para você.

Se aparecer "ver orientação com o departamento infantil", fale com o Kid's antes da aula.

Para a secretaria: ao abrir um período novo, use **Promoção** em Períodos. Confira a lista e grave.

## Líderes de PG

Abra o portal. Em **Liderança de PG**, toque no seu PG.

**Relatório.** Confira a data, escolha o tema e marque quem veio. Os números se preenchem sozinhos, e você soma quem veio sem cadastro. Se a reunião não aconteceu, desmarque **A reunião aconteceu** e diga o motivo. Isso também é relatório. Você tem até 15 dias para lançar. Depois, peça à coordenação.

**Gente nova.** Use **Cadastrar visitante**. Quem deixou de vir, marque **Saiu**.

**Material.** Ao escolher o tema, aparece o botão para baixar.

**Pedidos de oração** são vistos só por você, pelo supervisor e pela coordenação dos PGs.

Supervisor: em **Liderança de PG**, abra a região para ver os PGs, os relatórios pendentes e o consolidado.

Coordenação: em **PGs**, abra o PG e use **Multiplicar** para escolher o novo líder e quem vai. O PG de origem continua. **Declarados sem vínculo** mostra quem disse que está em PG e ainda não foi incluído.

## Gabinete pastoral

Em Gabinete, Meus horários, o pastor cadastra os dias e horários de atendimento e os bloqueios. A partir daí o membro pede um horário no portal, em Falar com o pastor, escolhendo pastor, assunto e dia. O pedido aparece em Minha agenda, onde o pastor confirma, marca como realizado ou cancela.

Em Atendimentos o pastor registra a conversa. Outro pastor só lê se o autor marcar "Compartilhar com a equipe pastoral" e confirmar. A secretaria usa a Agenda do gabinete e vê dia, hora e nome, nunca o assunto.

A tarefa criada a partir de um atendimento não leva nada do texto, e todo pastor a enxerga. Escreva um título que não identifique a conversa.

## Patrimônio

Em Manutenção, Patrimônio ficam os bens da igreja. Compra paga pela tesouraria em conta de imobilizado aparece em Tombamento: confira a nota, escolha categoria, setor e quantas unidades, e confirme. Doação entra por Novo bem, com o nome do doador.

Para etiquetar, filtre por setor e clique em Etiquetas do setor, ou abra a ficha do bem. Imprima em folha A4 e recorte na linha tracejada.

Para fazer inventário, abra um em Inventários e clique em Conferir por QR no celular. Escolha o setor onde você está e aponte para as etiquetas. Bem de outro setor é só anotado. Ao concluir, o que não foi lido fica como não encontrado, sem baixa automática, e você escolhe quais setores atualizar.

Baixa pede motivo. Acima do valor configurado, outra pessoa precisa aprovar. Baixa por venda deixa um botão para lançar a entrada na tesouraria.

## WhatsApp

Em **Comunicação > WhatsApp**, o administrador cadastra a conexão com a URL, a chave e o nome da instância
da Evolution. Depois clique em **Configurar webhook** e em **Conectar**, e leia o QR Code em **WhatsApp >
Aparelhos conectados**. O cartão mostra o estado do número, e **Verificar agora** atualiza na hora.

Para enviar, escolha **WhatsApp** ao criar a campanha. As mensagens saem aos poucos, das 8h às 20h, para
proteger o número, e a tela mostra a previsão. Quem responder PARAR não recebe mais.

## Por onde começar, por função

**Secretaria:** Membros, Pré-cadastros, Visitantes, Agenda, Comunicação e Agenda do gabinete, onde você marca horários sem ver o assunto.

**Tesouraria:** Financeiro, com lançamentos, contas a pagar, contagem do culto, conciliação e fechamento do mês. Compra em conta de imobilizado segue para o Tombamento.

**Recepção:** Visitantes, com o cadastro rápido e o cartaz com QR.

**Voluntário do infantil:** Check-in da sessão, entrega da etiqueta e retirada com o código. Retirada fora do combinado pede a permissão excepcional.

**Professor:** no Meu portal, aba Início, Minhas classes: chamada, oferta e lição.

**Líder de PG:** no Meu portal, aba Início, Liderança de PG: relatório da semana. Supervisor vê a região.

**Pastor:** Gabinete, com a agenda, os atendimentos e os acompanhamentos. Só você lê o que escreveu, a menos que compartilhe.

**Membro:** Meu portal, com as abas Início, Igreja, Família, Pastor e oferta, Fotos e Conta.
