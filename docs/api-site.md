# API do site

O site institucional da igreja lê o conteúdo daqui. A API é só de leitura, devolve JSON em português e
fica em `/api/site/v1`. Tudo o que ela entrega já é público no site: textos, banners, liderança,
ministérios, pequenos grupos, programação semanal e agenda. Telefone de líder, endereço de PG e
programação interna nunca saem.

Os exemplos abaixo foram gerados pelo próprio sistema, com dados fictícios, e os domínios foram
trocados por `https://sistema.exemplo.org`.

## Acesso

### Token

Toda rota, menos `/imagens/{uuid}`, exige o header:

```
Authorization: Bearer {token}
```

Sem token, com token errado ou revogado, a resposta é 401. Token na query string (`?token=`) é
ignorado de propósito: iria parar em log de acesso e no histórico do navegador.

O token é gerado em **Site > Configuração**, no card **Acesso da API**. Ele aparece uma única vez, na
janela que abre depois de **Gerar token**, e o sistema guarda só o hash SHA-256. Se alguém perder o
texto, o caminho é gerar outro e revogar o antigo. Pode haver vários tokens ao mesmo tempo, o que
permite trocar o do site sem derrubá-lo. Em **Revogar**, o acesso cai na hora.

Só gera e revoga token quem vê todas as congregações: administrador, pastor e usuário sem congregação
fixa. A secretaria de uma filial edita o conteúdo do site, mas não enxerga o card de tokens, porque o
token vale para a igreja inteira. A tela mostra o nome, a data de criação e o último uso de cada token.

### Proxy no PHP da hospedagem

O site é estático e chama a API pelo navegador. Se o token fosse para o JavaScript, qualquer visitante
o leria. A recomendação é que a hospedagem do site (KingHost, PHP) tenha um arquivo pequeno que guarda
o token e repassa as chamadas. O JavaScript do site passa a chamar esse arquivo, sem token nenhum.

O exemplo abaixo aceita só as rotas da lista, repassa apenas os parâmetros conhecidos, espera no
máximo 5 segundos e guarda a resposta por 5 minutos em arquivo. Salve como `api-site.php` e coloque o
token num arquivo de configuração fora da pasta pública.

```php
<?php
// api-site.php: repassa para a API do sistema sem expor o token ao navegador.

$config = require __DIR__ . '/../config-api-site.php'; // ['base' => '...', 'token' => '...']

const ROTAS = [
    'congregacoes', 'institucional', 'banners', 'lideranca', 'ministerios',
    'pequenos-grupos', 'programacao-semanal', 'agenda',
];
const PARAMETROS = ['congregacao', 'inicio', 'fim', 'tipo', 'ministerio'];
const CACHE_SEGUNDOS = 300;

header('Content-Type: application/json; charset=utf-8');

$rota = $_GET['rota'] ?? '';
$permitida = in_array($rota, ROTAS, true) || preg_match('#^agenda/[0-9]{1,18}$#', $rota) === 1;

if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !$permitida) {
    http_response_code(404);
    echo json_encode(['message' => 'Registro não encontrado.']);
    exit;
}

$query = array_intersect_key($_GET, array_flip(PARAMETROS));
$url = rtrim($config['base'], '/') . '/api/site/v1/' . $rota
     . ($query ? '?' . http_build_query($query) : '');

$arquivo = sys_get_temp_dir() . '/api-site-' . md5($url) . '.json';
if (is_file($arquivo) && time() - filemtime($arquivo) < CACHE_SEGUNDOS) {
    readfile($arquivo);
    exit;
}

$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 5,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Authorization: Bearer ' . $config['token'],
    ],
]);
$corpo = curl_exec($curl);
$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

if ($corpo === false || $status === 0) {
    http_response_code(502);
    echo json_encode(['message' => 'O sistema não respondeu.']);
    exit;
}

if ($status === 200) {
    file_put_contents($arquivo, $corpo, LOCK_EX); // só guarda resposta boa
}

http_response_code($status);
echo $corpo;
```

Com isso, `GET /api-site.php?rota=agenda&inicio=2026-11-27` devolve o mesmo JSON da API. As imagens
não passam pelo proxy: o campo `imagem_url` já é um endereço completo e público, e o navegador o carrega
direto do sistema.

### CORS

Só o domínio do site pode ler a API pelo navegador. Os domínios ficam na variável de ambiente
`SITE_ORIGENS`, separados por vírgula, por exemplo:

