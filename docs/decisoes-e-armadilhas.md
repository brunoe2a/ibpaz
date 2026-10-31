# Decisões e armadilhas

O motivo de escolhas que parecem estranhas e os problemas que já custaram tempo. Antes de "corrigir"
algo daqui, leia o porquê.

## Decisões de produto

**Banco único, sem multi-tenant.** O pastor precisa ver a igreja inteira num relatório, e a sede
cadastra gente de filial. O isolamento é lógico, por `congregacao_id`. Veja a arquitetura em
[README.md](README.md).

**Autocadastro desligado.** Usuário nasce no módulo de Usuários ou pelo botão de portal na ficha.
`Features::registration()` saiu do Fortify. Para religar não bastam as três linhas do config: é
preciso refazer a rota, a tela e o link no login.

**A rota `/` sempre redireciona.** O sistema não tem página pública de entrada.

**Anonimizar em vez de apagar.** A igreja precisa manter a contagem: quantos foram batizados em 2026
não deixa de ser verdade se alguém sair. O comando `ibpaz:anonimizar-membro` apaga o que identifica a
pessoa e guarda os números.

**Sem tabela de credenciais.** O QR do evento é derivado da inscrição e assinado, e o status dela
decide se vale. Perde segunda via individual, mas cancelar a inscrição invalida o QR sem passo extra.

**Mercado Pago por API de Orders, com pagamento na própria tela.** Pix com QR e cartão pelo Brick.
Boleto ficou de fora: pede endereço completo e prazo de 3 dias, e a reserva da vaga é de 2. O webhook
só dispara uma consulta, então um aviso forjado não confirma nada.

**Reconhecimento facial no navegador.** Sem serviço de terceiros e sem GPU no servidor. A máquina
sugere e uma pessoa confirma. Detalhes em [seguranca.md](seguranca.md).

**Comparação só na congregação do álbum.** Membro de filial em evento da sede entra por marcação
manual. A alternativa sugeriria a um operador alguém que ele não pode consultar.

**A fonte oficial da marca não entrou.** A Mundial é comercial e não veio licença. Extrair do PDF do
manual não é uso autorizado. Segue Inter.

**Módulo sensível não vem por herança.** `porPapel()` dá tudo ao administrador e ao pastor, e leitura à
secretaria, em todo módulo novo. Por isso `Permissoes::MODULOS_RESTRITOS` existe antes dos módulos: o
gabinete só para o pastor, contribuições sem o pastor, financeiro sem a secretaria. A linha não concede
nada até o módulo entrar em `MODULOS`. `MatrizDePermissoesTest` escreve o desenho por extenso, e módulo
ou papel sem linha ali derruba o teste.

## Infra e deploy

**PHP 8.4 é obrigatório.** `spatie/laravel-activitylog` 5 e o Symfony 8.1 exigem, e não há caminho de
volta. O `composer.json` fixa `config.platform.php` em `8.4.1`, para o lock não depender da máquina de
quem roda `composer update`. Ao trocar a imagem base, mexa juntos em `composer.json`, nos dois stages
do `Dockerfile` e no CI, e rode `composer update --lock`.

**O lock do npm tem um procedimento.** Versões de npm discordam sobre gravar `@emnapi/*`: o mais novo
aceita o lock do antigo, e o contrário não. Depois de mudar dependência:

```bash
npx npm@11.3.0 install --package-lock-only --ignore-scripts
```

Confira com `npm ci` em 10.9.4, 11.3.0 e 11.6.2. `npm audit fix` quebra no 11.3.0: rode com o 11.6.2 e
depois o comando acima. Lock gerado no Windows é suspeito até rodar em Linux. Foi assim que um binding
`win32` em `dependencies` derrubou o build no Alpine.

**`composer update` com cuidado.** Use `--no-scripts`, porque o `post-update-cmd` roda `vendor:publish
--force`. O `-W` já subiu o Guzzle de 7 para 8 sozinho, e o Mercado Pago passa por ele: use
`--with "guzzlehttp/guzzle:^7"`.

