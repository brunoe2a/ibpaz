# Sistema IBPaz — documentação técnica

Sistema de gestão da **Igreja Batista da Paz**: membros, batismo, transferências,
departamentos, manutenção do patrimônio, cozinha, calendário anual, eventos, galeria de fotos,
portal do membro, relatórios e dashboard.

Para instalar e colaborar, comece pelo [README](../README.md) e pelo
[guia de colaboração](../CONTRIBUTING.md).

Tudo em **português (pt-BR)** — código, telas, mensagens e esta documentação.

## Índice

| Documento | O que tem |
|---|---|
| [Arquitetura](#arquitetura) | stack, camadas e as decisões que valem para o sistema inteiro |
| [Módulos](modulos.md) | o que cada módulo faz e as regras de negócio de cada um |
| [Banco de dados](banco-de-dados.md) | tabelas, relacionamentos e enums |
| [Rotas e permissões](rotas-e-permissoes.md) | as rotas, os 6 papéis e o catálogo de permissões |
| [API do site](api-site.md) | contrato da API de leitura que alimenta o site institucional |
| [Frontend](frontend.md) | design system, componentes obrigatórios e padrões de página |
| [Decisões e armadilhas](decisoes-e-armadilhas.md) | o porquê das escolhas e o que já deu problema |
| [Deploy](deploy.md) | Docker, EasyPanel, variáveis de ambiente e checklist de produção |
| [Marca](marca.md) | Logo, cores e regras do manual de marca |
| [Segurança e LGPD](seguranca.md) | relatório de auditoria, achados e correções |
| [Manual do usuário](manual-usuario.md) | passo a passo por perfil, em linguagem de secretaria |

---

## Arquitetura

### Stack

| Camada | Tecnologia |
|---|---|
| Backend | Laravel 13 (PHP 8.4+) |
| Frontend | Vue 3 — Composition API com `<script setup>` e TypeScript |
| Ponte SPA | Inertia.js 3 |
| Banco | MySQL 8 |
| Estilo | Tailwind CSS 4 (design system "Adminator 2026") |
| Autenticação | Laravel Fortify |
| Permissões | Spatie Laravel Permission |
| Log de acesso | Spatie Laravel Activity Log |
| PDF | barryvdh/laravel-dompdf |
| Excel | maatwebsite/excel |
| Gráficos | Chart.js via vue-chartjs |
| Alertas | SweetAlert2 |
| Rotas tipadas | Laravel Wayfinder |

### Uma igreja, várias congregações — em um banco só

O IBPaz **não** é multi-tenant por banco. Existe uma instalação, um banco, e as congregações
(sede e filiais) convivem nele separadas por `congregacao_id`.

A razão é o uso real: o pastor precisa ver a igreja inteira num relatório só, e a secretaria da
sede cadastra gente de filial. Bancos separados transformariam isso em consolidação manual.

O isolamento é lógico e mora em **um escopo por model**:

```php
Membro::query()->visiveisPara($usuario, $congregacaoId)
```

A regra é sempre a mesma: quem tem `congregacao_id` no cadastro só enxerga a própria; quem não
tem (administrador, pastor) enxerga tudo e **pode** filtrar. O filtro da querystring é ignorado
para quem tem vínculo — trocar o parâmetro na URL não abre nada.

> Toda listagem, todo relatório e todo bloco do dashboard passam por esse escopo. É o ponto
> único onde "quem vê o quê" é decidido.

### Autorização em duas camadas

1. **Rota** — `permission:{modulo}.{acao}` no grupo de rotas. É o que protege de verdade.
2. **Tela** — `usePermissoes()` esconde botão e item de menu.

A segunda existe só para não mostrar caminho que dá 403. Nenhuma decisão de segurança depende
dela.

Além disso, dois `Rule` cuidam do que o `exists:` não cobre:

- `CongregacaoPermitida` — `exists:congregacoes,id` prova que a congregação existe, não que o
  usuário pode escrever nela.
- `PertenceAMesmaCongregacao` — `exists:membros,id` prova que o membro existe, não que ele é da
  mesma congregação do registro que está sendo criado.

### Camadas do backend

```
Controller  →  Form Request  →  Service  →  Model
   |               |              |           |
 monta a       valida e        regra de    escopo,
  tela         autoriza        negócio     relação
```

Os **Services** existem onde uma operação envolve mais de uma tabela e não pode ficar pela
metade:

| Service | Cuida de |
|---|---|
| `ArquivoDoSistema` | upload com nome aleatório sob o prefixo `ibpaz/` |
| `GerenciarStatusDoMembro` | troca de status + linha no histórico, na mesma transação |
| `RegistrarBatismo` | candidato batizado vira membro sem redigitação (ou atualiza o membro já vinculado) |
| `VinculoDeConjuge` | cônjuge coerente nos dois lados: casamento é simétrico |
| `RegistrarTransferenciaDeSaida` | saída do membro + carta de transferência |
| `MoverChamadoDeManutencao` | fluxo do chamado, com o passo registrado |
| `FinanceiroDoEvento` | um lançamento vivo por origem, estorno que preserva histórico |
| `PainelDaIgreja` | os blocos do dashboard, com cache curto |
| `FotosDoAlbum`, `RecodificadorDeImagem` | gravar, recodificar e entregar fotos |
| `ReconhecimentoFacial` | consentimento, descritor e sugestões por foto |
| `VidaDoMembro`, `AcessoAoPortal` | o que o portal mostra e a liberação do acesso |

### Frontend

- Uma página Inertia por tela, em `resources/js/pages/{Modulo}/`.
- Componentes compartilhados em `resources/js/components/` — inclusive os blocos da ficha
  (`FichaDadosPessoais`, `FichaDadosProfissionais`, `FichaFamilia`), que **membro e candidato a
  batismo usam os mesmos**.
- Composables em `resources/js/composables/`: `usePermissoes`, `useFiltrosListagem`, `useSwal`,
  `useFichaCompartilhada`.
- As rotas do backend chegam tipadas pelo **Wayfinder** (`@/routes/...`) — não existe URL
  escrita à mão no frontend.

> [!important] Feedback do servidor é `Inertia::flash()`, nunca `->with()`
> No Inertia 3, só o que passa por `Inertia::flash('toast', [...])` vira `page.flash` — que é o
> que `lib/flashToast.ts` escuta para mostrar o toast. O `->with()` do Laravel grava numa chave
> da sessão que o Inertia nunca lê de volta: a mensagem some sem erro nenhum. O controller
> flasha **antes** do `return`:
>
> ```php
> Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha atualizada.']);
>
> return back();
> ```
>
> `tests/Feature/Ui/FlashDoInertiaTest.php` varre os controllers e reprova o padrão antigo.

> [!important] `data` é nome reservado no `useForm` do Inertia 3
> Campo de formulário chamado `data` quebra silenciosamente. No IBPaz eles se chamam
> `data_escala`, `data_programacao`, `data_movimento` etc., e o Form Request traduz de volta
> para a coluna `data` do banco.

### Qualidade

Todo commit passa por:

```bash
composer lint:check      # Pint
composer types:check     # PHPStan nível 7 (larastan)
npm run lint:check       # ESLint
npm run format:check     # Prettier
npm run types:check      # vue-tsc
php artisan test         # suíte de PHP
npm run test             # testes de frontend (vitest)
```

A suíte roda em **SQLite na memória**. Isso não é detalhe de conveniência: já pegou quatro bugs
reais que só apareceriam em produção — função exclusiva do MySQL (`FIELD()`, `DAY()`),
mutabilidade do Carbon num laço de datas, estorno que apagava o lançamento original e lista de
presença duplicada por comparação de data.

## Começando

O passo a passo está no [README](../README.md#como-rodar). `CONTEXT.md`, na raiz, é o briefing original
do projeto e fica como registro histórico: quando divergir destes documentos, vale o que está aqui.