```
SITE_ORIGENS=https://ibpaz.kinghost.net
```

Vazia, nenhum navegador de outro domínio consegue ler. A configuração está em `config/cors.php` e vale
só para `api/*`: métodos `GET` e `OPTIONS`, headers `Authorization`, `Accept` e `Content-Type`, sem
cookies, com o preflight guardado por 10 minutos. Quem usa o proxy PHP não depende de CORS, porque a
chamada sai do servidor da hospedagem. CORS também não protege a API em si: quem tem o token consegue
chamar de qualquer lugar. Quem protege é o token.

Para conferir depois de configurar:

```
curl -sI -H "Origin: https://ibpaz.kinghost.net" -H "Authorization: Bearer {token}" \
  https://sistema.exemplo.org/api/site/v1/congregacoes
```

A resposta precisa ter `Access-Control-Allow-Origin: https://ibpaz.kinghost.net`.

### Cache

Respostas 200 saem com `Cache-Control: max-age=300, private`. O navegador reaproveita por 5 minutos e
proxy ou CDN compartilhado não guarda, porque a resposta só existe para quem tem o token. Alterou algo
no sistema, o site vê em até 5 minutos (mais 5 se o proxy PHP também guardar). O servidor não faz cache
próprio. Toda resposta leva `X-Robots-Tag: noindex, nofollow`.

As imagens são a exceção: `public, max-age=31536000, immutable`. O nome é um UUID novo a cada troca,
então o endereço de uma imagem nunca passa a mostrar outra.

### Limites

| Quem | Limite |
|---|---|
| Token ativo | 600 requisições por minuto, contadas por token |
| Sem token, ou com token inválido ou revogado | 60 por minuto, contadas por IP |
| Imagens (`/imagens/{uuid}`) | 1200 por minuto, contadas por IP |

Token inventado cai no limite de 60 por IP, então trocar de token a cada tentativa não ajuda. Como a
contagem é por IP, o proxy PHP concentra todos os visitantes do site no IP da hospedagem. O cache de 5
minutos no proxy existe, entre outros motivos, para ficar longe desse teto. Estourou, a resposta é 429
e o header `Retry-After` diz quantos segundos esperar.

### Parâmetro `congregacao`

As rotas de conteúdo (`institucional`, `banners`, `lideranca`, `ministerios`, `pequenos-grupos`,
`programacao-semanal` e `agenda`) aceitam `?congregacao={id}`. Sem ele, vale a sede. O id vem de
`/congregacoes`. Id que não existe, de congregação inativa ou que não seja um número inteiro dá 404 com
"Congregação não encontrada." O sistema nunca cai na sede por engano, porque o site mostraria os
horários da sede como se fossem da filial. `/congregacoes` e `/imagens/{uuid}` não usam o parâmetro.

## Erros

Todo erro de `api/*` vem em JSON, sem detalhe interno.

| Status | Quando | Corpo |
|---|---|---|
| 401 | token ausente, inválido ou revogado | `{"message": "Token de acesso ausente ou inválido."}` |
| 404 | congregação inexistente ou inativa | `{"message": "Congregação não encontrada."}` |
| 404 | registro, rota ou imagem que não existe, e programação interna ou de outra congregação | `{"message": "Registro não encontrado."}` |
| 405 | método diferente de GET | `{"message": "Método não permitido."}` |
| 422 | parâmetro inválido na agenda | `message` e `errors`, como abaixo |
| 429 | limite estourado | `{"message": "Muitas requisições. Tente de novo em instantes."}` |

Exemplo de 401:

```json
{
    "message": "Token de acesso ausente ou inválido."
}
```

Exemplo de 422 (intervalo maior que 120 dias):

```json
{
    "message": "O intervalo da agenda pode ter no máximo 120 dias.",
    "errors": {
        "fim": [
            "O intervalo da agenda pode ter no máximo 120 dias."
        ]
    }
}
```

Exemplo de 422 (data fora do formato):

```json
{
    "message": "Informe a data de início no formato AAAA-MM-DD.",
    "errors": {
        "inicio": [
            "Informe a data de início no formato AAAA-MM-DD."
        ]
    }
}
```

## Endpoints

Todos são `GET`, com o prefixo `/api/site/v1`, e as respostas vêm dentro de `data`.

### `/congregacoes`