**502 com container saudável.** O `Link` de preload do Vite passa de 7 KB, e o buffer padrão do nginx
é 4 KB. Por isso o `fastcgi_buffer_size 32k`. O `/up` não passa pelo grupo `web` e fica verde com o
site fora do ar: ao investigar 502, teste uma rota real. O log do nginx vai para arquivo, não para o
stdout.

**Proxy reverso.** O Traefik termina o TLS. Sem `trustProxies`, as URLs saem em `http://` e a CSP
bloqueia os próprios assets. Não use `'*'`: aceitar `X-Forwarded-For` de qualquer um falsifica o IP do
log de acesso e do rate limiting.

**A CSP não aceita IPv6 literal.** O Vite escuta em `[::1]` por padrão, e o navegador não casa essa
origem. Por isso `server.host = '127.0.0.1'`. Antivírus como o Kaspersky injeta origens na política:
isso não vem do código.

**`APP_KEY` não muda em produção.** Ela cifra sessão e também os descritores faciais em `membro_rostos`.
Trocar a chave obriga a preparar todos os rostos de novo.

**SSR desligado na prática.** `config/inertia.php` diz `ssr.enabled = true`, mas nenhum processo de SSR
sobe no container.

**O `mysql-client` do Alpine é o cliente do MariaDB.** Duas consequências. Ele não traz o plugin
`caching_sha2_password`, padrão do MySQL 8, e sem o pacote `mariadb-connector-c` o dump morre com erro
1045. E com usuário sem privilégio de root o dump pede `--no-tablespaces`, já em `config/database.php`.

**Backup e o certificado do MySQL.** O cliente do MariaDB 11 confere o certificado do servidor por
padrão e recusa o autoassinado que o MySQL 8 gera. A saída escolhida foi emitir um certificado para o
nome do host e informar a CA em `BACKUP_MYSQL_SSL_CA`, sem dispensar a conferência, que foi barrada na
revisão de segurança. O passo a passo está em [deploy.md](deploy.md).

**S3 sem o pacote do driver.** Até a 1.5.0 o `league/flysystem-aws-s3-v3` não estava instalado, e
`FILESYSTEM_DISK=s3` quebraria todo upload. A VPS de testes usa `local`, por isso nada apareceu.

## Testes

**SQLite é proposital.** Já pegou função exclusiva do MySQL (`FIELD()`, `DAY()`) e outros bugs que só
apareceriam em produção. Escreva consulta que funcione nos dois.

**`User::factory()` e `ativo`.** A coluna tem default no banco, e a factory não a define. O objeto novo
tem `ativo = null`, e o middleware derruba a sessão. Use `->fresh()`, como faz o helper
`usuarioComPapel()`.

**`public/hot` esquecido** faz o Inertia procurar SSR em `127.0.0.1:5173` e derruba testes com
`Attempted request without a matching fake`. Apague o arquivo.

**Variável de ambiente em teste.** O `Env` lê `$_SERVER`, depois `$_ENV` e depois `getenv()`. Gravar só
em `$_ENV` perde para o `.env`. Veja o helper `configComAmbiente()` em `InscricaoPublicaTest`.

**Rode a suíte inteira em todo passo de um plano longo.** Rodar só a pasta da tarefa escondeu uma
regressão por oito tasks na mudança da tela de login.

## Ambiente de desenvolvimento

**macOS com disco exFAT.** O sistema cria um `._arquivo` a cada gravação. O Git já ignora o padrão, mas
um `._*.php` em `database/migrations` seria lido como migration. O `tempnam()` também falha em bind
mount do Docker nesse disco: copie o projeto para dentro do container em vez de montar.

**Container de teste.** Use `memory_limit=256M`, o mesmo de `docker/php.ini`: com 128 MB, `FotoTest`
estoura. Rode `composer install` antes de confiar em volume antigo de `vendor`. `php artisan serve` não
repassa variáveis do container: ajuste o `.env`.

**Cartão no Mercado Pago.** O Card Payment Brick foi testado só com chave fictícia: o SDK e o
componente carregam, mas o campo não abriu, porque o SDK injeta um script inline que a CSP bloqueia e
o hash muda a cada carregamento. Teste com credencial real antes de contar com o cartão. No teste, a
API de Orders recusa credencial `TEST-`: use um usuário de teste com credenciais `APP_USR-`.
