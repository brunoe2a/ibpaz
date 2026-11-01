# Frontend

Vue 3 com `<script setup>` e TypeScript, Inertia 3 e Tailwind 4. Os componentes de base vêm do
shadcn-vue e do reka-ui.

O visual segue o design system **Adminator 2026**, com as cores da marca da IBPaz. A regra é copiar
o que já existe: um botão ou card parecido, mas recriado, é retrabalho na próxima revisão.

## Tokens e classes

Os tokens de claro e escuro estão em `resources/css/app.css`, e o escuro funciona pela classe
`.dark`. Use sempre o token (`bg-card`, `text-muted-foreground`, `text-primary`) e nunca um hexadecimal
na tela. Exceção: e-mail, que não aceita variável CSS. Cores da marca em [marca.md](marca.md).

Tipografia: Inter (texto), Inter Tight (títulos) e JetBrains Mono (rótulos em caixa-alta). Ícones de
`lucide-vue-next`.

| Classe | Uso |
|---|---|
| `.adm-card` | Cartão padrão |
| `.adm-eyebrow`, `.adm-title` | Rótulo mono e título |
| `.field-label`, `.field-input`, `.field-error` | Campos de formulário |
| `.adm-table` | Tabela |

## Componentes obrigatórios

| Em vez de | Use |
|---|---|
| `<select>` | `SimpleSelect` (lista fixa) ou `SearchableSelect` (dado do banco), de `ui/searchable-select` |
| `<input type="checkbox">` | `CheckboxField` |
| `<input type="radio">` | `RadioField`, que recebe o grupo inteiro em `options` |
| `<textarea>` com formatação | `RichTextField`, nunca o `QuillEditor` direto |
| `<input type="date">` | `DatePicker`, ou `CampoData` em formulário |
| Botões soltos na linha | `MenuDeAcoes` com `ItemDeAcao` |
| Confirmação e aviso do navegador | `useSwal` (`confirmDelete`, `confirmAction`, `toastSuccess`...) |
| URL escrita à mão | Rotas do Wayfinder, em `@/routes/...` |

Controle nativo renderiza com a cara do sistema operacional e ignora o tema escuro. O checkbox nativo
que sobrou na aba Equipes de `Eventos/Show.vue` é dívida, não modelo.

A busca do select aparece sozinha acima de 6 opções (`LIMITE_BUSCA`). Não decida isso em cada tela.

### Menu de ações

Toda ação de linha de listagem vai no menu de 3 pontos, com ícone e nome:

```vue
<MenuDeAcoes v-if="pode('membros.editar')">
    <ItemDeAcao :icone="Pencil" rotulo="Editar" @selecionar="editar(item)" />
    <ItemDeAcao :icone="FileText" rotulo="Baixar PDF" :href="url" externo />
    <ItemDeAcao :icone="Trash2" rotulo="Remover" destrutivo @selecionar="remover(item)" />
</MenuDeAcoes>
```

`href` usa o link do Inertia. `externo` serve para PDF e Excel. O `:modal="false"` do componente é
obrigatório: o modo modal do reka-ui trava o clique no `body`, e um `Modal` aberto pelo item nasceria
morto. Fica de fora a ação única e rápida, como "Registrar entrada" na portaria, e os alternadores
de estado.

### Painéis e modais

`Modal.vue` corta o que transborda e rola por dentro. Por isso, painel que abre sobre o conteúdo vai
para o `body` com `Teleport` e usa `usePainelFlutuante`, que posiciona sobre o gatilho e abre para
cima quando falta espaço. É o que `SearchableSelect` e `DatePicker` fazem. O `z-index` desses
painéis é maior que o do modal.

## Padrões de página

**Listagem:** `PageHero` com a ação principal, `StatCard` quando fizer sentido, `.adm-card` com
`.adm-table`, busca e `Paginacao`. Filtros por `useFiltrosListagem`. Lista vazia tem mensagem.

**Formulário:** `Modal.vue` para cadastro rápido e página própria para ficha longa. Os campos prontos
estão em `components/ficha/` (`CampoTexto`, `CampoArea`, `CampoData`, `CampoSelect`). Ficha de membro,
de batismo e pré-cadastro compartilham os mesmos blocos.

**Exclusão:** `confirmDelete` e toast de sucesso.

**Página pública:** `PublicoLayout`, com `<meta name="robots" content="noindex, nofollow">`. Link que
será compartilhado leva metatags pelo servidor (`withViewData(['seo' => ...])`), porque o WhatsApp não
executa JavaScript.

## Armadilhas do Inertia e do Vue

- `data` é reservado no `useForm`. Campo se chama `data_album`, `data_escala` etc., e o Form Request
  traduz para a coluna.
- Prop booleana omitida vira `false` no Vue, não `undefined`. Se o `undefined` tiver sentido, declare
  o default explicitamente, como o `searchable` do select.
- O `<Head>` do Inertia só roda no cliente: metatag para rede social precisa vir do Blade.
- Todo `<script>` inline no Blade precisa de `nonce="{{ Vite::cspNonce() }}"`, senão a CSP bloqueia.
- O Inertia troca de página sem recarregar o documento, então vale a CSP da primeira tela. A câmera da
  portaria abre com `<a>` comum por isso.

## Testes de frontend

Vitest com `jsdom`, em arquivos `*.test.ts` ao lado do código. O `vitest.config.ts` é separado do
`vite.config.ts` de propósito: o plugin do Wayfinder executa PHP, e teste de frontend não depende
disso. Lógica difícil fica fora do componente para ser testada sozinha, como a fila em
`lib/galeria/fila-de-fotos.ts`. Painel teleportado se procura no `document`, não no wrapper.