Congregações ativas, a sede primeiro e as demais por nome. Serve para montar o seletor do site. Não leva
telefone, e-mail nem pastor.

```json
{
    "data": [
        {
            "id": 1,
            "nome": "Igreja Exemplo da Paz",
            "tipo": "sede",
            "cidade": "Cuiabá",
            "estado": "MT"
        },
        {
            "id": 2,
            "nome": "Congregação Vila Nova",
            "tipo": "filial",
            "cidade": "Várzea Grande",
            "estado": "MT"
        }
    ]
}
```

### `/institucional`

Contato, redes, Quem Somos, notas, dados de doação e a coordenação dos PGs de uma congregação.
Endereço, telefone e e-mail vêm do cadastro da congregação; o resto vem de **Site > Configuração**.
Congregação sem configuração salva devolve esses campos como `null` ou lista vazia.

Detalhes que valem anotar: `latitude` e `longitude` são números; `apresentacao` é HTML já limpo;
`pix_tipo` é `email`, `cnpj`, `telefone` ou `aleatoria`; `contribuicao_online_url` só vem preenchida
para a sede, porque o formulário público de contribuição pertence à igreja como um todo.

```json
{
    "data": {
        "congregacao": {
            "id": 1,
            "nome": "Igreja Exemplo da Paz",
            "tipo": "sede"
        },
        "contato": {
            "endereco": "Rua das Palmeiras, 120",
            "bairro": "Centro",
            "cidade": "Cuiabá",
            "estado": "MT",
            "cep": "78000000",
            "endereco_completo": "Rua das Palmeiras, 120, Centro, Cuiabá - MT, CEP 78000-000",
            "telefone": "6532221111",
            "whatsapp": "65999990000",
            "email": "contato@igrejaexemplo.org",
            "mapa_url": "https://maps.example.org/igreja",
            "latitude": -15.6014,
            "longitude": -56.0979
        },
        "redes": {
            "instagram": "https://instagram.com/igrejaexemplo",
            "facebook": "https://facebook.com/igrejaexemplo",
            "youtube": "https://youtube.com/@igrejaexemplo",
            "grupo_whatsapp": "https://chat.whatsapp.com/exemplo"
        },
        "quem_somos": {
            "apresentacao": "<p>Somos uma igreja de bairro que se reúne desde 1998.</p>",
            "missao": "Anunciar o evangelho e cuidar de gente.",
            "visao": "Uma igreja presente na cidade.",
            "valores": [
                {
                    "titulo": "Palavra",
                    "texto": "A Bíblia guia o que fazemos."
                },
                {
                    "titulo": "Comunhão",
                    "texto": "Ninguém caminha sozinho."
                }
            ]
        },
        "notas": [
            {
                "titulo": "Aviso",
                "texto": "Cultos no horário normal."
            }
        ],
        "doacao": {
            "pix_tipo": "cnpj",
            "pix_chave": "12345678000199",
            "recebedor": "Igreja Exemplo da Paz",
            "cnpj": "12345678000199",
            "qr_code_url": "https://sistema.exemplo.org/api/site/v1/imagens/3a409f94-4ee7-46b0-b426-107e4af7425e",
            "contribuicao_online_url": "https://sistema.exemplo.org/contribuir"
        },
        "pequenos_grupos": {
            "coordenacao_nome": "Equipe de PGs",
            "coordenacao_whatsapp": "65988880000",
            "texto": "Fale com a coordenação para achar um grupo perto de você."
        }
    }
}
```

### `/banners`

Os slides que estão no ar hoje: ativos e dentro da janela de datas, em ordem crescente de `ordem`.

```json
{
    "data": [
        {
            "id": 1,
            "rotulo": "Novidade",
            "titulo": "Culto de domingo",
            "texto": "Domingo às 19h, venha com a família.",
            "botao_texto": "Ver programação",
            "botao_url": "https://igrejaexemplo.org/programacao",
            "imagem_url": "https://sistema.exemplo.org/api/site/v1/imagens/2516435e-e6b7-4794-823e-682b7ac853cc",
            "ordem": 1
        }
    ]
}
```

### `/lideranca`

Líderes ativos da congregação, por `ordem`. A foto é opcional (`foto_url` pode ser `null`) e o vínculo
com a ficha do membro nunca aparece.

