# Guia de colaboração

Este sistema guarda dados de pessoas de uma igreja, inclusive crianças, e recebe pagamento. Por
isso as regras de segurança deste guia valem mais do que a velocidade da entrega.

Para instalar, veja o [README](README.md). Antes de mexer em um módulo, leia a parte dele em
[docs/modulos.md](docs/modulos.md) e passe por
[docs/decisoes-e-armadilhas.md](docs/decisoes-e-armadilhas.md).

## Branches

| Branch | Destino |
|---|---|
| `main` | Produção. Só recebe merge do `dev`, nunca commit direto |
| `dev` | VPS de testes. Todo push dispara um build |
| `feature/...`, `fix/...` | Trabalho do dia a dia, sempre a partir do `dev` |

1. Crie o branch a partir do `dev` atualizado.
2. Abra o pull request para o `dev`. O CI precisa passar.
3. Depois de mergeado, valide na VPS de testes.
4. A subida para produção é um merge do `dev` no `main`, seguindo o checklist de
   [docs/deploy.md](docs/deploy.md).

Não use `git push --force`, `git reset --hard` nem `migrate:fresh` em banco com dado real.

## Commits

Mensagem em português, no formato de Conventional Commits, explicando o motivo quando ele não for
óbvio:

```text
feat(eventos): detalhes do inscrito e reenvio da credencial
fix(portaria): recusa QR de inscricao cancelada
```

Nunca commite `.env`, credenciais nem dump de banco.

## Versão

A versão mora em `config/app.php`, na chave `versao`, e aparece no rodapé de toda tela. Ela sobe no
**mesmo commit** da mudança, pelo que muda para quem usa o sistema:

| Nível | Quando |
|---|---|
| MAJOR | Quebra o que existia ou obriga a pessoa a reaprender a tela |
| MINOR | Funcionalidade ou tela nova |
| PATCH | Correção, ajuste de texto ou de layout |

Refatoração, teste, documentação e CI não sobem versão. Commit com várias mudanças sobe pelo maior
nível.

## Antes de abrir o pull request

São os mesmos passos do CI:

```bash
npm run build
composer lint:check
composer types:check
npm run lint:check
npm run format:check
npm run types:check
npm test
php artisan test
```

O `build` vem primeiro porque ele gera as rotas que o `vue-tsc` precisa. Para formatar, use
`vendor/bin/pint --dirty` e `npm run format`.

Toda feature nova leva teste, inclusive um que prove o isolamento entre congregações quando ela
consultar dados. Mudança de comportamento atualiza no mesmo pull request a parte correspondente de
`docs/`.

## Regras de segurança

**Isolamento entre congregações.** O banco é único. Toda consulta passa pelo escopo
`visiveisPara()` e todo id recebido é conferido contra a congregação do usuário. `exists:` no Form
Request não basta: use `CongregacaoPermitida` e `PertenceAMesmaCongregacao`.

**A tela nunca é a autorização.** `usePermissoes()` só esconde botão. Quem protege é o middleware
`permission:{modulo}.{acao}` na rota. Módulo novo entra em `app/Support/Permissoes.php`.

**Rota pública é exceção.** `routes/publico.php` é o único arquivo sem login. Classifique toda rota
nova: na dúvida, é privada. Rota por link leva `noindex`, e rota aberta leva limitador.

**Arquivo nunca tem URL direta.** Use `ArquivoDoSistema::url()`, que assina, ou uma rota que confira
quem pode ver. Upload passa por `RecodificadorDeImagem`, e o nome enviado não chega ao disco.

**Dado pessoal.** Nada de CPF, senha ou token em log. Dado novo de membro entra no fluxo de
`ibpaz:anonimizar-membro`, que é o direito de exclusão da LGPD. Biometria segue as regras de
[docs/seguranca.md](docs/seguranca.md): só com consentimento, e a máquina nunca decide sozinha.

**Dinheiro.** O webhook do Mercado Pago só dispara uma consulta à API e nunca confirma nada por
conta própria. Toda chamada que mexe em dinheiro leva chave de idempotência.

**Segredos** ficam no `.env` local e nas variáveis do EasyPanel, com valores diferentes por ambiente.

Mudou algo em autenticação, pagamento, rota pública ou dado pessoal? Diga isso na descrição do pull
request.

## Código

**Backend.** O controller monta a tela, o Form Request valida e autoriza, e o Service guarda a regra
que envolve mais de uma tabela. `env()` só dentro de `config/`.

**Retorno para a tela.** Use `Inertia::flash('toast', [...])`, nunca `->with()`: o Inertia 3 não lê
o flash do Laravel, e a mensagem some sem erro nenhum. Um teste barra esse padrão.

**Frontend.** Copie o que já existe antes de criar. Regras e componentes em
[docs/frontend.md](docs/frontend.md).

**Limpeza.** Ao editar um arquivo, remova dele o que ficou sem uso. Lógica repetida vai para
componente, composable ou Service.

**Dependência nova.** Confira a licença antes. Copyleft de rede, como a AGPL, é vedado num sistema
oferecido pela web.

**Banco.** Não edite migration que já foi para o `dev`: crie outra, com `down()` funcional.

**Textos.** Tudo que a pessoa lê é em pt-BR, com frase direta e sem jargão: a usuária é a secretária
da igreja. Evite texto genérico e diga o que aconteceu e o que fazer.