```json
{
    "data": [
        {
            "id": 1,
            "nome": "Pr. João Exemplo",
            "cargo": "Pastor presidente",
            "descricao": "Pastor da igreja desde 2005.",
            "foto_url": "https://sistema.exemplo.org/api/site/v1/imagens/1253f157-b87a-41ac-9b89-5ac7e5337d21",
            "instagram": "joaoexemplo",
            "ordem": 1
        }
    ]
}
```

### `/ministerios`

Departamentos ativos marcados com **Mostrar no site**, por `ordem` e depois por nome. A `descricao`
é a escrita para o site (campo "Descrição no site"), nunca a descrição interna do departamento. Cada líder
sai com cargo e nome: membro cadastrado vem com primeiro e último nome, e só enquanto a ficha estiver
em status de membro atual; nome livre sai como foi digitado.

```json
{
    "data": [
        {
            "id": 1,
            "nome": "Jovens",
            "rotulo": "Juventude",
            "publico": "15 a 29 anos",
            "lema": "Fé na prática",
            "descricao": "Encontros semanais, ensaios e projetos de serviço.",
            "horario": "Sábado, 19h30",
            "imagem_url": "https://sistema.exemplo.org/api/site/v1/imagens/951eaad0-6800-42d2-9977-40dd640c718e",
            "ordem": 1,
            "lideres": [
                {
                    "nome": "Pastor Paulo e Ana Teste",
                    "cargo": "Pastores responsáveis"
                },
                {
                    "nome": "Carlos Souza",
                    "cargo": "Líder"
                }
            ]
        }
    ]
}
```

### `/pequenos-grupos`

PGs ativos e não encerrados, por dia da semana, horário e nome. `dia_semana` vai de 0 (domingo) a 6
(sábado). `publico` é `geral`, `jovens`, `casais`, `mulheres` ou `homens`. Por causa da LGPD, o endereço
do PG é a casa do anfitrião e por isso saem só `bairro` e `cidade`. Também não saem coordenadas, anfitrião
nem telefone de líder: quem quer participar fala com a coordenação, cujo nome e WhatsApp vêm em
`coordenacao`. Os líderes vêm com primeiro e último nome, titulares antes dos demais.

```json
{
    "data": {
        "coordenacao": {
            "nome": "Equipe de PGs",
            "whatsapp": "65988880000",
            "texto": "Fale com a coordenação para achar um grupo perto de você."
        },
        "grupos": [
            {
                "id": 1,
                "nome": "PG Esperança",
                "publico": "casais",
                "publico_rotulo": "Casais",
                "dia_semana": 3,
                "dia_semana_rotulo": "Quarta-feira",
                "horario": "19:30",
                "bairro": "Jardim das Flores",
                "cidade": "Cuiabá",
                "lideres": [
                    "Marina Exemplo",
                    "Pedro Lima"
                ]
            }
        ]
    }
}
```

### `/programacao-semanal`

A grade fixa da igreja, montada a partir das séries recorrentes do calendário. Entra a série ativa,
com **Quem vê** em "Pública (igreja e site)" e com pelo menos uma data pública nos próximos 60 dias.

- `semanal` agrupa por dia da semana (0 é domingo), com `itens` por horário.
- `quinzenal` é uma lista simples, com o dia em cada item.
- `mensal` junta séries com o mesmo título, dia e hora de início num item só, com `semanas_do_mes`
  ordenado e o rótulo pronto, como "1º e 3º domingo". Séries com horas diferentes não se juntam.
- `ministerio` é `{id, nome}` ou `null`, no mesmo formato da agenda.
- `atualizado_em` é a última alteração entre as séries da resposta, em ISO 8601 no horário de Cuiabá.

```json
{
    "data": {
        "semanal": [
            {
                "dia_semana": 0,
                "dia_semana_rotulo": "Domingo",
                "itens": [
                    {
                        "titulo": "Culto de celebração",
                        "tipo": "culto",
                        "hora_inicio": "19:00",
                        "hora_fim": "21:00",
                        "ministerio": null
                    }
                ]
            },
            {
                "dia_semana": 2,
                "dia_semana_rotulo": "Terça-feira",
                "itens": [
                    {
                        "titulo": "Oração",
                        "tipo": "culto",
                        "hora_inicio": "19:30",
                        "hora_fim": "20:30",
                        "ministerio": null
                    }
                ]
            }
        ],
        "quinzenal": [
            {
                "dia_semana": 5,
                "dia_semana_rotulo": "Sexta-feira",
                "titulo": "Ensaio dos jovens",
                "tipo": "ensaio",
                "hora_inicio": "16:00",
                "hora_fim": "18:00",
                "ministerio": {
                    "id": 1,
                    "nome": "Jovens"
                }
            }
        ],
        "mensal": [
            {
                "titulo": "Santa ceia",
                "tipo": "culto",
                "dia_semana": 0,
                "semanas_do_mes": [
                    1,
                    3
                ],
                "rotulo": "1º e 3º domingo",
                "hora_inicio": "19:00",
                "hora_fim": "21:00",
                "ministerio": null
            }
        ],
        "atualizado_em": "2026-11-14T08:00:00-04:00"
    }
}
```

### `/agenda`

Ocorrências públicas do calendário. Programação interna ou só da liderança nunca aparece.

| Parâmetro | Obrigatório | Descrição |
|---|---|---|
| `inicio` | não | Data `AAAA-MM-DD`. Padrão: hoje, no horário de Cuiabá |
| `fim` | não | Data `AAAA-MM-DD`, igual ou depois de `inicio`. Padrão: `inicio` mais 60 dias |
| `tipo` | não | `culto`, `evento`, `reuniao`, `ensaio` ou `outro` |
| `ministerio` | não | Id do departamento, como vem em `ministerio.id` |

O intervalo pode ter no máximo 120 dias. Programação de vários dias entra se cruza o intervalo pedido.
A lista vem por data e hora.

`inicio` e `fim` (os campos da resposta) saem em ISO 8601 com `-04:00`. `fim` é `null` quando não há hora
final; se a hora final for menor que a inicial (vigília das 22h às 2h), termina no dia seguinte.
`local` usa o texto do local e, na falta dele, o nome do setor. `endereco` é o da congregação.
`inscricao_url` só vem preenchida quando a programação está ligada a um evento com inscrição pública e
as inscrições estão abertas ou o evento está em andamento; evento em planejamento fica `null`.

O exemplo usa `?inicio=2026-11-27&fim=2026-12-05`:

```json
{
    "data": [
        {
            "id": 6,
            "titulo": "Retiro de casais",
            "tipo": "evento",
            "tipo_rotulo": "Evento",
            "data": "2026-11-27",
            "inicio": "2026-11-27T18:00:00-04:00",
            "fim": "2026-11-29T12:00:00-04:00",
            "hora_inicio": "18:00",
            "hora_fim": "12:00",
            "ministerio": {
                "id": 1,
                "nome": "Jovens"
            },
            "local": "Chácara Recanto",
            "endereco": "Rua das Palmeiras, 120, Centro, Cuiabá - MT, CEP 78000-000",
            "descricao": "Três dias de descanso e conversa para casais.",
            "inscricao_url": "https://sistema.exemplo.org/inscricoes/retiro-de-casais"
        }
    ]
}
```

### `/agenda/{id}`

Uma ocorrência pública, no mesmo formato de cada item da lista. O `id` é o da lista. Interna, de outra
congregação ou inexistente, a resposta é 404.

```json
{
    "data": {
        "id": 6,
        "titulo": "Retiro de casais",
        "tipo": "evento",
        "tipo_rotulo": "Evento",
        "data": "2026-11-27",
        "inicio": "2026-11-27T18:00:00-04:00",
        "fim": "2026-11-29T12:00:00-04:00",
        "hora_inicio": "18:00",
        "hora_fim": "12:00",
        "ministerio": {
            "id": 1,
            "nome": "Jovens"
        },
        "local": "Chácara Recanto",
        "endereco": "Rua das Palmeiras, 120, Centro, Cuiabá - MT, CEP 78000-000",
        "descricao": "Três dias de descanso e conversa para casais.",
        "inscricao_url": "https://sistema.exemplo.org/inscricoes/retiro-de-casais"
    }
}
```

### `/imagens/{uuid}`

Não exige token, porque `<img src>` não manda header. O endereço completo já vem nos campos
`imagem_url`, `foto_url` e `qr_code_url`. O arquivo é sempre JPEG, recodificado ao ser enviado
(lado maior de até 1920 px), e fica em armazenamento privado: o sistema o entrega, nunca o bucket. O UUID
não se adivinha e o limite de 1200 por minuto por IP vale para essa rota. UUID desconhecido dá 404.
