# Pré-cadastro de Membros — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Importar as 740 fichas do sistema antigo como pré-cadastro pendente e abrir um link público onde a pessoa se cadastra ou atualiza os próprios dados, tudo caindo na mesma fila de aprovação do Administrador e da Secretaria.

**Architecture:** Uma tabela de staging `pre_cadastros` guarda *propostas de ficha* — nova (`membro_id` nulo) ou atualização de ficha existente (`membro_id` preenchido). Duas origens alimentam a mesma tabela: um comando artisan que lê os `.xls` e um formulário público identificado por CPF + data de nascimento. Um serviço `AprovarPreCadastro` promove a proposta a `Membro` dentro de transação. A tabela espelha as colunas da ficha e usa o trait `CamposDaFicha`, exatamente como `candidatos_batismo` já faz.

**Tech Stack:** Laravel 13 · PHP 8.4 · Vue 3 `<script setup>` + TypeScript · Inertia v3 · Tailwind v4 · MySQL 8 (produção) / SQLite in-memory (testes) · PhpSpreadsheet (via maatwebsite/excel) · Spatie Permission · Spatie Activitylog · GD

**Spec:** `docs/superpowers/specs/2026-08-20-pre-cadastro-de-membros-design.md`

## Global Constraints

- **Idioma:** todo código, comentário, mensagem de validação e texto de tela em **pt-BR**. Comentários explicam *por quê*, não *o quê*.
- **PHP no bash:** `PHP="/c/Users/creci.com/.config/herd/bin/php84/php.exe"` — PHP não está no PATH. No PowerShell, `php` do Herd resolve normalmente.
- **Testes são classes PHPUnit, não funções Pest.** Padrão obrigatório: `namespace Tests\Feature\X;`, `class XTest extends TestCase`, `use CriaUsuariosComPapel, RefreshDatabase;`, métodos `public function test_nome_em_snake_case(): void`.
- **Banco de teste é SQLite in-memory** (`phpunit.xml`). Migration que altera coluna precisa funcionar em SQLite **e** MySQL.
- **Suíte completa a cada task:** `composer test` (roda `config:clear` + Pint `--test` + PHPStan + `artisan test`). Não deixar a varredura para o fim — lição registrada em `Obsidian/Desenvolvimento/ibpaz/visao-geral.md`.
- **PHPStan nível 7, zero erros.** Todo array tem `@param`/`@return` com shape.
- **Nunca `<select>` nativo** — `SimpleSelect` / `SearchableSelect` de `@/components/ui/searchable-select`.
- **Nunca `<input type="checkbox">` nativo** nas telas novas — `CheckboxField` (copiado do alugia na Task 10).
- **Ícones de `lucide-vue-next`** — é o que o ibpaz usa em 57 arquivos. Não instalar `@lucide/vue`.
- **Permissão sempre na rota** (`permission:{modulo}.{acao}`), nunca só na tela.
- **`git push` exige confirmação.** Commits ficam locais no branch `dev`.
- **Nada de segredo em nota ou log.** As planilhas reais são dado pessoal de 740 pessoas e não entram no git.

---

## File Structure

**Enums** (`app/Enums/`) — `CargoEclesiastico`, `StatusPreCadastro`, `OrigemPreCadastro`.

**Regras** (`app/Rules/`) — `CpfValido` (dígito verificador).

**Migrations** (`database/migrations/`) — três: colunas novas na ficha, `sexo` nullable, tabelas de pré-cadastro.

**Models** (`app/Models/`) — `PreCadastro`, `PreCadastroFilho`.

**Importação** (`app/Services/`) — `NormalizadorDeFicha` (funções puras), `LeitorDeFichaAntiga` (planilha → linhas). **Comando** (`app/Console/Commands/`) — `ImportarFichas`.

**Aprovação** — `app/Services/AprovarPreCadastro`, `app/Http/Controllers/PreCadastroController`, `app/Http/Requests/{RecusarPreCadastroRequest,AprovarEmLoteRequest}`.

**Link público** — `app/Http/Controllers/PreCadastroPublicoController`, `app/Http/Requests/{IdentificacaoPublicaRequest,PreCadastroPublicoRequest}`, `app/Services/FotoDePreCadastro`, `routes/publico.php`.

**Frontend** — `resources/js/pages/PreCadastros/{Index,Show}.vue`, `resources/js/pages/Publico/PreCadastro/{Identificacao,Ficha,Recibo}.vue`, `resources/js/layouts/PublicoLayout.vue`, `resources/js/components/CheckboxField.vue`.

**Testes** — `tests/Unit/{NormalizadorDeFichaTest,LeitorDeFichaAntigaTest}.php`, `tests/Feature/PreCadastros/{ImportacaoTest,AprovacaoTest,LinkPublicoTest,FotoTest}.php`, `tests/Feature/Seguranca/PreCadastroPublicoTest.php`.

---

## Task 1: Enums e regra de CPF

**Files:**
- Create: `app/Enums/CargoEclesiastico.php`, `app/Enums/StatusPreCadastro.php`, `app/Enums/OrigemPreCadastro.php`, `app/Rules/CpfValido.php`
- Test: `tests/Unit/CpfValidoTest.php`

**Interfaces:**
- Consumes: nada.
- Produces: `CargoEclesiastico::tryFrom(string): ?self`, `CargoEclesiastico::deTextoLivre(string): ?self`, `::paraSelect(): list<array{value:string,label:string}>`; `StatusPreCadastro::{Pendente,Aprovado,Recusado}`; `OrigemPreCadastro::{Importacao,LinkPublico}`; `App\Rules\CpfValido` implementa `ValidationRule`; `CpfValido::passa(string $digitos): bool` (estático, reusado pelo normalizador da Task 5).

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Unit/CpfValidoTest.php`:

```php
<?php

namespace Tests\Unit;

use App\Rules\CpfValido;
use PHPUnit\Framework\TestCase;

class CpfValidoTest extends TestCase
{
    public function test_aceita_cpfs_reais_das_planilhas(): void
    {
        // Extraidos das fichas do sistema antigo — sao os que a importacao
        // precisa engolir sem reclamar.
        foreach (['00474330192', '06361063909', '41572548134', '00413032108'] as $cpf) {
            $this->assertTrue(CpfValido::passa($cpf), "CPF {$cpf} deveria ser valido");
        }
    }

    public function test_recusa_digito_verificador_errado(): void
    {
        $this->assertFalse(CpfValido::passa('00474330193'));
    }

    public function test_recusa_tamanho_diferente_de_onze(): void
    {
        $this->assertFalse(CpfValido::passa('0047433019'));
        $this->assertFalse(CpfValido::passa('004743301921'));
    }

    public function test_recusa_sequencia_repetida(): void
    {
        // 111.111.111-11 passa na conta do digito verificador, mas nao existe.
        $this->assertFalse(CpfValido::passa('11111111111'));
    }

    public function test_recusa_texto_com_mascara(): void
    {
        // A regra recebe digitos; mascara e responsabilidade de quem chama.
        $this->assertFalse(CpfValido::passa('004.743.301-92'));
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
PHP="/c/Users/creci.com/.config/herd/bin/php84/php.exe"
"$PHP" artisan test --filter=CpfValidoTest
```

Esperado: FAIL com `Class "App\Rules\CpfValido" not found`.

- [ ] **Step 3: Criar `app/Rules/CpfValido.php`**

```php
<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida CPF pelo digito verificador.
 *
 * Existe como regra **e** como metodo estatico: a validacao de formulario usa
 * a regra, e a importacao das fichas antigas usa o `passa()` direto, sem
 * montar um validator inteiro para cada uma das 740 linhas.
 *
 * Recebe **somente digitos**. Tirar mascara e trabalho de quem chama —
 * no formulario e o `prepareForValidation`, na importacao e o normalizador.
 */
class CpfValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::passa($value)) {
            $fail('O CPF informado não é válido.');
        }
    }

    public static function passa(string $digitos): bool
    {
        if (strlen($digitos) !== 11 || preg_match('/\D/', $digitos) === 1) {
            return false;
        }

        // 000.000.000-00, 111.111.111-11 e companhia passam na conta mas nao
        // sao CPF de ninguem — sao o que se digita para "preencher o campo".
        if (preg_match('/^(\d)\1{10}$/', $digitos) === 1) {
            return false;
        }

        foreach ([9, 10] as $posicao) {
            $soma = 0;

            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int) $digitos[$i] * (($posicao + 1) - $i);
            }

            $esperado = ((10 * $soma) % 11) % 10;

            if ((int) $digitos[$posicao] !== $esperado) {
                return false;
            }
        }

        return true;
    }
}
```

- [ ] **Step 4: Rodar e confirmar que passa**

```bash
"$PHP" artisan test --filter=CpfValidoTest
```

Esperado: PASS, 5 testes.

- [ ] **Step 5: Criar `app/Enums/CargoEclesiastico.php`**

```php
<?php

namespace App\Enums;

/**
 * Cargo eclesiastico do membro.
 *
 * Os seis valores sao exatamente os que aparecem nas fichas do sistema antigo
 * (740 registros, 631 com cargo preenchido). Nao inventar cargo que a igreja
 * nao usa — se surgir um novo, entra aqui e no `deTextoLivre`.
 */
enum CargoEclesiastico: string
{
    case Membro = 'membro';
    case Cooperador = 'cooperador';
    case Diacono = 'diacono';
    case Presbitero = 'presbitero';
    case Missionario = 'missionario';
    case Pastor = 'pastor';

    public function rotulo(): string
    {
        return match ($this) {
            self::Membro => 'Membro',
            self::Cooperador => 'Cooperador',
            self::Diacono => 'Diácono',
            self::Presbitero => 'Presbítero',
            self::Missionario => 'Missionário',
            self::Pastor => 'Pastor',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Membro => 'neutral',
            self::Cooperador => 'info',
            self::Diacono => 'success',
            self::Presbitero => 'purple',
            self::Missionario => 'warning',
            self::Pastor => 'danger',
        };
    }

    /**
     * Converte o texto da planilha antiga no enum.
     *
     * Compara sem acento e sem caixa porque a mesma igreja escreveu
     * "Diácono", "DIACONO" e "diacono" em anos diferentes.
     */
    public static function deTextoLivre(?string $texto): ?self
    {
        if ($texto === null || trim($texto) === '') {
            return null;
        }

        $chave = self::semAcento(trim($texto));

        foreach (self::cases() as $caso) {
            if (self::semAcento($caso->rotulo()) === $chave) {
                return $caso;
            }
        }

        return null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }

    private static function semAcento(string $texto): string
    {
        $convertido = iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return mb_strtolower($convertido === false ? $texto : $convertido);
    }
}
```

- [ ] **Step 6: Criar `app/Enums/StatusPreCadastro.php`**

```php
<?php

namespace App\Enums;

/**
 * Situacao de uma proposta de ficha na fila de aprovacao.
 *
 * `Pendente` e o unico estado que ocupa o `cpf_pendente` — ver o hook `saving`
 * do model `PreCadastro`, que e o que impede duas propostas abertas para a
 * mesma pessoa.
 */
enum StatusPreCadastro: string
{
    case Pendente = 'pendente';
    case Aprovado = 'aprovado';
    case Recusado = 'recusado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Aprovado => 'Aprovado',
            self::Recusado => 'Recusado',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Aprovado => 'success',
            self::Recusado => 'danger',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }
}
```

- [ ] **Step 7: Criar `app/Enums/OrigemPreCadastro.php`**

```php
<?php

namespace App\Enums;

/**
 * De onde veio a proposta de ficha.
 *
 * Serve para a secretaria filtrar a fila: aprovar em lote a migracao do
 * sistema antigo e um trabalho; conferir uma por uma quem se cadastrou pelo
 * site e outro.
 */
enum OrigemPreCadastro: string
{
    case Importacao = 'importacao';
    case LinkPublico = 'link_publico';

    public function rotulo(): string
    {
        return match ($this) {
            self::Importacao => 'Importação',
            self::LinkPublico => 'Link público',
        };
    }

    public function tom(): string
    {
        return match ($this) {
            self::Importacao => 'info',
            self::LinkPublico => 'purple',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function paraSelect(): array
    {
        return array_map(
            fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()],
            self::cases(),
        );
    }
}
```

- [ ] **Step 8: Rodar a suíte completa**

```bash
composer test
```

Esperado: Pint limpo, PHPStan 0 erros, todos os testes passando (225+ existentes + 5 novos).

- [ ] **Step 9: Commit**

```bash
git add app/Enums/CargoEclesiastico.php app/Enums/StatusPreCadastro.php app/Enums/OrigemPreCadastro.php app/Rules/CpfValido.php tests/Unit/CpfValidoTest.php
git commit -m "feat(pre-cadastro): enums de cargo, status e origem, e regra de CPF"
```

---

## Task 2: Colunas `cpf`, `cargo`, `cidade` e `estado` na ficha

**Files:**
- Create: `database/migrations/2026_08_20_100000_add_cpf_cargo_cidade_e_estado.php`
- Modify: `app/Models/Concerns/CamposDaFicha.php`, `app/Models/Membro.php`, `app/Models/CandidatoBatismo.php`, `app/Http/Requests/MembroRequest.php`, `app/Http/Requests/CandidatoBatismoRequest.php`, `app/Http/Controllers/MembroController.php`, `resources/js/components/ficha/FichaDadosPessoais.vue`
- Test: `tests/Feature/Membros/MembroCrudTest.php`

**Interfaces:**
- Consumes: `CargoEclesiastico` e `CpfValido` da Task 1.
- Produces: `membros.cpf` (char 11, unique, nullable), `membros.cargo`, `membros.cidade`, `membros.estado`; as mesmas colunas menos `cargo` em `candidatos_batismo`; `CamposDaFicha::CAMPOS_PESSOAIS` passa a incluir `cpf`, `cidade`, `estado`.

- [ ] **Step 1: Escrever o teste que falha**

Acrescentar em `tests/Feature/Membros/MembroCrudTest.php`:

```php
    public function test_cadastra_com_cpf_cargo_e_cidade(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cpf' => '004.743.301-92',
            'cargo' => CargoEclesiastico::Diacono->value,
            'cidade' => 'Cuiabá',
            'estado' => 'mt',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $membro = Membro::firstWhere('nome', 'Ana Ferreira');

        $this->assertNotNull($membro);
        // A mascara sai no `prepareForValidation`: o banco guarda so digitos.
        $this->assertSame('00474330192', $membro->cpf);
        $this->assertSame(CargoEclesiastico::Diacono, $membro->cargo);
        $this->assertSame('MT', $membro->estado);
    }

    public function test_cpf_invalido_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cpf' => '004.743.301-93',
        ])->assertSessionHasErrors(['cpf']);
    }

    public function test_cpf_duplicado_e_recusado(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)->post(route('membros.store'), [
            ...$this->fichaMinima($sede),
            'cpf' => '00474330192',
        ])->assertSessionHasErrors(['cpf']);
    }
```

Acrescentar o import `use App\Enums\CargoEclesiastico;` no topo do arquivo.

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=MembroCrudTest
```

Esperado: FAIL — `cpf` não é coluna conhecida.

- [ ] **Step 3: Criar a migration**

`database/migrations/2026_08_20_100000_add_cpf_cargo_cidade_e_estado.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CPF, cargo eclesiastico, cidade e estado na ficha.
 *
 * **CPF** entra por necessidade do pre-cadastro: e a unica chave confiavel
 * para dizer se duas fichas sao da mesma pessoa. Nas planilhas do sistema
 * antigo o `Codigo` se repete entre arquivos (112 colisoes) e o nome nao serve
 * — o CPF, sim: 740 de 740 passam no digito verificador e nenhum se repete.
 *
 * E **nullable com unique**: membro antigo pode nao ter CPF, e o indice unico
 * do MySQL (e do SQLite) aceita NULL repetido. O que ele impede e o que
 * interessa: duas fichas com o mesmo CPF.
 *
 * **Cidade e estado** fecham um buraco que ja existia — a ficha tinha
 * `endereco`, `bairro` e `cep`, mas nao tinha cidade. Sem elas, 409 registros
 * da ficha-2 se perderiam na importacao.
 *
 * `cargo` fica so em `membros`: a ficha de batismo nao pergunta cargo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->char('cpf', 11)->nullable()->unique()->after('nome');
            $tabela->string('cargo', 15)->nullable()->index()->after('forma_entrada');
            $tabela->string('cidade')->nullable()->after('bairro');
            $tabela->string('estado', 2)->nullable()->after('cidade');
        });

        Schema::table('candidatos_batismo', function (Blueprint $tabela): void {
            // Sem unique aqui de proposito: a mesma pessoa pode ter ficha de
            // candidato e ficha de membro com o mesmo CPF, e pode se inscrever
            // em mais de uma turma ao longo dos anos.
            $tabela->char('cpf', 11)->nullable()->index()->after('nome');
            $tabela->string('cidade')->nullable()->after('bairro');
            $tabela->string('estado', 2)->nullable()->after('cidade');
        });
    }

    public function down(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->dropUnique(['cpf']);
            $tabela->dropIndex(['cargo']);
            $tabela->dropColumn(['cpf', 'cargo', 'cidade', 'estado']);
        });

        Schema::table('candidatos_batismo', function (Blueprint $tabela): void {
            $tabela->dropIndex(['cpf']);
            $tabela->dropColumn(['cpf', 'cidade', 'estado']);
        });
    }
};
```

- [ ] **Step 4: Atualizar o trait `CamposDaFicha`**

Em `app/Models/Concerns/CamposDaFicha.php`, trocar a constante `CAMPOS_PESSOAIS` por:

```php
    /** @var list<string> */
    public const CAMPOS_PESSOAIS = [
        'nome', 'cpf', 'sexo', 'estado_civil', 'data_nascimento', 'natural_de',
        'nome_pai', 'nome_mae', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
        'telefone_residencial', 'celular', 'email',
    ];
```

- [ ] **Step 5: Atualizar os models**

Em `app/Models/Membro.php`: acrescentar `'cpf', 'cargo', 'cidade', 'estado'` ao atributo `#[Fillable]`; acrescentar ao bloco de `@property`:

```php
 * @property string|null $cpf
 * @property CargoEclesiastico|null $cargo
 * @property string|null $cidade
 * @property string|null $estado
```

e ao `casts()`: `'cargo' => CargoEclesiastico::class,`. Importar `use App\Enums\CargoEclesiastico;`.

Em `app/Models/CandidatoBatismo.php`: acrescentar `'cpf', 'cidade', 'estado'` ao `#[Fillable]` e as três linhas de `@property` correspondentes (`string|null`).

- [ ] **Step 6: Atualizar os Form Requests**

Em `app/Http/Requests/MembroRequest.php`, dentro de `rules()`, logo abaixo de `'nome'`:

```php
            'cpf' => [
                'nullable', 'string', 'digits:11', new CpfValido,
                Rule::unique('membros', 'cpf')->ignore($this->membroEmEdicao()?->getKey()),
            ],
            'cargo' => ['nullable', Rule::enum(CargoEclesiastico::class)],
```

e junto dos demais campos de endereço:

```php
            'cidade' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'string', 'size:2'],
```

Em `attributes()`: `'cpf' => 'CPF',` e `'cargo' => 'cargo',`.

Em `messages()`:

```php
            'cpf.digits' => 'O CPF deve ter 11 dígitos.',
            'cpf.unique' => 'Já existe uma ficha com este CPF.',
```

Em `prepareForValidation()`, incluir `cpf` nos campos de dígitos e `estado` nos de UF:

```php
        $this->sanitizarFicha(
            camposDigitos: ['cpf', 'cep', 'telefone_residencial', 'celular', 'telefone_empresa'],
            camposUf: ['estado', 'batismo_estado', 'igreja_anterior_estado'],
        );
```

Importar `use App\Enums\CargoEclesiastico;` e `use App\Rules\CpfValido;`.

Em `app/Http/Requests/CandidatoBatismoRequest.php`, o mesmo para `cpf` (com `Rule::unique('candidatos_batismo', ...)` **omitido** — não há unique lá), `cidade` e `estado`, e a mesma mudança em `prepareForValidation()`.

- [ ] **Step 7: Expor o cargo no controller**

Em `app/Http/Controllers/MembroController.php`, no método `opcoesDaFicha()`, acrescentar ao array retornado:

```php
            'cargos' => CargoEclesiastico::paraSelect(),
```

Importar `use App\Enums\CargoEclesiastico;`. Acrescentar `'cpf'`, `'cargo'`, `'cidade'` e `'estado'` aos campos devolvidos por `fichaCompleta()`, no mesmo formato dos vizinhos (`'cargo' => $membro->cargo?->value`).

- [ ] **Step 8: Acrescentar os campos na tela da ficha**

Em `resources/js/components/ficha/FichaDadosPessoais.vue`, acrescentar após o campo de nome:

```vue
<CampoTexto
    v-model="form.cpf"
    label="CPF"
    placeholder="000.000.000-00"
    :error="errors.cpf"
/>
<CampoSelect
    v-model="form.cargo"
    label="Cargo"
    :opcoes="opcoes.cargos"
    permitir-vazio
    :error="errors.cargo"
/>
```

e, junto de bairro:

```vue
<CampoTexto v-model="form.cidade" label="Cidade" :error="errors.cidade" />
<CampoTexto v-model="form.estado" label="UF" maxlength="2" :error="errors.estado" />
```

Em `resources/js/pages/Membros/Form.vue`, acrescentar ao objeto do `useForm`: `cpf: campo('cpf', '') ?? ''`, `cargo: campo('cargo', '') ?? ''`, `cidade: campo('cidade', '') ?? ''`, `estado: campo('estado', '') ?? ''`.

- [ ] **Step 9: Rodar os testes**

```bash
"$PHP" artisan test --filter=MembroCrudTest
```

Esperado: PASS, incluindo os 3 testes novos.

- [ ] **Step 10: Rodar a suíte completa**

```bash
composer test && npm run types:check
```

Esperado: tudo verde. `MembroFactory` não precisa mudar — `cpf` é nullable.

- [ ] **Step 11: Commit**

```bash
git add database/migrations/2026_08_20_100000_add_cpf_cargo_cidade_e_estado.php app/Models app/Http/Requests app/Http/Controllers/MembroController.php resources/js tests/Feature/Membros/MembroCrudTest.php
git commit -m "feat(membros): CPF, cargo eclesiastico, cidade e estado na ficha"
```

---

## Task 3: `sexo` opcional e as regressões que isso destrava

**Files:**
- Create: `database/migrations/2026_08_20_100100_tornar_sexo_opcional_em_membros.php`
- Modify: `app/Http/Requests/MembroRequest.php:51`, `app/Http/Controllers/BatismoController.php:161`, `app/Exports/MembrosExport.php:68`, `app/Services/RegistrarBatismo.php`, `resources/js/pages/Membros/Show.vue:389`, `app/Models/Membro.php`
- Test: `tests/Feature/Membros/MembroCrudTest.php`, `tests/Feature/Batismo/`

**Interfaces:**
- Consumes: colunas da Task 2.
- Produces: `membros.sexo` nullable; `Membro::$sexo` passa a `Sexo|null`; `RegistrarBatismo::criarMembro()` passa a lançar `ConflitoDeCpf` em vez de `QueryException`.

**Por que esta task existe:** nenhuma das duas planilhas traz sexo, e a aprovação em lote não tem como perguntar 740 vezes. A migration de `membros` já declara que "quase tudo é nullable de propósito (minimização LGPD)" — `sexo` obrigatório contraria o princípio que a própria tabela enuncia.

- [ ] **Step 1: Escrever os testes que falham**

Em `tests/Feature/Membros/MembroCrudTest.php`, **substituir** `test_ficha_sem_nome_ou_sexo_e_recusada` por:

```php
    public function test_ficha_sem_nome_e_recusada(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
        ])->assertSessionHasErrors(['nome']);
    }

    public function test_ficha_sem_sexo_e_aceita(): void
    {
        // A importacao das 740 fichas antigas nao tem o campo, e obrigar o
        // revisor a escolher um por um inviabilizaria a aprovacao em lote.
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $this->actingAs($secretaria)->post(route('membros.store'), [
            'congregacao_id' => $sede->id,
            'forma_entrada' => FormaEntrada::CadastroInicial->value,
            'nome' => 'Lauana Wobeto',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull(Membro::firstWhere('nome', 'Lauana Wobeto')?->sexo);
    }

    public function test_ficha_de_batismo_pre_preenchida_com_membro_sem_sexo(): void
    {
        // Regressao: `BatismoController::fichaAPartirDoMembro` fazia
        // `$membro->sexo->value` — chamada de metodo em null.
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create(['sexo' => null]);

        $this->actingAs($secretaria)
            ->get(route('batismo.candidatos.create', ['membro' => $membro->id]))
            ->assertOk();
    }
```

- [ ] **Step 2: Rodar e confirmar que falham**

```bash
"$PHP" artisan test --filter=MembroCrudTest
```

Esperado: FAIL — `sexo` ainda é `required` e a coluna é `NOT NULL`.

- [ ] **Step 3: Criar a migration**

`database/migrations/2026_08_20_100100_tornar_sexo_opcional_em_membros.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sexo` deixa de ser obrigatorio na ficha de membro.
 *
 * As 740 fichas do sistema antigo nao trazem o campo, e a aprovacao em lote
 * nao tem como perguntar 740 vezes. Inferir pelo primeiro nome foi descartado:
 * sao 509 primeiros nomes distintos e 398 aparecem uma unica vez — seria
 * palpite sobre dado pessoal, com a conferencia manual de volta no fim.
 *
 * A mudanca e coerente com o que a migration de `membros` ja declara: "quase
 * tudo e nullable de proposito (minimizacao LGPD)". A partir daqui o link
 * publico, onde a pessoa se declara, vira a fonte natural do dado.
 *
 * `candidatos_batismo.sexo` **continua obrigatorio** — aquela ficha e
 * preenchida com a pessoa presente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->string('sexo', 1)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('membros', function (Blueprint $tabela): void {
            $tabela->string('sexo', 1)->nullable(false)->change();
        });
    }
};
```

- [ ] **Step 4: Corrigir as seis regressões**

`app/Http/Requests/MembroRequest.php:51` — trocar por:

```php
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
```

e no docblock da classe, trocar "so `nome`, `sexo` e `congregacao_id` sao obrigatorios" por "so `nome` e `congregacao_id` sao obrigatorios".

`app/Http/Controllers/BatismoController.php:161` — trocar `'sexo' => $membro->sexo->value,` por:

```php
            'sexo' => $membro->sexo?->value,
```

`app/Exports/MembrosExport.php:68` — trocar `$row->sexo->rotulo(),` por:

```php
            $row->sexo?->rotulo() ?? '',
```

`app/Models/Membro.php` — trocar `@property Sexo $sexo` por `@property Sexo|null $sexo`.

`resources/js/pages/Membros/Show.vue:389` — a comparação `texto('sexo') === 'F'` continua correta com null (dá `false`), mas o rótulo exibido precisa de fallback. Trocar a exibição do campo por:

```vue
{{ membro.sexo_rotulo ?? '—' }}
```

e no `MembroController::fichaCompleta()` devolver `'sexo_rotulo' => $membro->sexo?->rotulo()`.

`resources/js/components/ficha/FichaDadosPessoais.vue:30` — a descrição diz "Só nome e sexo são obrigatórios". Trocar para:

```
descricao="Só o nome é obrigatório — o restante pode ser completado depois."
```

- [ ] **Step 5: Blindar `RegistrarBatismo` contra o CPF duplicado**

Este é o único ponto onde a coluna `cpf` unique cria uma falha nova num fluxo que já existia: `camposComuns()` agora carrega `cpf`, e um candidato cujo CPF já pertence a outro membro faria o `save()` estourar `QueryException`.

Criar `app/Exceptions/ConflitoDeCpf.php`:

```php
<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Duas fichas disputando o mesmo CPF.
 *
 * Acontece em dois lugares: ao transformar candidato ao batismo em membro, e
 * ao aprovar um pre-cadastro. Nos dois casos a saida e a mesma — parar e
 * oferecer o vinculo com a ficha que ja existe, nunca criar a segunda.
 */
class ConflitoDeCpf extends RuntimeException
{
    public function __construct(
        public readonly string $cpf,
        public readonly int $membroExistenteId,
        public readonly string $membroExistenteNome,
    ) {
        parent::__construct(
            "O CPF {$cpf} já pertence à ficha de {$membroExistenteNome} (#{$membroExistenteId})."
        );
    }
}
```

Em `app/Services/RegistrarBatismo.php`, dentro de `criarMembro()`, **antes** do loop de `camposComuns()`:

```php
        if ($candidato->cpf !== null) {
            $existente = Membro::withTrashed()->firstWhere('cpf', $candidato->cpf);

            if ($existente !== null) {
                throw new ConflitoDeCpf($candidato->cpf, $existente->id, $existente->nome);
            }
        }
```

Importar `use App\Exceptions\ConflitoDeCpf;`.

- [ ] **Step 6: Rodar os testes de membros e batismo**

```bash
"$PHP" artisan test --filter="MembroCrudTest|Batismo"
```

Esperado: PASS. Se algum teste existente afirmava que `sexo` é obrigatório, ajustar a asserção — o comportamento mudou de propósito.

- [ ] **Step 7: Rodar a suíte completa**

```bash
composer test && npm run types:check
```

**Atenção ao SQLite:** `->change()` em SQLite recria a tabela. Se a suíte quebrar em `RefreshDatabase`, o problema é a migration, não o teste.

- [ ] **Step 8: Commit**

```bash
git add database/migrations app/Http app/Exports app/Models app/Services app/Exceptions resources/js tests
git commit -m "feat(membros): sexo passa a ser opcional; guarda contra CPF duplicado no batismo"
```

---

## Task 4: Tabela e model `pre_cadastros`

**Files:**
- Create: `database/migrations/2026_08_20_100200_create_pre_cadastros_table.php`, `app/Models/PreCadastro.php`, `app/Models/PreCadastroFilho.php`, `database/factories/PreCadastroFactory.php`
- Test: `tests/Feature/PreCadastros/PreCadastroModelTest.php`

**Interfaces:**
- Consumes: enums da Task 1, trait atualizado da Task 2.
- Produces: `PreCadastro` com `$fillable` da ficha; `PreCadastro::camposDaProposta(): list<string>`; `PreCadastro::$cpf_pendente` mantido automaticamente pelo hook `saving`; relações `membro()`, `congregacao()`, `filhos()`, `revisadoPor()`; scope `pendentes()`.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/PreCadastros/PreCadastroModelTest.php`:

```php
<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\StatusPreCadastro;
use App\Models\PreCadastro;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreCadastroModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposta_pendente_ocupa_o_cpf_pendente(): void
    {
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->assertSame('00474330192', $proposta->cpf_pendente);
    }

    public function test_duas_propostas_pendentes_com_o_mesmo_cpf_sao_impedidas_pelo_banco(): void
    {
        PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->expectException(QueryException::class);

        PreCadastro::factory()->create(['cpf' => '00474330192']);
    }

    public function test_resolver_a_proposta_libera_o_cpf_pendente(): void
    {
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $proposta->status = StatusPreCadastro::Aprovado;
        $proposta->save();

        $this->assertNull($proposta->fresh()?->cpf_pendente);

        // E agora uma proposta nova para a mesma pessoa cabe.
        $nova = PreCadastro::factory()->create(['cpf' => '00474330192']);
        $this->assertSame('00474330192', $nova->cpf_pendente);
    }

    public function test_scope_pendentes_ignora_resolvidas(): void
    {
        PreCadastro::factory()->create(['cpf' => '00474330192']);
        PreCadastro::factory()->create([
            'cpf' => '06361063909',
            'status' => StatusPreCadastro::Recusado,
        ]);

        $this->assertSame(1, PreCadastro::query()->pendentes()->count());
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=PreCadastroModelTest
```

Esperado: FAIL com `Class "App\Models\PreCadastro" not found`.

- [ ] **Step 3: Criar a migration**

`database/migrations/2026_08_20_100200_create_pre_cadastros_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de propostas de ficha, esperando aprovacao.
 *
 * Espelha `candidatos_batismo`, que ja resolve o mesmo problema para o
 * batismo: uma tabela de staging com `membro_id` nullable, `status`, e as
 * colunas da ficha vindas do trait `CamposDaFicha`.
 *
 * Uma linha aqui e uma **proposta**, nao uma ficha:
 * - `membro_id` nulo  -> proposta de ficha nova
 * - `membro_id` cheio -> proposta de atualizacao de ficha existente
 *
 * A ficha viva nunca e tocada antes da aprovacao — e o que permite a tela de
 * revisao mostrar valor atual e valor proposto lado a lado.
 *
 * `sexo` e nullable aqui (e obrigatorio em `candidatos_batismo`) porque e da
 * natureza do staging segurar ficha incompleta: as planilhas do sistema antigo
 * nao trazem o campo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pre_cadastros', function (Blueprint $tabela): void {
            $tabela->id();

            // ------------------------------------------------------ Controle
            $tabela->foreignId('membro_id')->nullable()->constrained('membros')->nullOnDelete();
            $tabela->foreignId('congregacao_id')->constrained('congregacoes')->restrictOnDelete();
            $tabela->string('origem', 20)->index();
            $tabela->string('origem_referencia', 40)->nullable();
            $tabela->string('status', 15)->default('pendente')->index();

            // Vale o CPF enquanto a proposta esta pendente e vira NULL quando
            // ela e aprovada ou recusada. E a garantia **no banco** de que
            // ninguem acumula duas propostas abertas para a mesma pessoa, sem
            // impedir que o historico guarde varias resolvidas — indice unico
            // aceita NULL repetido. Um `updateOrCreate` na aplicacao sozinho
            // perderia a corrida entre dois envios simultaneos.
            $tabela->char('cpf_pendente', 11)->nullable()->unique();

            $tabela->string('foto')->nullable();
            $tabela->timestamp('consentimento_em')->nullable();
            $tabela->string('consentimento_ip', 45)->nullable();
            $tabela->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $tabela->timestamp('revisado_em')->nullable();
            $tabela->text('motivo_recusa')->nullable();

            // ------------------------------------------------ Dados pessoais
            $tabela->string('nome')->index();
            $tabela->char('cpf', 11)->nullable()->index();
            $tabela->string('cargo', 15)->nullable();
            $tabela->string('sexo', 1)->nullable();
            $tabela->string('estado_civil', 15)->nullable();
            $tabela->date('data_nascimento')->nullable();
            $tabela->string('natural_de')->nullable();
            $tabela->string('nome_pai')->nullable();
            $tabela->string('nome_mae')->nullable();
            $tabela->string('endereco')->nullable();
            $tabela->string('bairro')->nullable();
            $tabela->string('cidade')->nullable();
            $tabela->string('estado', 2)->nullable();
            $tabela->string('cep', 8)->nullable();
            $tabela->string('telefone_residencial', 11)->nullable();
            $tabela->string('celular', 11)->nullable();
            $tabela->string('email')->nullable();

            // -------------------------------------------- Dados profissionais
            $tabela->string('ocupacao_principal')->nullable();
            $tabela->string('empresa')->nullable();
            $tabela->string('telefone_empresa', 11)->nullable();
            $tabela->string('endereco_empresa')->nullable();
            $tabela->string('escolaridade', 10)->nullable();
            $tabela->string('curso_formacao')->nullable();

            // ------------------------------------------------------- Batismo
            $tabela->date('batismo_data')->nullable();
            $tabela->string('batismo_igreja')->nullable();
            $tabela->string('batismo_cidade')->nullable();
            $tabela->string('batismo_estado', 2)->nullable();

            // ------------------------------------------------ Igreja anterior
            $tabela->string('igreja_anterior_nome')->nullable();
            $tabela->string('igreja_anterior_cidade')->nullable();
            $tabela->string('igreja_anterior_estado', 2)->nullable();

            // ----------------------------------------- Preferencias e talentos
            $tabela->string('preferencia_esporte')->nullable();
            $tabela->string('preferencia_comida')->nullable();
            $tabela->string('preferencia_leitura')->nullable();
            $tabela->text('talentos')->nullable();

            // -------------------------------------------------------- Familia
            // Sem `conjuge_membro_id`: escolher o conjuge numa lista exigiria
            // expor a lista de membros numa tela publica.
            $tabela->string('conjuge_nome')->nullable();
            $tabela->string('conjuge_escolaridade', 10)->nullable();
            $tabela->string('conjuge_profissao')->nullable();
            $tabela->string('conjuge_religiao')->nullable();
            $tabela->date('data_casamento')->nullable();

            // ------------------------------------------------ Vida na igreja
            $tabela->boolean('pertence_pg')->default(false);
            $tabela->string('pg_qual')->nullable();
            $tabela->text('motivo_escolha_ibpaz')->nullable();

            $tabela->timestamps();

            $tabela->index(['status', 'created_at']);
            $tabela->index(['congregacao_id', 'status']);
        });

        Schema::create('pre_cadastro_filhos', function (Blueprint $tabela): void {
            $tabela->id();
            $tabela->foreignId('pre_cadastro_id')->constrained('pre_cadastros')->cascadeOnDelete();
            $tabela->string('nome');
            $tabela->date('data_nascimento')->nullable();
            $tabela->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_cadastro_filhos');
        Schema::dropIfExists('pre_cadastros');
    }
};
```

- [ ] **Step 4: Criar o model `PreCadastro`**

`app/Models/PreCadastro.php`:

```php
<?php

namespace App\Models;

use App\Enums\CargoEclesiastico;
use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Concerns\CamposDaFicha;
use Carbon\CarbonInterface;
use Database\Factories\PreCadastroFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma proposta de ficha esperando aprovacao.
 *
 * @property int $id
 * @property int|null $membro_id
 * @property int $congregacao_id
 * @property OrigemPreCadastro $origem
 * @property string|null $origem_referencia
 * @property StatusPreCadastro $status
 * @property string|null $cpf_pendente
 * @property string|null $foto
 * @property CarbonInterface|null $consentimento_em
 * @property string|null $consentimento_ip
 * @property int|null $revisado_por
 * @property CarbonInterface|null $revisado_em
 * @property string|null $motivo_recusa
 * @property string $nome
 * @property string|null $cpf
 * @property CargoEclesiastico|null $cargo
 * @property CarbonInterface|null $data_nascimento
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'membro_id', 'congregacao_id', 'origem', 'origem_referencia', 'status',
    'foto', 'consentimento_em', 'consentimento_ip',
    'nome', 'cpf', 'cargo', 'sexo', 'estado_civil', 'data_nascimento', 'natural_de',
    'nome_pai', 'nome_mae', 'endereco', 'bairro', 'cidade', 'estado', 'cep',
    'telefone_residencial', 'celular', 'email',
    'ocupacao_principal', 'empresa', 'telefone_empresa', 'endereco_empresa',
    'escolaridade', 'curso_formacao',
    'batismo_data', 'batismo_igreja', 'batismo_cidade', 'batismo_estado',
    'igreja_anterior_nome', 'igreja_anterior_cidade', 'igreja_anterior_estado',
    'preferencia_esporte', 'preferencia_comida', 'preferencia_leitura', 'talentos',
    'conjuge_nome', 'conjuge_escolaridade', 'conjuge_profissao', 'conjuge_religiao',
    'data_casamento', 'pertence_pg', 'pg_qual', 'motivo_escolha_ibpaz',
])]
class PreCadastro extends Model
{
    /** @use HasFactory<PreCadastroFactory> */
    use CamposDaFicha, HasFactory;

    protected $table = 'pre_cadastros';

    /**
     * Mantem o `cpf_pendente` em dia sem depender de ninguem lembrar.
     *
     * A coluna e o que impede duas propostas abertas para a mesma pessoa. Se
     * a manutencao dela morasse no service, bastaria um caminho novo esquecer
     * de atualiza-la para o unique virar decoracao.
     */
    protected static function booted(): void
    {
        static::saving(function (self $proposta): void {
            $proposta->cpf_pendente = $proposta->status === StatusPreCadastro::Pendente
                ? $proposta->cpf
                : null;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->castsDaFicha(),
            'origem' => OrigemPreCadastro::class,
            'status' => StatusPreCadastro::class,
            'cargo' => CargoEclesiastico::class,
            'batismo_data' => 'date',
            'consentimento_em' => 'datetime',
            'revisado_em' => 'datetime',
        ];
    }

    /**
     * Campos que viajam da proposta para a ficha de membro na aprovacao.
     *
     * Sai `conjuge_membro_id` (a proposta so tem o nome escrito a mao) e
     * entram os campos que a ficha de membro tem alem dos comuns.
     *
     * @return list<string>
     */
    public static function camposDaProposta(): array
    {
        return [
            ...array_values(array_diff(self::camposComuns(), ['conjuge_membro_id'])),
            'cargo',
            'batismo_data', 'batismo_igreja', 'batismo_cidade', 'batismo_estado',
            'igreja_anterior_nome', 'igreja_anterior_cidade', 'igreja_anterior_estado',
            'preferencia_esporte', 'preferencia_comida', 'preferencia_leitura',
        ];
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /** @return BelongsTo<User, $this> */
    public function revisadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por');
    }

    /** @return HasMany<PreCadastroFilho, $this> */
    public function filhos(): HasMany
    {
        return $this->hasMany(PreCadastroFilho::class)->orderBy('data_nascimento');
    }

    /** @param Builder<self> $query */
    public function scopePendentes(Builder $query): void
    {
        $query->where('status', StatusPreCadastro::Pendente);
    }

    /** Proposta de atualizacao de ficha existente, e nao de ficha nova. */
    public function ehAtualizacao(): bool
    {
        return $this->membro_id !== null;
    }
}
```

- [ ] **Step 5: Criar `PreCadastroFilho` e a factory**

`app/Models/PreCadastroFilho.php`:

```php
<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Filho declarado numa proposta de ficha.
 *
 * @property int $id
 * @property int $pre_cadastro_id
 * @property string $nome
 * @property CarbonInterface|null $data_nascimento
 */
#[Fillable(['pre_cadastro_id', 'nome', 'data_nascimento'])]
class PreCadastroFilho extends Model
{
    protected $table = 'pre_cadastro_filhos';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data_nascimento' => 'date'];
    }

    /** @return BelongsTo<PreCadastro, $this> */
    public function preCadastro(): BelongsTo
    {
        return $this->belongsTo(PreCadastro::class);
    }
}
```

`database/factories/PreCadastroFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\PreCadastro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PreCadastro>
 */
class PreCadastroFactory extends Factory
{
    protected $model = PreCadastro::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'congregacao_id' => Congregacao::factory(),
            'origem' => OrigemPreCadastro::LinkPublico,
            'status' => StatusPreCadastro::Pendente,
            'nome' => fake()->name(),
            // Sem CPF por padrao: quem precisa de CPF passa um valido, e quem
            // nao precisa nao esbarra no unique de `cpf_pendente`.
            'cpf' => null,
            'data_nascimento' => fake()->dateTimeBetween('-70 years', '-12 years'),
            'celular' => fake()->numerify('65#########'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function daImportacao(string $referencia): static
    {
        return $this->state(fn (): array => [
            'origem' => OrigemPreCadastro::Importacao,
            'origem_referencia' => $referencia,
        ]);
    }

    public function comStatus(StatusPreCadastro $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
```

- [ ] **Step 6: Rodar os testes**

```bash
"$PHP" artisan test --filter=PreCadastroModelTest
```

Esperado: PASS, 4 testes.

- [ ] **Step 7: Rodar a suíte completa**

```bash
composer test
```

- [ ] **Step 8: Commit**

```bash
git add database/migrations database/factories app/Models tests/Feature/PreCadastros
git commit -m "feat(pre-cadastro): tabela de staging, models e factory"
```

---


---

## Task 5: `NormalizadorDeFicha` — a limpeza dos dados da planilha

**Files:**
- Create: `app/Services/NormalizadorDeFicha.php`
- Test: `tests/Unit/NormalizadorDeFichaTest.php`

**Interfaces:**
- Consumes: `CpfValido::passa()` da Task 1.
- Produces: métodos estáticos `cpf(mixed): ?string`, `nome(mixed): ?string`, `data(mixed): ?CarbonImmutable`, `telefone(mixed): ?string`, `cep(mixed): ?string`, `cidade(mixed): ?string`, `uf(mixed): ?string`. Todos aceitam qualquer entrada e devolvem valor limpo ou `null` — nunca lançam.

**Correção em relação à spec:** a spec dizia "telefone: descarta o que tiver menos de 8 dígitos". Está errado. O `MembroRequest` valida `digits_between:10,11`, então um telefone de 8 ou 9 dígitos entraria na proposta e depois **impediria a secretaria de salvar a ficha aprovada** sem antes corrigir o telefone. O corte é em **10 dígitos**. Custo medido: 3 telefones descartados nos 740 registros (um de 8, dois de 9). A Step 5 desta task atualiza a spec.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Unit/NormalizadorDeFichaTest.php`:

```php
<?php

namespace Tests\Unit;

use App\Services\NormalizadorDeFicha;
use PHPUnit\Framework\TestCase;

class NormalizadorDeFichaTest extends TestCase
{
    public function test_cpf_tira_a_mascara(): void
    {
        $this->assertSame('00474330192', NormalizadorDeFicha::cpf('004.743.301-92'));
    }

    public function test_cpf_invalido_vira_null(): void
    {
        $this->assertNull(NormalizadorDeFicha::cpf('004.743.301-93'));
        $this->assertNull(NormalizadorDeFicha::cpf(''));
        $this->assertNull(NormalizadorDeFicha::cpf(null));
    }

    public function test_nome_sai_da_caixa_alta_com_preposicoes_minusculas(): void
    {
        // As duas planilhas guardam nome em CAIXA ALTA.
        $this->assertSame(
            'Marici Raquel dos Santos',
            NormalizadorDeFicha::nome('MARICI RAQUEL DOS SANTOS '),
        );
        $this->assertSame(
            'Adélia Nonata da Silva',
            NormalizadorDeFicha::nome('ADÉLIA NONATA DA SILVA'),
        );
    }

    public function test_nome_colapsa_espacos_repetidos(): void
    {
        $this->assertSame('Ana Maria', NormalizadorDeFicha::nome('  ANA    MARIA  '));
    }

    public function test_data_aceita_serial_do_excel(): void
    {
        // ficha-1 guarda data como numero serial.
        $this->assertSame('1991-01-01', NormalizadorDeFicha::data(33239)?->toDateString());
        $this->assertSame('1986-06-07', NormalizadorDeFicha::data(31570)?->toDateString());
    }

    public function test_data_aceita_dia_mes_ano(): void
    {
        // ficha-2 guarda data como texto dd/mm/aaaa.
        $this->assertSame('1984-09-26', NormalizadorDeFicha::data('26/09/1984')?->toDateString());
    }

    public function test_data_absurda_vira_null(): void
    {
        // Caso real: Lauana Wobeto, ficha-1, com "0977-01-05".
        $this->assertNull(NormalizadorDeFicha::data('0977-01-05'));
        $this->assertNull(NormalizadorDeFicha::data(''));
        $this->assertNull(NormalizadorDeFicha::data(null));
    }

    public function test_data_no_futuro_vira_null(): void
    {
        // Ninguem nasce amanha; e erro de digitacao, nao dado.
        $this->assertNull(NormalizadorDeFicha::data('01/01/2099'));
    }

    public function test_telefone_mantem_dez_e_onze_digitos(): void
    {
        $this->assertSame('65981197693', NormalizadorDeFicha::telefone('(65) 98119-7693   '));
        $this->assertSame('6532519990', NormalizadorDeFicha::telefone('(65) 3251-9990'));
    }

    public function test_telefone_curto_demais_vira_null(): void
    {
        // Abaixo de 10 digitos o numero nao passaria no `digits_between:10,11`
        // da ficha — entraria na proposta e travaria a edicao depois.
        $this->assertNull(NormalizadorDeFicha::telefone('92509990'));
        $this->assertNull(NormalizadorDeFicha::telefone('65'));
        $this->assertNull(NormalizadorDeFicha::telefone(''));
    }

    public function test_cep_fica_so_com_digitos(): void
    {
        $this->assertSame('78058620', NormalizadorDeFicha::cep('78.058-620'));
        $this->assertNull(NormalizadorDeFicha::cep('7805'));
        $this->assertNull(NormalizadorDeFicha::cep(''));
    }

    public function test_cidade_normaliza_grafia(): void
    {
        foreach (['VARZEA GRANDE', 'Várzea grande', 'várzea grande '] as $entrada) {
            $this->assertSame('Várzea Grande', NormalizadorDeFicha::cidade($entrada));
        }

        $this->assertSame('Cuiabá', NormalizadorDeFicha::cidade('CUIABA'));
        $this->assertSame('Cuiabá', NormalizadorDeFicha::cidade('Cuiabá'));
    }

    public function test_cidade_desconhecida_so_ganha_caixa_de_titulo(): void
    {
        $this->assertSame(
            'Nossa Senhora do Livramento',
            NormalizadorDeFicha::cidade('NOSSA SENHORA DO LIVRAMENTO'),
        );
    }

    public function test_uf_vira_caixa_alta_de_duas_letras(): void
    {
        $this->assertSame('MT', NormalizadorDeFicha::uf('mt'));
        $this->assertNull(NormalizadorDeFicha::uf('Mato Grosso'));
        $this->assertNull(NormalizadorDeFicha::uf(''));
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
PHP="/c/Users/creci.com/.config/herd/bin/php84/php.exe"
"$PHP" artisan test --filter=NormalizadorDeFichaTest
```

Esperado: FAIL com `Class "App\Services\NormalizadorDeFicha" not found`.

- [ ] **Step 3: Criar `app/Services/NormalizadorDeFicha.php`**

```php
<?php

namespace App\Services;

use App\Rules\CpfValido;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as DataDoExcel;
use Throwable;

/**
 * Limpeza dos dados que vem das planilhas do sistema antigo.
 *
 * Sao funcoes puras de proposito: entram 740 linhas de dado sujo e cada uma
 * precisa ser conferida sem tocar em banco, sem lancar excecao e sem parar a
 * importacao. **Todo metodo devolve o valor limpo ou `null`** — quem chama
 * decide o que fazer com o `null`, e o comando reporta.
 *
 * O criterio geral e conservador: na duvida, `null` mais uma linha no
 * relatorio valem mais que um dado errado gravado com cara de certo.
 */
class NormalizadorDeFicha
{
    /** Preposicoes que ficam minusculas no meio do nome. */
    private const PARTICULAS = ['de', 'da', 'do', 'das', 'dos', 'e', 'di', 'du', 'del', 'van', 'von'];

    /**
     * Grafias que aparecem nas planilhas e a forma correta.
     *
     * So as duas cidades que respondem por 406 dos 409 enderecos. Qualquer
     * outra cai no caso geral (caixa de titulo) — a lista existe para acertar
     * o acento, nao para catalogar o Brasil.
     */
    private const CIDADES = [
        'varzea grande' => 'Várzea Grande',
        'cuiaba' => 'Cuiabá',
    ];

    public static function cpf(mixed $valor): ?string
    {
        $digitos = self::digitos($valor);

        return $digitos !== null && CpfValido::passa($digitos) ? $digitos : null;
    }

    public static function nome(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $palavras = explode(' ', mb_strtolower($texto));

        $formatadas = array_map(
            function (string $palavra, int $posicao): string {
                // Particula so fica minuscula no meio: "Dos Santos" vira
                // "dos Santos", mas "Da Silva" no comeco continua "Da Silva".
                if ($posicao > 0 && in_array($palavra, self::PARTICULAS, true)) {
                    return $palavra;
                }

                return mb_convert_case($palavra, MB_CASE_TITLE);
            },
            $palavras,
            array_keys($palavras),
        );

        return implode(' ', $formatadas);
    }

    /**
     * Data de nascimento ou de batismo.
     *
     * Aceita os dois formatos das planilhas: serial do Excel (ficha-1) e
     * `dd/mm/aaaa` (ficha-2). Data no futuro e recusada — ninguem nasce ou se
     * batiza amanha, entao e erro de digitacao.
     */
    public static function data(mixed $valor): ?CarbonImmutable
    {
        if (is_numeric($valor) && (float) $valor > 0) {
            try {
                $convertida = CarbonImmutable::instance(
                    DataDoExcel::excelToDateTimeObject((float) $valor),
                );
            } catch (Throwable) {
                return null;
            }

            return self::plausivel($convertida->startOfDay());
        }

        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        try {
            $convertida = CarbonImmutable::createFromFormat('d/m/Y', $texto);
        } catch (Throwable) {
            return null;
        }

        return $convertida === false ? null : self::plausivel($convertida->startOfDay());
    }

    /**
     * Telefone com DDD.
     *
     * O corte e em 10 digitos porque e o piso do `digits_between:10,11` da
     * ficha. Deixar entrar um numero de 8 digitos gravaria uma proposta que a
     * secretaria nao conseguiria salvar depois de aprovar sem antes corrigir
     * o telefone — o dado incompleto atrapalharia mais do que ajuda.
     */
    public static function telefone(mixed $valor): ?string
    {
        $digitos = self::digitos($valor);

        if ($digitos === null) {
            return null;
        }

        $tamanho = strlen($digitos);

        return $tamanho === 10 || $tamanho === 11 ? $digitos : null;
    }

    public static function cep(mixed $valor): ?string
    {
        $digitos = self::digitos($valor);

        return $digitos !== null && strlen($digitos) === 8 ? $digitos : null;
    }

    public static function cidade(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $chave = mb_strtolower(self::semAcento($texto));

        return self::CIDADES[$chave] ?? self::nome($texto);
    }

    public static function uf(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null || mb_strlen($texto) !== 2) {
            return null;
        }

        return mb_strtoupper($texto);
    }

    /** Texto aparado, com espacos internos colapsados, ou null se vazio. */
    private static function texto(mixed $valor): ?string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return null;
        }

        $limpo = trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');

        return $limpo === '' ? null : $limpo;
    }

    private static function digitos(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $texto) ?? '';

        return $digitos === '' ? null : $digitos;
    }

    /** Recusa data fora da faixa em que um ser humano vivo poderia ter nascido. */
    private static function plausivel(CarbonImmutable $data): ?CarbonImmutable
    {
        if ($data->isFuture() || $data->year < 1900) {
            return null;
        }

        return $data;
    }

    private static function semAcento(string $texto): string
    {
        $convertido = iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return $convertido === false ? $texto : $convertido;
    }
}
```

- [ ] **Step 4: Rodar e confirmar que passa**

```bash
"$PHP" artisan test --filter=NormalizadorDeFichaTest
```

Esperado: PASS, 14 testes.

- [ ] **Step 5: Corrigir a linha da spec sobre telefone**

Em `docs/superpowers/specs/2026-08-20-pre-cadastro-de-membros-design.md`, na tabela de normalizações, trocar a linha do telefone por:

```
| Telefone | Só dígitos; mantém apenas 10 ou 11 (piso do `digits_between` da ficha). Descarta 3 dos 740 |
```

- [ ] **Step 6: Rodar a suíte completa e commitar**

```bash
composer test
git add app/Services/NormalizadorDeFicha.php tests/Unit/NormalizadorDeFichaTest.php docs/superpowers/specs
git commit -m "feat(importacao): normalizador dos dados das fichas antigas"
```

---

## Task 6: `LeitorDeFichaAntiga` — planilha em linhas

**Files:**
- Create: `app/Exceptions/PlanilhaIlegivel.php`, `app/Services/LeitorDeFichaAntiga.php`
- Test: `tests/Unit/LeitorDeFichaAntigaTest.php`

**Interfaces:**
- Consumes: nada das tasks anteriores — é puramente leitura.
- Produces: `LeitorDeFichaAntiga::linhas(string $caminho): list<array{numero: int, dados: array<string, mixed>}>`; lança `App\Exceptions\PlanilhaIlegivel` quando não encontra cabeçalho ou o arquivo não abre.

**Por que existe separado do comando:** achar o cabeçalho e casar colunas por nome é a parte que precisa de teste minucioso, e não tem nada a ver com banco. Separada, roda como teste unitário em milissegundos, e o comando fica com a responsabilidade que é dele — decidir o que fazer com cada linha.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Unit/LeitorDeFichaAntigaTest.php`:

```php
<?php

namespace Tests\Unit;

use App\Exceptions\PlanilhaIlegivel;
use App\Services\LeitorDeFichaAntiga;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PHPUnit\Framework\TestCase;

class LeitorDeFichaAntigaTest extends TestCase
{
    /** @var list<string> */
    private array $temporarios = [];

    protected function tearDown(): void
    {
        foreach ($this->temporarios as $caminho) {
            @unlink($caminho);
        }

        parent::tearDown();
    }

    /**
     * Gera um .xls de verdade para o teste.
     *
     * As planilhas reais sao dado pessoal de 740 pessoas e nao entram no
     * repositorio — o fixture e construido aqui, com a mesma forma e dados
     * inventados.
     *
     * @param  list<list<mixed>>  $linhas
     */
    private function planilha(array $linhas): string
    {
        $planilha = new Spreadsheet;
        $aba = $planilha->getActiveSheet();
        $aba->setTitle('Consulta');
        $aba->fromArray($linhas, null, 'A1', true);

        $caminho = tempnam(sys_get_temp_dir(), 'ficha').'.xls';
        (new Xls($planilha))->save($caminho);
        $this->temporarios[] = $caminho;

        return $caminho;
    }

    public function test_le_layout_com_cabecalho_na_primeira_linha(): void
    {
        // Forma da ficha-2.
        $caminho = $this->planilha([
            ['Endereço', 'Data de Nasc', 'CPF', 'Nome', 'Cargo', 'Celular'],
            ['Rua I', '26/09/1984', '00413032108', 'ADÉLIA NONATA', 'Membro', '(65) 99695-5488'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertCount(1, $linhas);
        $this->assertSame('ADÉLIA NONATA', $linhas[0]['dados']['Nome']);
        $this->assertSame('Rua I', $linhas[0]['dados']['Endereço']);
        // O numero e o da linha na planilha, contando o cabecalho — e o que a
        // secretaria ve ao abrir o arquivo para conferir.
        $this->assertSame(2, $linhas[0]['numero']);
    }

    public function test_le_layout_com_cabecalho_na_terceira_linha(): void
    {
        // Forma da ficha-1: duas linhas de titulo antes do cabecalho.
        $caminho = $this->planilha([
            [null, null, null, null, null],
            ['Congregação => IGREJA BATISTA DA PAZ DE CUIABÁ', null, null, null, null],
            ['Código', 'Nome', 'Cargo', 'Data de nascimento', 'CPF'],
            [5, 'LAÍZE SANTOS', null, 33239, '004.743.301-92'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertCount(1, $linhas);
        $this->assertSame('LAÍZE SANTOS', $linhas[0]['dados']['Nome']);
        $this->assertSame(4, $linhas[0]['numero']);
    }

    public function test_ignora_linhas_sem_nome(): void
    {
        $caminho = $this->planilha([
            ['Nome', 'CPF'],
            ['ANA', '00474330192'],
            ['   ', '06361063909'],
            [null, null],
        ]);

        $this->assertCount(1, LeitorDeFichaAntiga::linhas($caminho));
    }

    public function test_planilha_sem_cabecalho_reconhecivel_e_recusada(): void
    {
        $caminho = $this->planilha([
            ['Coluna A', 'Coluna B'],
            ['x', 'y'],
        ]);

        $this->expectException(PlanilhaIlegivel::class);

        LeitorDeFichaAntiga::linhas($caminho);
    }

    public function test_cabecalho_e_casado_sem_caixa_e_sem_acento(): void
    {
        // A mesma coluna aparece como "CPF", "Cpf" e "cpf " em exportacoes
        // diferentes do sistema antigo.
        $caminho = $this->planilha([
            ['  nome ', 'Cpf'],
            ['ANA', '00474330192'],
        ]);

        $linhas = LeitorDeFichaAntiga::linhas($caminho);

        $this->assertSame('ANA', $linhas[0]['dados']['Nome']);
        $this->assertSame('00474330192', $linhas[0]['dados']['CPF']);
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=LeitorDeFichaAntigaTest
```

Esperado: FAIL com `Class "App\Services\LeitorDeFichaAntiga" not found`.

- [ ] **Step 3: Criar `app/Exceptions/PlanilhaIlegivel.php`**

```php
<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A planilha nao tem a forma que a importacao espera.
 *
 * Na pratica: nao existe linha que sirva de cabecalho, ou o arquivo nao abre.
 * Melhor parar com mensagem clara do que importar 300 linhas em branco.
 */
class PlanilhaIlegivel extends RuntimeException {}
```

- [ ] **Step 4: Criar `app/Services/LeitorDeFichaAntiga.php`**

```php
<?php

namespace App\Services;

use App\Exceptions\PlanilhaIlegivel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Le uma exportacao do sistema antigo e devolve linhas com chave de coluna.
 *
 * As duas planilhas tem layouts diferentes: na ficha-2 o cabecalho esta na
 * primeira linha; na ficha-1 esta na terceira, depois de um titulo e de uma
 * linha em branco. Em vez de cravar o indice por arquivo — que quebraria na
 * proxima exportacao — o leitor **procura** a linha de cabecalho: e a primeira
 * que contem, ao mesmo tempo, uma coluna de nome e uma de CPF.
 *
 * O casamento das colunas e feito **por nome normalizado** (sem caixa, sem
 * acento, sem espaco sobrando), nunca por posicao: a ordem das colunas muda
 * entre os dois arquivos e nao e garantia de nada.
 */
class LeitorDeFichaAntiga
{
    /** Colunas que precisam existir para a linha valer como cabecalho. */
    private const OBRIGATORIAS = ['nome', 'cpf'];

    /**
     * Nome normalizado -> nome canonico usado pelo restante do sistema.
     *
     * O que nao estiver aqui passa com o texto original do cabecalho, para
     * nao perder coluna que alguem acrescente no sistema antigo.
     */
    private const CANONICOS = [
        'nome' => 'Nome',
        'cpf' => 'CPF',
        'rg' => 'RG',
        'codigo' => 'Código',
        'cargo' => 'Cargo',
        'celular' => 'Celular',
        'email' => 'Email',
        'endereco' => 'Endereço',
        'bairro' => 'Bairro',
        'cidade' => 'Cidade',
        'cep' => 'Cep',
        'batismo' => 'Batismo',
        'data de nasc' => 'Data de nascimento',
        'data de nascimento' => 'Data de nascimento',
        'fone res.' => 'Fone Res.',
        'fone res' => 'Fone Res.',
    ];

    /**
     * @return list<array{numero: int, dados: array<string, mixed>}>
     *
     * @throws PlanilhaIlegivel
     */
    public static function linhas(string $caminho): array
    {
        $matriz = self::matriz($caminho);
        $indiceCabecalho = self::acharCabecalho($matriz);

        if ($indiceCabecalho === null) {
            throw new PlanilhaIlegivel(
                "Nao encontrei um cabecalho com colunas de nome e CPF em [{$caminho}]."
            );
        }

        $colunas = self::colunas($matriz[$indiceCabecalho]);
        $linhas = [];

        foreach ($matriz as $indice => $linha) {
            if ($indice <= $indiceCabecalho) {
                continue;
            }

            $dados = [];

            foreach ($colunas as $posicao => $nome) {
                $dados[$nome] = $linha[$posicao] ?? null;
            }

            // Linha sem nome nao e pessoa — e rodape, total ou sobra de
            // formatacao da exportacao.
            if (trim((string) ($dados['Nome'] ?? '')) === '') {
                continue;
            }

            $linhas[] = ['numero' => $indice + 1, 'dados' => $dados];
        }

        return $linhas;
    }

    /**
     * @return list<list<mixed>>
     *
     * @throws PlanilhaIlegivel
     */
    private static function matriz(string $caminho): array
    {
        try {
            $leitor = IOFactory::createReaderForFile($caminho);
            $leitor->setReadDataOnly(true);

            /** @var list<list<mixed>> $matriz */
            $matriz = $leitor->load($caminho)
                ->getActiveSheet()
                ->toArray(null, true, false, false);
        } catch (Throwable $erro) {
            throw new PlanilhaIlegivel(
                "Nao consegui abrir [{$caminho}]: {$erro->getMessage()}",
                previous: $erro,
            );
        }

        return $matriz;
    }

    /**
     * @param  list<list<mixed>>  $matriz
     */
    private static function acharCabecalho(array $matriz): ?int
    {
        foreach ($matriz as $indice => $linha) {
            $normalizadas = array_map(
                static fn (mixed $celula): string => self::normalizar($celula),
                $linha,
            );

            $encontradas = 0;

            foreach (self::OBRIGATORIAS as $obrigatoria) {
                foreach ($normalizadas as $nome) {
                    if ($nome !== '' && str_contains($nome, $obrigatoria)) {
                        $encontradas++;

                        break;
                    }
                }
            }

            if ($encontradas === count(self::OBRIGATORIAS)) {
                return $indice;
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $cabecalho
     * @return array<int, string>
     */
    private static function colunas(array $cabecalho): array
    {
        $colunas = [];

        foreach ($cabecalho as $posicao => $celula) {
            $normalizado = self::normalizar($celula);

            if ($normalizado === '') {
                continue;
            }

            $colunas[$posicao] = self::CANONICOS[$normalizado] ?? trim((string) $celula);
        }

        return $colunas;
    }

    private static function normalizar(mixed $valor): string
    {
        if (! is_string($valor) && ! is_numeric($valor)) {
            return '';
        }

        $texto = trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');
        $semAcento = iconv('UTF-8', 'ASCII//TRANSLIT', $texto);

        return mb_strtolower($semAcento === false ? $texto : $semAcento);
    }
}
```

- [ ] **Step 5: Rodar e confirmar que passa**

```bash
"$PHP" artisan test --filter=LeitorDeFichaAntigaTest
```

Esperado: PASS, 5 testes.

- [ ] **Step 6: Conferir contra as planilhas reais**

Único momento do plano em que os arquivos reais são tocados. **Não imprimir nome, CPF ou qualquer dado pessoal no console** — só contagens e nomes de coluna.

```bash
"$PHP" artisan tinker --execute="\$a = App\Services\LeitorDeFichaAntiga::linhas(storage_path('app/private/ficha-1.xls')); \$b = App\Services\LeitorDeFichaAntiga::linhas(storage_path('app/private/ficha-2.xls')); echo 'ficha-1: '.count(\$a).' (esperado 312)'.PHP_EOL; echo 'ficha-2: '.count(\$b).' (esperado 428)'.PHP_EOL; echo 'colunas 1: '.implode(' | ', array_keys(\$a[0]['dados'])).PHP_EOL; echo 'colunas 2: '.implode(' | ', array_keys(\$b[0]['dados'])).PHP_EOL;"
```

Esperado: **312** e **428**. Outro número significa que a detecção de cabeçalho errou — corrigir antes de seguir para a Task 7.

- [ ] **Step 7: Rodar a suíte completa e commitar**

```bash
composer test
git add app/Services/LeitorDeFichaAntiga.php app/Exceptions/PlanilhaIlegivel.php tests/Unit/LeitorDeFichaAntigaTest.php
git commit -m "feat(importacao): leitor de planilha com deteccao de cabecalho"
```

---

## Task 7: Comando `ibpaz:importar-fichas`

**Files:**
- Create: `app/Support/ResultadoDaImportacao.php`, `app/Services/ImportadorDeFichas.php`, `app/Console/Commands/ImportarFichas.php`
- Modify: `app/Services/NormalizadorDeFicha.php` (acrescenta `email()`), `tests/Unit/NormalizadorDeFichaTest.php`
- Test: `tests/Feature/PreCadastros/ImportacaoTest.php`

**Interfaces:**
- Consumes: `LeitorDeFichaAntiga::linhas()` (Task 6), `NormalizadorDeFicha::*` (Task 5), `PreCadastro` e `PreCadastroFactory` (Task 4), `CargoEclesiastico::deTextoLivre()` (Task 1).
- Produces: `ImportadorDeFichas::importar(string $caminho, Congregacao $congregacao, bool $simular = false): ResultadoDaImportacao`; `ResultadoDaImportacao` com `int $lidos`, `int $criados`, `int $atualizados`, `int $pulados`, `int $rejeitados` e `list<array{linha: int, nome: string, motivo: string}> $avisos`. Comando artisan `ibpaz:importar-fichas`.

**Por que o serviço é separado do comando:** o teste precisa afirmar sobre contadores e avisos, não sobre texto impresso no console. O comando fica com o que é dele — resolver argumentos, chamar o serviço e desenhar a tabela.

- [ ] **Step 1: Acrescentar `email()` ao normalizador**

As planilhas trazem e-mail com espaço sobrando (`marici.raquel@gmail.com `) e 25 registros sem e-mail nenhum. Acrescentar em `tests/Unit/NormalizadorDeFichaTest.php`:

```php
    public function test_email_e_aparado_e_minusculo(): void
    {
        $this->assertSame('marici.raquel@gmail.com', NormalizadorDeFicha::email('  Marici.Raquel@Gmail.com '));
    }

    public function test_email_invalido_vira_null(): void
    {
        $this->assertNull(NormalizadorDeFicha::email('nao-e-email'));
        $this->assertNull(NormalizadorDeFicha::email(''));
        $this->assertNull(NormalizadorDeFicha::email(null));
    }
```

E em `app/Services/NormalizadorDeFicha.php`, junto dos demais métodos públicos:

```php
    public static function email(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        if ($texto === null) {
            return null;
        }

        $minusculo = mb_strtolower($texto);

        return filter_var($minusculo, FILTER_VALIDATE_EMAIL) === false ? null : $minusculo;
    }
```

Rodar: `"$PHP" artisan test --filter=NormalizadorDeFichaTest` — esperado PASS, 16 testes.

- [ ] **Step 2: Escrever o teste de importação que falha**

Criar `tests/Feature/PreCadastros/ImportacaoTest.php`:

```php
<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\CargoEclesiastico;
use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Services\ImportadorDeFichas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

class ImportacaoTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $temporarios = [];

    protected function tearDown(): void
    {
        foreach ($this->temporarios as $caminho) {
            @unlink($caminho);
        }

        parent::tearDown();
    }

    /**
     * @param  list<list<mixed>>  $linhas
     */
    private function planilha(array $linhas): string
    {
        $planilha = new Spreadsheet;
        $planilha->getActiveSheet()->fromArray($linhas, null, 'A1', true);

        $caminho = tempnam(sys_get_temp_dir(), 'ficha').'.xls';
        (new Xls($planilha))->save($caminho);
        $this->temporarios[] = $caminho;

        return $caminho;
    }

    /** Forma da ficha-2: ficha completa, cabecalho na primeira linha. */
    private function planilhaCompleta(): string
    {
        return $this->planilha([
            ['Endereço', 'Data de Nasc', 'Fone Res.', 'Código', 'Bairro', 'RG', 'CPF', 'Cep', 'Cidade', 'Nome', 'Cargo', 'Celular', 'Batismo'],
            ['Rua I', '26/09/1984', '(65) 3251-9990', 186, 'Primeiro de Março', '15506797', '00413032108', '78.058-620', 'CUIABA', 'ADÉLIA NONATA DA SILVA', 'Diácono', '(65) 99695-5488', '29/04/2001'],
        ]);
    }

    /** Forma da ficha-1: ficha enxuta, cabecalho na terceira linha. */
    private function planilhaEnxuta(): string
    {
        return $this->planilha([
            [null, null, null, null, null, null, null],
            ['Congregação => IGREJA BATISTA DA PAZ DE CUIABÁ', null, null, null, null, null, null],
            ['Código', 'Nome', 'Cargo', 'Data de nascimento', 'CPF', 'Celular', 'Email'],
            [5, 'LAÍZE SANTOS', 'Membro', 33239, '004.743.301-92', '(65) 99629-9503', 'laize@exemplo.com '],
        ]);
    }

    private function importar(string $caminho, bool $simular = false): \App\Support\ResultadoDaImportacao
    {
        return app(ImportadorDeFichas::class)->importar(
            $caminho,
            Congregacao::factory()->sede()->create(),
            $simular,
        );
    }

    public function test_importa_a_ficha_completa_com_todos_os_campos(): void
    {
        $resultado = $this->importar($this->planilhaCompleta());

        $this->assertSame(1, $resultado->lidos);
        $this->assertSame(1, $resultado->criados);

        $proposta = PreCadastro::firstWhere('cpf', '00413032108');

        $this->assertNotNull($proposta);
        $this->assertSame('Adélia Nonata da Silva', $proposta->nome);
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->status);
        $this->assertSame(OrigemPreCadastro::Importacao, $proposta->origem);
        $this->assertSame(CargoEclesiastico::Diacono, $proposta->cargo);
        $this->assertSame('1984-09-26', $proposta->data_nascimento?->toDateString());
        $this->assertSame('2001-04-29', $proposta->batismo_data?->toDateString());
        $this->assertSame('Cuiabá', $proposta->cidade);
        $this->assertSame('78058620', $proposta->cep);
        $this->assertSame('65996955488', $proposta->celular);
        $this->assertSame('6532519990', $proposta->telefone_residencial);
        // O sexo nao existe em nenhuma das planilhas.
        $this->assertNull($proposta->sexo);
    }

    public function test_rg_nao_e_importado(): void
    {
        // Minimizacao LGPD: nenhum modulo do sistema usa RG.
        $this->importar($this->planilhaCompleta());

        $proposta = PreCadastro::firstWhere('cpf', '00413032108');

        $this->assertNotNull($proposta);
        $this->assertArrayNotHasKey('rg', $proposta->getAttributes());
    }

    public function test_importa_a_ficha_enxuta_com_serial_do_excel(): void
    {
        $this->importar($this->planilhaEnxuta());

        $proposta = PreCadastro::firstWhere('cpf', '00474330192');

        $this->assertNotNull($proposta);
        $this->assertSame('Laíze Santos', $proposta->nome);
        $this->assertSame('1991-01-01', $proposta->data_nascimento?->toDateString());
        $this->assertSame('laize@exemplo.com', $proposta->email);
    }

    public function test_guarda_a_referencia_da_linha_de_origem(): void
    {
        $caminho = $this->planilhaEnxuta();

        $this->importar($caminho);

        $proposta = PreCadastro::firstWhere('cpf', '00474330192');

        $this->assertNotNull($proposta->origem_referencia);
        // Basename do arquivo + o Codigo do sistema antigo: e o que permite
        // voltar na planilha e conferir a linha.
        $this->assertStringContainsString('#5', $proposta->origem_referencia);
    }

    public function test_linha_sem_cpf_e_rejeitada_e_nomeada_no_relatorio(): void
    {
        // Casos reais: Antonio dos Santos Mendonca e Joao Felipe Freire de
        // Souza, na ficha-1. Sem chave nao ha como evitar duplicata.
        $caminho = $this->planilha([
            ['Código', 'Nome', 'CPF'],
            [1, 'ANTÔNIO DOS SANTOS MENDONÇA', null],
        ]);

        $resultado = $this->importar($caminho);

        $this->assertSame(0, $resultado->criados);
        $this->assertSame(1, $resultado->rejeitados);
        $this->assertSame(0, PreCadastro::count());
        $this->assertStringContainsString('Antônio', $resultado->avisos[0]['nome']);
        $this->assertStringContainsString('CPF', $resultado->avisos[0]['motivo']);
    }

    public function test_data_invalida_entra_com_nascimento_nulo_e_gera_aviso(): void
    {
        // Caso real: Lauana Wobeto, com "0977-01-05" na ficha-1.
        $caminho = $this->planilha([
            ['Código', 'Nome', 'CPF', 'Data de nascimento'],
            [2, 'LAUANA WOBETO', '004.743.301-92', '0977-01-05'],
        ]);

        $resultado = $this->importar($caminho);

        $this->assertSame(1, $resultado->criados);
        $this->assertNull(PreCadastro::firstWhere('cpf', '00474330192')?->data_nascimento);
        $this->assertNotEmpty($resultado->avisos);
        $this->assertStringContainsString('nascimento', $resultado->avisos[0]['motivo']);
    }

    public function test_cargo_desconhecido_entra_nulo_com_aviso(): void
    {
        $caminho = $this->planilha([
            ['Código', 'Nome', 'CPF', 'Cargo'],
            [3, 'ANA MARIA', '004.743.301-92', 'Bispo Primaz'],
        ]);

        $resultado = $this->importar($caminho);

        $this->assertNull(PreCadastro::firstWhere('cpf', '00474330192')?->cargo);
        $this->assertStringContainsString('cargo', $resultado->avisos[0]['motivo']);
    }

    public function test_rodar_duas_vezes_atualiza_em_vez_de_duplicar(): void
    {
        $caminho = $this->planilhaEnxuta();

        $this->importar($caminho);
        $segundo = $this->importar($caminho);

        $this->assertSame(0, $segundo->criados);
        $this->assertSame(1, $segundo->atualizados);
        $this->assertSame(1, PreCadastro::count());
    }

    public function test_pula_quem_ja_e_membro(): void
    {
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);

        $resultado = $this->importar($this->planilhaEnxuta());

        $this->assertSame(0, $resultado->criados);
        $this->assertSame(1, $resultado->pulados);
        $this->assertSame(0, PreCadastro::count());
    }

    public function test_pula_quem_ja_e_membro_apagado_por_soft_delete(): void
    {
        // A ficha apagada ainda ocupa o CPF no indice unico de `membros` —
        // criar a proposta so adiaria o estouro para a hora da aprovacao.
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $membro->delete();

        $resultado = $this->importar($this->planilhaEnxuta());

        $this->assertSame(1, $resultado->pulados);
    }

    public function test_dry_run_nao_grava_nada(): void
    {
        $resultado = $this->importar($this->planilhaCompleta(), simular: true);

        $this->assertSame(1, $resultado->criados);
        $this->assertSame(0, PreCadastro::count());
    }

    public function test_comando_usa_a_sede_quando_nao_recebe_congregacao(): void
    {
        $sede = Congregacao::factory()->sede()->create();

        $this->artisan('ibpaz:importar-fichas', ['arquivos' => [$this->planilhaEnxuta()]])
            ->assertExitCode(0);

        $this->assertSame($sede->id, PreCadastro::first()?->congregacao_id);
    }

    public function test_comando_falha_quando_nao_ha_congregacao(): void
    {
        $this->artisan('ibpaz:importar-fichas', ['arquivos' => [$this->planilhaEnxuta()]])
            ->assertExitCode(1);
    }

    public function test_comando_falha_com_arquivo_inexistente(): void
    {
        Congregacao::factory()->sede()->create();

        $this->artisan('ibpaz:importar-fichas', ['arquivos' => ['/nao/existe.xls']])
            ->assertExitCode(1);
    }
}
```

- [ ] **Step 3: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=ImportacaoTest
```

Esperado: FAIL com `Class "App\Services\ImportadorDeFichas" not found`.

- [ ] **Step 4: Criar `app/Support/ResultadoDaImportacao.php`**

```php
<?php

namespace App\Support;

/**
 * O que aconteceu numa importacao de planilha.
 *
 * Existe para o teste poder afirmar sobre numeros e avisos em vez de sobre o
 * texto que o comando imprime. O console e apresentacao; isto e o fato.
 */
class ResultadoDaImportacao
{
    public int $lidos = 0;

    public int $criados = 0;

    public int $atualizados = 0;

    /** Ja existe ficha de membro com aquele CPF. */
    public int $pulados = 0;

    /** Nao entrou de jeito nenhum — sem CPF ou com CPF invalido. */
    public int $rejeitados = 0;

    /**
     * Casos que precisam de olho humano depois da importacao.
     *
     * @var list<array{linha: int, nome: string, motivo: string}>
     */
    public array $avisos = [];

    public function avisar(int $linha, string $nome, string $motivo): void
    {
        $this->avisos[] = ['linha' => $linha, 'nome' => $nome, 'motivo' => $motivo];
    }

    public function somar(self $outro): void
    {
        $this->lidos += $outro->lidos;
        $this->criados += $outro->criados;
        $this->atualizados += $outro->atualizados;
        $this->pulados += $outro->pulados;
        $this->rejeitados += $outro->rejeitados;
        $this->avisos = [...$this->avisos, ...$outro->avisos];
    }
}
```

- [ ] **Step 5: Criar `app/Services/ImportadorDeFichas.php`**

```php
<?php

namespace App\Services;

use App\Enums\CargoEclesiastico;
use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\ResultadoDaImportacao;
use Illuminate\Support\Facades\DB;

/**
 * Transforma uma exportacao do sistema antigo em propostas de ficha.
 *
 * Nada aqui vira membro: tudo entra como pre-cadastro **pendente**, para o
 * Administrador ou a Secretaria aprovar. E a regra do negocio — nenhuma ficha
 * entra no sistema sem alguem olhar.
 *
 * **Idempotente por CPF.** Rodar de novo nao duplica: atualiza a proposta
 * pendente que ja existir. Isso importa porque a importacao das 740 fichas vai
 * ser rodada mais de uma vez ate a planilha estar limpa.
 */
class ImportadorDeFichas
{
    /**
     * Coluna da planilha -> campo da proposta, com o normalizador de cada um.
     *
     * Fica declarativo de proposito: acrescentar uma coluna nova ao sistema
     * antigo e acrescentar uma linha aqui, sem mexer no laco.
     *
     * As colunas ausentes da lista sao ignoradas — incluindo `RG` (decisao de
     * minimizacao LGPD) e as que sao botao da tela antiga (`Iniciar Aprovação`,
     * `Excluir Cadastro`, `Foto`, `Familiares`, `Histórico`, `Inativar`), que
     * estao 100% vazias ou constantes nos dois arquivos.
     *
     * @var array<string, array{campo: string, via: string}>
     */
    private const MAPA = [
        'Nome' => ['campo' => 'nome', 'via' => 'nome'],
        'Data de nascimento' => ['campo' => 'data_nascimento', 'via' => 'data'],
        'Celular' => ['campo' => 'celular', 'via' => 'telefone'],
        'Fone Res.' => ['campo' => 'telefone_residencial', 'via' => 'telefone'],
        'Email' => ['campo' => 'email', 'via' => 'email'],
        'Endereço' => ['campo' => 'endereco', 'via' => 'nome'],
        'Bairro' => ['campo' => 'bairro', 'via' => 'nome'],
        'Cidade' => ['campo' => 'cidade', 'via' => 'cidade'],
        'Cep' => ['campo' => 'cep', 'via' => 'cep'],
        'Batismo' => ['campo' => 'batismo_data', 'via' => 'data'],
    ];

    public function importar(string $caminho, Congregacao $congregacao, bool $simular = false): ResultadoDaImportacao
    {
        $resultado = new ResultadoDaImportacao;
        $arquivo = basename($caminho);

        foreach (LeitorDeFichaAntiga::linhas($caminho) as $linha) {
            $resultado->lidos++;
            $this->processar($linha, $arquivo, $congregacao, $simular, $resultado);
        }

        return $resultado;
    }

    /**
     * @param  array{numero: int, dados: array<string, mixed>}  $linha
     */
    private function processar(
        array $linha,
        string $arquivo,
        Congregacao $congregacao,
        bool $simular,
        ResultadoDaImportacao $resultado,
    ): void {
        $dadosBrutos = $linha['dados'];
        $nome = NormalizadorDeFicha::nome($dadosBrutos['Nome'] ?? null) ?? '(sem nome)';
        $cpf = NormalizadorDeFicha::cpf($dadosBrutos['CPF'] ?? null);

        if ($cpf === null) {
            $resultado->rejeitados++;
            $resultado->avisar(
                $linha['numero'],
                $nome,
                'Sem CPF válido — cadastrar à mão. Sem essa chave não há como evitar ficha duplicada.',
            );

            return;
        }

        // A ficha apagada por soft delete ainda ocupa o CPF no indice unico de
        // `membros`. Criar a proposta so adiaria o estouro para a aprovacao.
        if (Membro::withTrashed()->where('cpf', $cpf)->exists()) {
            $resultado->pulados++;
            $resultado->avisar($linha['numero'], $nome, 'Já existe ficha de membro com este CPF.');

            return;
        }

        $proposta = $this->montar($linha, $arquivo, $congregacao, $cpf, $nome, $resultado);
        $existente = PreCadastro::query()->pendentes()->firstWhere('cpf', $cpf);

        if ($simular) {
            $existente === null ? $resultado->criados++ : $resultado->atualizados++;

            return;
        }

        DB::transaction(function () use ($existente, $proposta, $resultado): void {
            if ($existente === null) {
                PreCadastro::create($proposta);
                $resultado->criados++;

                return;
            }

            $existente->fill($proposta)->save();
            $resultado->atualizados++;
        });
    }

    /**
     * @param  array{numero: int, dados: array<string, mixed>}  $linha
     * @return array<string, mixed>
     */
    private function montar(
        array $linha,
        string $arquivo,
        Congregacao $congregacao,
        string $cpf,
        string $nome,
        ResultadoDaImportacao $resultado,
    ): array {
        $dadosBrutos = $linha['dados'];
        $codigo = trim((string) ($dadosBrutos['Código'] ?? ''));

        $proposta = [
            'congregacao_id' => $congregacao->getKey(),
            'origem' => OrigemPreCadastro::Importacao,
            'origem_referencia' => $codigo === '' ? $arquivo : "{$arquivo}#{$codigo}",
            'status' => StatusPreCadastro::Pendente,
            'cpf' => $cpf,
            'nome' => $nome,
        ];

        foreach (self::MAPA as $coluna => $destino) {
            if (! array_key_exists($coluna, $dadosBrutos)) {
                continue;
            }

            $bruto = $dadosBrutos[$coluna];

            /** @var string|\Carbon\CarbonImmutable|null $limpo */
            $limpo = NormalizadorDeFicha::{$destino['via']}($bruto);
            $proposta[$destino['campo']] = $limpo;

            // Havia dado na planilha e ele nao sobreviveu a limpeza: alguem
            // precisa olhar. Silenciar isto seria perder dado sem avisar.
            if ($limpo === null && trim((string) $bruto) !== '') {
                $resultado->avisar(
                    $linha['numero'],
                    $nome,
                    "Valor de {$destino['campo']} descartado: \"".trim((string) $bruto).'".',
                );
            }
        }

        if (array_key_exists('Cargo', $dadosBrutos)) {
            $cargoBruto = trim((string) ($dadosBrutos['Cargo'] ?? ''));
            $cargo = CargoEclesiastico::deTextoLivre($cargoBruto);
            $proposta['cargo'] = $cargo;

            if ($cargo === null && $cargoBruto !== '') {
                $resultado->avisar($linha['numero'], $nome, "Cargo desconhecido: \"{$cargoBruto}\".");
            }
        }

        // As duas planilhas so trazem endereco de Cuiaba e Varzea Grande.
        if (($proposta['cidade'] ?? null) !== null) {
            $proposta['estado'] = 'MT';
        }

        return $proposta;
    }
}
```

- [ ] **Step 6: Criar `app/Console/Commands/ImportarFichas.php`**

```php
<?php

namespace App\Console\Commands;

use App\Exceptions\PlanilhaIlegivel;
use App\Models\Congregacao;
use App\Services\ImportadorDeFichas;
use App\Support\ResultadoDaImportacao;
use Illuminate\Console\Command;

/**
 * Importa as fichas do sistema antigo como pre-cadastro pendente.
 *
 * Uso tipico, com os dois arquivos de uma vez:
 *
 *   php artisan ibpaz:importar-fichas \
 *       storage/app/private/ficha-1.xls \
 *       storage/app/private/ficha-2.xls
 *
 * Sempre rodar antes com `--dry-run`: ele faz o trabalho inteiro e nao grava,
 * entao o relatorio sai igual e da para conferir os avisos com calma.
 */
class ImportarFichas extends Command
{
    protected $signature = 'ibpaz:importar-fichas
                            {arquivos* : Caminhos dos .xls exportados do sistema antigo}
                            {--congregacao= : ID da congregacao de destino (padrao: a sede)}
                            {--dry-run : Roda tudo e nao grava nada}';

    protected $description = 'Importa fichas do sistema antigo para a fila de pre-cadastro';

    public function __construct(private readonly ImportadorDeFichas $importador)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $congregacao = $this->congregacao();

        if ($congregacao === null) {
            return self::FAILURE;
        }

        /** @var list<string> $arquivos */
        $arquivos = $this->argument('arquivos');
        $simular = (bool) $this->option('dry-run');
        $total = new ResultadoDaImportacao;

        if ($simular) {
            $this->warn('  Modo simulacao: nada sera gravado.');
            $this->line('');
        }

        foreach ($arquivos as $arquivo) {
            if (! is_file($arquivo)) {
                $this->error("Arquivo nao encontrado: {$arquivo}");

                return self::FAILURE;
            }

            $this->line("  Lendo <options=bold>{$arquivo}</>...");

            try {
                $total->somar($this->importador->importar($arquivo, $congregacao, $simular));
            } catch (PlanilhaIlegivel $erro) {
                $this->error($erro->getMessage());

                return self::FAILURE;
            }
        }

        $this->relatorio($total, $congregacao);

        return self::SUCCESS;
    }

    private function congregacao(): ?Congregacao
    {
        $id = $this->option('congregacao');

        if ($id !== null) {
            $congregacao = Congregacao::find((int) $id);

            if ($congregacao === null) {
                $this->error("Congregacao #{$id} nao encontrada.");
            }

            return $congregacao;
        }

        $sede = Congregacao::sede();

        if ($sede === null) {
            $this->error('Nao existe congregacao sede. Rode o CongregacaoSeeder ou passe --congregacao=.');
        }

        return $sede;
    }

    private function relatorio(ResultadoDaImportacao $resultado, Congregacao $congregacao): void
    {
        $this->line('');
        $this->line("  Congregacao de destino: <options=bold>{$congregacao->nome}</>");
        $this->line('');

        $this->table(
            ['Lidos', 'Criados', 'Atualizados', 'Pulados', 'Rejeitados'],
            [[
                $resultado->lidos,
                $resultado->criados,
                $resultado->atualizados,
                $resultado->pulados,
                $resultado->rejeitados,
            ]],
        );

        if ($resultado->avisos === []) {
            $this->info('  Nenhum caso pendente de conferencia.');

            return;
        }

        $this->line('');
        $this->warn('  '.count($resultado->avisos).' caso(s) precisam de conferencia:');
        $this->line('');

        $this->table(
            ['Linha', 'Nome', 'Motivo'],
            array_map(
                static fn (array $aviso): array => [$aviso['linha'], $aviso['nome'], $aviso['motivo']],
                $resultado->avisos,
            ),
        );
    }
}
```

- [ ] **Step 7: Rodar os testes**

```bash
"$PHP" artisan test --filter=ImportacaoTest
```

Esperado: PASS, 14 testes.

- [ ] **Step 8: Simular contra as planilhas reais**

```bash
"$PHP" artisan ibpaz:importar-fichas storage/app/private/ficha-1.xls storage/app/private/ficha-2.xls --dry-run
```

Esperado: **Lidos 740, Criados 740, Rejeitados 2** (as duas pessoas sem CPF), e avisos incluindo a data inválida de Lauana Wobeto e os 3 telefones curtos. Se `Rejeitados` vier maior que 2, algum CPF válido está sendo recusado — investigar antes de gravar.

> O relatório imprime nomes. É console local do desenvolvedor, não log de aplicação: **não colar essa saída em nota do Obsidian, issue ou commit.**

- [ ] **Step 9: Rodar a suíte completa e commitar**

```bash
composer test
git add app/Support/ResultadoDaImportacao.php app/Services app/Console/Commands/ImportarFichas.php tests
git commit -m "feat(importacao): comando ibpaz:importar-fichas com relatorio e dry-run"
```

---

## Task 8: Permissões e o serviço `AprovarPreCadastro`

**Files:**
- Create: `app/Services/AprovarPreCadastro.php`, `app/Support/ResultadoDoLote.php`
- Modify: `app/Support/Permissoes.php`, `app/Services/ArquivoDoSistema.php`
- Test: `tests/Feature/PreCadastros/AprovacaoTest.php`

**Interfaces:**
- Consumes: `PreCadastro` e `camposDaProposta()` (Task 4), `ConflitoDeCpf` (Task 3), `GerenciarStatusDoMembro::registrarEntrada()` (já existe).
- Produces:
  - `Permissoes::MODULOS` passa a incluir `'pre-cadastros'`; secretaria recebe o módulo completo.
  - `ArquivoDoSistema::mover(?string $origem, string $discoOrigem, string $pastaDestino): ?string`.
  - `AprovarPreCadastro::aprovar(PreCadastro, User, array $ajustes = []): Membro`
  - `AprovarPreCadastro::recusar(PreCadastro, User, string $motivo): void`
  - `AprovarPreCadastro::aprovarEmLote(iterable $propostas, User): ResultadoDoLote`
  - `ResultadoDoLote` com `int $aprovados`, `list<array{id: int, nome: string, motivo: string}> $conflitos`.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/PreCadastros/AprovacaoTest.php`:

```php
<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\CargoEclesiastico;
use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\MembroHistoricoStatus;
use App\Models\PreCadastro;
use App\Services\AprovarPreCadastro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class AprovacaoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    private function servico(): AprovarPreCadastro
    {
        return app(AprovarPreCadastro::class);
    }

    public function test_secretaria_tem_o_modulo_completo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        foreach (Permissoes::ACOES as $acao) {
            $this->assertTrue(
                $secretaria->can("pre-cadastros.{$acao}"),
                "Secretaria deveria poder pre-cadastros.{$acao}",
            );
        }
    }

    public function test_lider_de_departamento_nao_ve_o_modulo(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->assertFalse($lider->can('pre-cadastros.visualizar'));
    }

    public function test_aprovar_proposta_nova_cria_o_membro(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'cargo' => CargoEclesiastico::Cooperador,
            'cidade' => 'Cuiabá',
        ]);

        $membro = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame('Laíze Santos', $membro->nome);
        $this->assertSame('00474330192', $membro->cpf);
        $this->assertSame(CargoEclesiastico::Cooperador, $membro->cargo);
        $this->assertSame('Cuiabá', $membro->cidade);
        $this->assertSame(StatusMembro::Ativo, $membro->status);
        $this->assertSame(FormaEntrada::CadastroInicial, $membro->forma_entrada);
        $this->assertSame($sede->id, $membro->congregacao_id);
    }

    public function test_aprovar_marca_a_proposta_e_libera_o_cpf_pendente(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $membro = $this->servico()->aprovar($proposta, $admin);
        $proposta->refresh();

        $this->assertSame(StatusPreCadastro::Aprovado, $proposta->status);
        $this->assertSame($admin->id, $proposta->revisado_por);
        $this->assertNotNull($proposta->revisado_em);
        $this->assertNull($proposta->cpf_pendente);
        // A proposta passa a apontar para a ficha que ela virou.
        $this->assertSame($membro->id, $proposta->membro_id);
    }

    public function test_aprovar_registra_a_entrada_no_historico(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $membro = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame(1, MembroHistoricoStatus::where('membro_id', $membro->id)->count());
    }

    public function test_aprovar_copia_os_filhos(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);
        $proposta->filhos()->create(['nome' => 'Joana', 'data_nascimento' => '2015-03-02']);

        $membro = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame(1, $membro->filhos()->count());
        $this->assertSame('Joana', $membro->filhos()->first()?->nome);
    }

    public function test_aprovar_proposta_de_atualizacao_altera_a_ficha_existente(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'celular' => '65999999999',
        ]);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos Oliveira',
            'celular' => '65988887777',
        ]);

        $aprovado = $this->servico()->aprovar($proposta, $admin);

        $this->assertSame($membro->id, $aprovado->id);
        $this->assertSame('Laíze Santos Oliveira', $aprovado->nome);
        $this->assertSame('65988887777', $aprovado->celular);
        // Nao nasce ficha nova.
        $this->assertSame(1, Membro::count());
    }

    public function test_aprovar_com_ajustes_do_revisor(): void
    {
        // O revisor completa o que a planilha nao trazia — sexo, por exemplo.
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192', 'sexo' => null]);

        $membro = $this->servico()->aprovar($proposta, $admin, ['sexo' => 'F']);

        $this->assertSame('F', $membro->sexo?->value);
    }

    public function test_aprovar_com_cpf_ja_usado_por_outro_membro_e_recusado(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192', 'nome' => 'Outra Pessoa']);

        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->expectException(ConflitoDeCpf::class);

        $this->servico()->aprovar($proposta, $admin);
    }

    public function test_conflito_de_cpf_nao_deixa_ficha_pela_metade(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        try {
            $this->servico()->aprovar($proposta, $admin);
        } catch (ConflitoDeCpf) {
            // esperado
        }

        $this->assertSame(1, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    public function test_recusar_guarda_o_motivo_e_libera_o_cpf(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->servico()->recusar($proposta, $admin, 'Ficha duplicada, já cadastrada em 2019.');
        $proposta->refresh();

        $this->assertSame(StatusPreCadastro::Recusado, $proposta->status);
        $this->assertSame('Ficha duplicada, já cadastrada em 2019.', $proposta->motivo_recusa);
        $this->assertNull($proposta->cpf_pendente);
        $this->assertSame(0, Membro::count());
    }

    public function test_lote_aprova_todas_e_reporta_as_que_conflitam(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $sede = Congregacao::factory()->sede()->create();

        $boa = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        $conflitante = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'cpf' => '06361063909',
            'nome' => 'Marici Raquel',
        ]);
        Membro::factory()->for($sede)->create(['cpf' => '06361063909']);

        $resultado = $this->servico()->aprovarEmLote([$boa, $conflitante], $admin);

        $this->assertSame(1, $resultado->aprovados);
        $this->assertCount(1, $resultado->conflitos);
        $this->assertSame('Marici Raquel', $resultado->conflitos[0]['nome']);
        // A que conflitou continua na fila, nao some.
        $this->assertSame(StatusPreCadastro::Pendente, $conflitante->fresh()?->status);
    }

    public function test_lote_ignora_propostas_ja_resolvidas(): void
    {
        $admin = $this->usuarioComPapel(Permissoes::PAPEL_ADMINISTRADOR);
        $resolvida = PreCadastro::factory()
            ->comStatus(StatusPreCadastro::Recusado)
            ->create(['cpf' => '00474330192']);

        $resultado = $this->servico()->aprovarEmLote([$resolvida], $admin);

        $this->assertSame(0, $resultado->aprovados);
        $this->assertSame(0, Membro::count());
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=AprovacaoTest
```

Esperado: FAIL — permissão `pre-cadastros.*` não existe e `AprovarPreCadastro` não existe.

- [ ] **Step 3: Registrar o módulo em `Permissoes`**

Em `app/Support/Permissoes.php`, na constante `MODULOS`, inserir `'pre-cadastros'` **logo após** `'membros'` (a ordem define a ordem da navegação):

```php
    public const MODULOS = [
        'usuarios',
        'congregacoes',
        'membros',
        'pre-cadastros',
        'batismo',
        'transferencias',
        'departamentos',
        'manutencao',
        'cozinha',
        'calendario',
        'eventos',
        'relatorios',
    ];
```

e em `porPapel()`, acrescentar o módulo à lista da secretaria:

```php
        // Secretaria: CRUD completo do que e trabalho de secretaria; o resto so leitura.
        // Pre-cadastro entra aqui porque aprovar ficha nova e, literalmente, o
        // trabalho dela — o Administrador aprova tambem, por herdar tudo.
        $modulosSecretaria = ['membros', 'pre-cadastros', 'batismo', 'transferencias', 'calendario', 'eventos'];
```

O `lider-departamento` não muda: a lista dele é explícita e não inclui o módulo. Pastor e administrador recebem por herança (`$todas` e `array_diff($todas, ['usuarios.deletar'])`).

- [ ] **Step 4: Acrescentar `mover()` ao `ArquivoDoSistema`**

A foto do pré-cadastro nasce no **disco privado** e, na aprovação, precisa ir para o destino das fotos de membro — que em produção é o S3. É uma travessia de discos, então não dá para usar `rename`.

Em `app/Services/ArquivoDoSistema.php`:

```php
    /**
     * Traz um arquivo de outro disco para o destino padrao do sistema.
     *
     * A foto de um pre-cadastro nasce no disco privado, onde so a tela de
     * aprovacao alcanca. Aprovada a ficha, ela passa a ser foto de membro e
     * muda de casa — em producao isso e local -> S3, entao a copia e por
     * conteudo, nao por `rename`.
     *
     * Devolve o caminho novo, ou null se a origem nao existir. O original so e
     * apagado depois da copia dar certo.
     */
    public function mover(?string $origem, string $discoOrigem, string $pastaDestino): ?string
    {
        if ($origem === null || $origem === '') {
            return null;
        }

        $disco = Storage::disk($discoOrigem);

        if (! $disco->exists($origem)) {
            return null;
        }

        $conteudo = $disco->get($origem);

        if ($conteudo === null) {
            return null;
        }

        $destino = $this->prefixo($pastaDestino).'/'.Str::random(40).'.'.pathinfo($origem, PATHINFO_EXTENSION);

        if (! Storage::disk($this->disco())->put($destino, $conteudo)) {
            return null;
        }

        $disco->delete($origem);

        return $destino;
    }
```

Importar `use Illuminate\Support\Str;`.

- [ ] **Step 5: Criar `app/Support/ResultadoDoLote.php`**

```php
<?php

namespace App\Support;

/**
 * O que aconteceu numa aprovacao em lote.
 *
 * Os conflitos sao **reportados**, nunca silenciados: aprovar 48 de 50 e dizer
 * "50 aprovados" e como perder duas fichas sem avisar ninguem.
 */
class ResultadoDoLote
{
    public int $aprovados = 0;

    /** @var list<array{id: int, nome: string, motivo: string}> */
    public array $conflitos = [];

    public function conflito(int $id, string $nome, string $motivo): void
    {
        $this->conflitos[] = ['id' => $id, 'nome' => $nome, 'motivo' => $motivo];
    }
}
```

- [ ] **Step 6: Criar `app/Services/AprovarPreCadastro.php`**

```php
<?php

namespace App\Services;

use App\Enums\FormaEntrada;
use App\Enums\StatusMembro;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Models\User;
use App\Support\ResultadoDoLote;
use Illuminate\Support\Facades\DB;

/**
 * Promove uma proposta de ficha a ficha de verdade.
 *
 * Dois caminhos, uma transacao:
 *
 * - proposta **nova** (`membro_id` nulo) -> nasce um `Membro`
 * - proposta de **atualizacao** -> os campos entram na ficha que ja existe
 *
 * A checagem anti-duplicata acontece **aqui**, e nao so na importacao: entre o
 * envio da proposta e a aprovacao pode ter nascido uma ficha com o mesmo CPF —
 * pelo cadastro interno, por outra aprovacao, pelo batismo. Sem essa checagem
 * o `save()` estouraria no indice unico com um erro de banco cru, no meio de
 * um lote.
 */
class AprovarPreCadastro
{
    /** Disco onde a foto do pre-cadastro fica ate ser aprovada. */
    public const DISCO_PRIVADO = 'local';

    public function __construct(
        private readonly ArquivoDoSistema $arquivos,
        private readonly GerenciarStatusDoMembro $status,
    ) {}

    /**
     * @param  array<string, mixed>  $ajustes  Correcoes do revisor na hora de aprovar
     *
     * @throws ConflitoDeCpf
     */
    public function aprovar(PreCadastro $proposta, User $revisor, array $ajustes = []): Membro
    {
        return DB::transaction(function () use ($proposta, $revisor, $ajustes): Membro {
            $membro = $proposta->membro_id === null
                ? $this->criar($proposta, $ajustes)
                : $this->atualizar($proposta, $ajustes);

            $foto = $this->arquivos->mover($proposta->foto, self::DISCO_PRIVADO, 'membros');

            if ($foto !== null) {
                $this->arquivos->apagar($membro->foto);
                $membro->foto = $foto;
                $membro->save();
            }

            $this->sincronizarFilhos($proposta, $membro);

            $proposta->membro_id = $membro->getKey();
            $proposta->foto = null;
            $proposta->status = StatusPreCadastro::Aprovado;
            $proposta->revisado_por = $revisor->getKey();
            $proposta->revisado_em = now();
            $proposta->save();

            return $membro;
        });
    }

    public function recusar(PreCadastro $proposta, User $revisor, string $motivo): void
    {
        $proposta->status = StatusPreCadastro::Recusado;
        $proposta->motivo_recusa = $motivo;
        $proposta->revisado_por = $revisor->getKey();
        $proposta->revisado_em = now();
        $proposta->save();
    }

    /**
     * @param  iterable<PreCadastro>  $propostas
     */
    public function aprovarEmLote(iterable $propostas, User $revisor): ResultadoDoLote
    {
        $resultado = new ResultadoDoLote;

        foreach ($propostas as $proposta) {
            // Uma proposta ja resolvida entre a montagem da tela e o clique nao
            // e erro — e so uma tela desatualizada. Passa batido.
            if ($proposta->status !== StatusPreCadastro::Pendente) {
                continue;
            }

            try {
                $this->aprovar($proposta, $revisor);
                $resultado->aprovados++;
            } catch (ConflitoDeCpf $conflito) {
                $resultado->conflito($proposta->getKey(), $proposta->nome, $conflito->getMessage());
            }
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $ajustes
     *
     * @throws ConflitoDeCpf
     */
    private function criar(PreCadastro $proposta, array $ajustes): Membro
    {
        $this->garantirCpfLivre($proposta, membroExcluido: null);

        $membro = new Membro($this->campos($proposta, $ajustes));
        $membro->congregacao_id = $proposta->congregacao_id;
        $membro->status = StatusMembro::Ativo;
        $membro->forma_entrada = FormaEntrada::CadastroInicial;
        $membro->save();

        $this->status->registrarEntrada($membro);

        return $membro;
    }

    /**
     * @param  array<string, mixed>  $ajustes
     *
     * @throws ConflitoDeCpf
     */
    private function atualizar(PreCadastro $proposta, array $ajustes): Membro
    {
        /** @var Membro $membro */
        $membro = Membro::query()->findOrFail($proposta->membro_id);

        $this->garantirCpfLivre($proposta, membroExcluido: $membro->getKey());

        // O activity log do Spatie ja registra o diff campo a campo — nao
        // precisa de historico proprio para a atualizacao.
        $membro->fill($this->campos($proposta, $ajustes));
        $membro->save();

        return $membro;
    }

    /**
     * Os valores da proposta, com os ajustes do revisor por cima.
     *
     * Campo nulo na proposta nao apaga o que a ficha ja tem: quem atualiza o
     * endereco pelo link publico e deixa a profissao em branco nao esta pedindo
     * para apagar a profissao.
     *
     * @param  array<string, mixed>  $ajustes
     * @return array<string, mixed>
     */
    private function campos(PreCadastro $proposta, array $ajustes): array
    {
        $campos = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $valor = $proposta->{$campo};

            if ($valor !== null) {
                $campos[$campo] = $valor;
            }
        }

        return [...$campos, ...$ajustes];
    }

    /**
     * @throws ConflitoDeCpf
     */
    private function garantirCpfLivre(PreCadastro $proposta, ?int $membroExcluido): void
    {
        if ($proposta->cpf === null) {
            return;
        }

        $existente = Membro::withTrashed()
            ->where('cpf', $proposta->cpf)
            ->when($membroExcluido !== null, fn ($consulta) => $consulta->whereKeyNot($membroExcluido))
            ->first();

        if ($existente !== null) {
            throw new ConflitoDeCpf($proposta->cpf, $existente->getKey(), $existente->nome);
        }
    }

    private function sincronizarFilhos(PreCadastro $proposta, Membro $membro): void
    {
        foreach ($proposta->filhos as $filho) {
            // `firstOrCreate` porque aprovar uma atualizacao de quem ja tinha
            // filhos cadastrados nao pode duplicar a lista.
            $membro->filhos()->firstOrCreate(
                ['nome' => $filho->nome],
                ['data_nascimento' => $filho->data_nascimento],
            );
        }
    }
}
```

- [ ] **Step 7: Rodar os testes**

```bash
"$PHP" artisan test --filter=AprovacaoTest
```

Esperado: PASS, 13 testes.

- [ ] **Step 8: Rodar a suíte completa**

```bash
composer test
```

**Atenção:** acrescentar módulo em `Permissoes::MODULOS` muda o total de permissões. Se algum teste existente conta permissões, ajustar — o número mudou de propósito.

- [ ] **Step 9: Commit**

```bash
git add app/Support/Permissoes.php app/Support/ResultadoDoLote.php app/Services tests/Feature/PreCadastros/AprovacaoTest.php
git commit -m "feat(pre-cadastro): permissoes do modulo e servico de aprovacao"
```

---

## Task 9: Rotas, controller e requests da fila

**Files:**
- Create: `app/Http/Controllers/PreCadastroController.php`, `app/Http/Requests/AprovarPreCadastroRequest.php`, `app/Http/Requests/RecusarPreCadastroRequest.php`, `app/Http/Requests/AprovarEmLoteRequest.php`
- Modify: `routes/ibpaz.php`
- Test: `tests/Feature/PreCadastros/FilaHttpTest.php`

**Interfaces:**
- Consumes: `AprovarPreCadastro` (Task 8), `PreCadastro` (Task 4), enums (Task 1).
- Produces: rotas nomeadas `pre-cadastros.{index,show,aprovar,recusar,lote}`; páginas Inertia `PreCadastros/Index` e `PreCadastros/Show` com as props descritas nas Tasks 10 e 11.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/PreCadastros/FilaHttpTest.php`:

```php
<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class FilaHttpTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    public function test_visitante_e_mandado_para_o_login(): void
    {
        $this->get(route('pre-cadastros.index'))->assertRedirect(route('login'));
    }

    public function test_lider_de_departamento_recebe_403(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);

        $this->actingAs($lider)->get(route('pre-cadastros.index'))->assertForbidden();
    }

    public function test_secretaria_ve_a_fila(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create(['nome' => 'Laíze Santos']);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('PreCadastros/Index')
                ->has('propostas.data', 1)
                ->where('propostas.data.0.nome', 'Laíze Santos')
                ->has('estatisticas')
                ->has('opcoes.status')
                ->has('opcoes.origens')
            );
    }

    public function test_filtro_por_origem(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->daImportacao('ficha-1.xls#5')->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create();

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index', ['origem' => OrigemPreCadastro::Importacao->value]))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->has('propostas.data', 1));
    }

    public function test_busca_por_cpf_ignora_a_mascara(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index', ['busca' => '004.743.301-92']))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->has('propostas.data', 1));
    }

    public function test_detalhe_de_proposta_de_atualizacao_traz_o_comparativo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $membro = Membro::factory()->for($sede)->create([
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'celular' => '65999999999',
        ]);
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create([
            'membro_id' => $membro->id,
            'cpf' => '00474330192',
            'nome' => 'Laíze Santos',
            'celular' => '65988887777',
        ]);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.show', $proposta))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->component('PreCadastros/Show')
                ->where('proposta.eh_atualizacao', true)
                // So o que mudou entra no comparativo — nome igual fica de fora.
                ->has('comparativo', 1)
                ->where('comparativo.0.campo', 'celular')
                ->where('comparativo.0.atual', '65999999999')
                ->where('comparativo.0.proposto', '65988887777')
            );
    }

    public function test_aprovar_cria_o_membro_e_avisa(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'success');

        $this->assertSame(1, Membro::count());
    }

    public function test_aprovar_com_cpf_conflitante_volta_com_erro_e_nao_cria(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        Membro::factory()->for($sede)->create(['cpf' => '00474330192']);
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertRedirect()
            ->assertSessionHasErrors(['cpf']);

        $this->assertSame(1, Membro::count());
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->fresh()?->status);
    }

    public function test_recusar_exige_motivo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.recusar', $proposta), [])
            ->assertSessionHasErrors(['motivo_recusa']);
    }

    public function test_aprovar_proposta_ja_resolvida_devolve_404(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()
            ->comStatus(StatusPreCadastro::Aprovado)
            ->create(['cpf' => '00474330192']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.aprovar', $proposta))
            ->assertNotFound();
    }

    public function test_lote_aprova_os_selecionados(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();
        $a = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '00474330192']);
        $b = PreCadastro::factory()->for($sede, 'congregacao')->create(['cpf' => '06361063909']);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => [$a->id, $b->id]])
            ->assertRedirect();

        $this->assertSame(2, Membro::count());
    }

    public function test_lote_exige_pelo_menos_um_id(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);

        $this->actingAs($secretaria)
            ->post(route('pre-cadastros.lote'), ['ids' => []])
            ->assertSessionHasErrors(['ids']);
    }

    public function test_usuario_preso_a_uma_congregacao_nao_ve_a_fila_das_outras(): void
    {
        // Mesmo recorte do modulo de Membros: quem esta preso a uma
        // congregacao nunca ve as demais, nem passando id na querystring.
        $sede = Congregacao::factory()->sede()->create();
        $filial = Congregacao::factory()->create();
        // `veTodasCongregacoes()` (User.php:109) devolve true quando
        // `congregacao_id` e null OU o papel e administrador/pastor. Uma
        // secretaria presa a sede cai no ramo restrito.
        $secretaria = $this->usuarioComPapel(
            Permissoes::PAPEL_SECRETARIA,
            ['congregacao_id' => $sede->id],
        );

        PreCadastro::factory()->for($filial, 'congregacao')->create();

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.index'))
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina->has('propostas.data', 0));
    }
}
```

> **Nota sobre os demais testes deste arquivo:** `usuarioComPapel()` cria o usuário pela `UserFactory`. Se a factory deixar `congregacao_id` nulo, a secretaria dos outros testes enxerga todas as congregações — que é o que eles assumem. Conferir a `UserFactory` antes de rodar; se ela preencher `congregacao_id`, passar `['congregacao_id' => null]` nos testes que precisam de visão ampla.

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=FilaHttpTest
```

Esperado: FAIL — rota `pre-cadastros.index` não existe.

- [ ] **Step 3: Criar os Form Requests**

`app/Http/Requests/AprovarPreCadastroRequest.php`:

```php
<?php

namespace App\Http\Requests;

use App\Enums\Sexo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajustes que o revisor faz na hora de aprovar.
 *
 * Nao e a ficha inteira: e o punhado de campos que a proposta costuma nao
 * trazer. Quem precisa corrigir mais do que isso aprova e edita a ficha
 * depois, no modulo de Membros, que ja tem o formulario completo.
 */
class AprovarPreCadastroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pre-cadastros.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
            'congregacao_id' => ['nullable', 'integer', 'exists:congregacoes,id'],
        ];
    }

    /**
     * Só os campos efetivamente informados viram ajuste.
     *
     * Sem isto, um `sexo` ausente no formulario chegaria como null e
     * sobrescreveria o que a proposta trazia.
     *
     * @return array<string, mixed>
     */
    public function ajustes(): array
    {
        return array_filter(
            $this->safe()->only(['sexo', 'congregacao_id']),
            static fn (mixed $valor): bool => $valor !== null && $valor !== '',
        );
    }
}
```

`app/Http/Requests/RecusarPreCadastroRequest.php`:

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Recusa de proposta — o motivo e obrigatorio.
 *
 * Recusa sem motivo vira mistério na fila daqui a seis meses, quando alguem
 * perguntar por que a ficha de fulano nunca entrou.
 */
class RecusarPreCadastroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pre-cadastros.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo_recusa' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['motivo_recusa' => 'motivo da recusa'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo_recusa.required' => 'Informe por que a ficha está sendo recusada.',
        ];
    }
}
```

`app/Http/Requests/AprovarEmLoteRequest.php`:

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Aprovacao em lote — a migracao das 740 fichas depende disto.
 *
 * O teto de 200 por chamada existe para a transacao nao virar um bloqueio
 * longo demais no banco: a tela pagina de 50 em 50 de qualquer forma.
 */
class AprovarEmLoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pre-cadastros.editar') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'exists:pre_cadastros,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Selecione pelo menos uma ficha para aprovar.',
            'ids.max' => 'Aprove no máximo 200 fichas por vez.',
        ];
    }
}
```

- [ ] **Step 4: Criar o controller**

`app/Http/Controllers/PreCadastroController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\OrigemPreCadastro;
use App\Enums\Sexo;
use App\Enums\StatusPreCadastro;
use App\Exceptions\ConflitoDeCpf;
use App\Http\Requests\AprovarEmLoteRequest;
use App\Http\Requests\AprovarPreCadastroRequest;
use App\Http\Requests\RecusarPreCadastroRequest;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Services\AprovarPreCadastro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PreCadastroController extends Controller
{
    public function __construct(private readonly AprovarPreCadastro $aprovacao) {}

    public function index(Request $request): Response
    {
        $filtros = [
            'busca' => trim((string) $request->query('busca', '')),
            'origem' => (string) $request->query('origem', ''),
            'status' => (string) $request->query('status', StatusPreCadastro::Pendente->value),
            'congregacao_id' => (string) $request->query('congregacao_id', ''),
        ];

        $propostas = $this->consulta($request, $filtros)
            ->with(['congregacao:id,nome', 'membro:id,nome'])
            ->latest('created_at')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (PreCadastro $proposta): array => [
                'id' => $proposta->id,
                'nome' => $proposta->nome,
                'cpf' => $proposta->cpf,
                'celular' => $proposta->celular,
                'email' => $proposta->email,
                'idade' => $proposta->data_nascimento?->age,
                'congregacao_nome' => $proposta->congregacao?->nome,
                'origem_rotulo' => $proposta->origem->rotulo(),
                'origem_tom' => $proposta->origem->tom(),
                'status' => $proposta->status->value,
                'status_rotulo' => $proposta->status->rotulo(),
                'status_tom' => $proposta->status->tom(),
                'eh_atualizacao' => $proposta->ehAtualizacao(),
                'membro_nome' => $proposta->membro?->nome,
                'criado_em' => $proposta->created_at?->format('d/m/Y'),
            ]);

        return inertia('PreCadastros/Index', [
            'propostas' => $propostas,
            'filtros' => $filtros,
            'congregacoes' => $this->congregacoesParaSelect($request),
            'opcoes' => [
                'status' => StatusPreCadastro::paraSelect(),
                'origens' => OrigemPreCadastro::paraSelect(),
            ],
            'estatisticas' => [
                'pendentes' => $this->consultaBase($request)->pendentes()->count(),
                'aprovados' => $this->consultaBase($request)->where('status', StatusPreCadastro::Aprovado)->count(),
                'recusados' => $this->consultaBase($request)->where('status', StatusPreCadastro::Recusado)->count(),
            ],
        ]);
    }

    public function show(Request $request, PreCadastro $preCadastro): Response
    {
        $this->garantirAcesso($request, $preCadastro);

        $preCadastro->load(['congregacao:id,nome', 'membro', 'filhos', 'revisadoPor:id,name']);

        return inertia('PreCadastros/Show', [
            'proposta' => $this->paraTela($preCadastro),
            'comparativo' => $this->comparativo($preCadastro),
            'opcoes' => ['sexos' => Sexo::paraSelect()],
        ]);
    }

    public function aprovar(AprovarPreCadastroRequest $request, PreCadastro $preCadastro): RedirectResponse
    {
        $this->garantirAcesso($request, $preCadastro);
        $this->garantirPendente($preCadastro);

        try {
            $membro = $this->aprovacao->aprovar($preCadastro, $request->user(), $request->ajustes());
        } catch (ConflitoDeCpf $conflito) {
            return back()->withErrors(['cpf' => $conflito->getMessage()]);
        }

        return redirect()
            ->route('membros.show', $membro)
            ->with('toast', ['type' => 'success', 'message' => 'Ficha aprovada e membro cadastrado.']);
    }

    public function recusar(RecusarPreCadastroRequest $request, PreCadastro $preCadastro): RedirectResponse
    {
        $this->garantirAcesso($request, $preCadastro);
        $this->garantirPendente($preCadastro);

        $this->aprovacao->recusar(
            $preCadastro,
            $request->user(),
            (string) $request->validated('motivo_recusa'),
        );

        return redirect()
            ->route('pre-cadastros.index')
            ->with('toast', ['type' => 'success', 'message' => 'Ficha recusada.']);
    }

    public function lote(AprovarEmLoteRequest $request): RedirectResponse
    {
        /** @var list<int> $ids */
        $ids = $request->validated('ids');

        $propostas = $this->consultaBase($request)
            ->pendentes()
            ->whereKey($ids)
            ->with('filhos')
            ->get();

        $resultado = $this->aprovacao->aprovarEmLote($propostas, $request->user());

        // Conflito nunca some em silencio: aprovar 48 de 50 e dizer "50
        // aprovados" e perder duas fichas sem avisar ninguem.
        if ($resultado->conflitos !== []) {
            return back()
                ->with('toast', [
                    'type' => 'warning',
                    'message' => "{$resultado->aprovados} ficha(s) aprovada(s). "
                        .count($resultado->conflitos).' ficaram na fila por conflito de CPF.',
                ])
                ->with('conflitos', $resultado->conflitos);
        }

        return back()->with('toast', [
            'type' => 'success',
            'message' => "{$resultado->aprovados} ficha(s) aprovada(s).",
        ]);
    }

    /**
     * Recorte por congregacao, igual ao do modulo de Membros.
     *
     * @return Builder<PreCadastro>
     */
    private function consultaBase(Request $request): Builder
    {
        $usuario = $request->user();
        $consulta = PreCadastro::query();

        if ($usuario !== null && ! $usuario->veTodasCongregacoes()) {
            $consulta->where('congregacao_id', $usuario->congregacao_id);
        }

        return $consulta;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<PreCadastro>
     */
    private function consulta(Request $request, array $filtros): Builder
    {
        return $this->consultaBase($request)
            ->when($filtros['status'] !== '', fn (Builder $q) => $q->where('status', $filtros['status']))
            ->when($filtros['origem'] !== '', fn (Builder $q) => $q->where('origem', $filtros['origem']))
            ->when(
                $filtros['congregacao_id'] !== '' && $request->user()?->veTodasCongregacoes(),
                fn (Builder $q) => $q->where('congregacao_id', (int) $filtros['congregacao_id']),
            )
            ->when($filtros['busca'] !== '', function (Builder $consulta) use ($filtros): void {
                $termo = '%'.$filtros['busca'].'%';
                // O CPF e guardado so com digitos; buscar por "004.743.301-92"
                // sem limpar a mascara nunca acharia nada.
                $digitos = preg_replace('/\D/', '', $filtros['busca']) ?? '';

                $consulta->where(function (Builder $q) use ($termo, $digitos): void {
                    $q->where('nome', 'like', $termo)->orWhere('email', 'like', $termo);

                    if ($digitos !== '') {
                        $q->orWhere('cpf', 'like', "%{$digitos}%")
                            ->orWhere('celular', 'like', "%{$digitos}%");
                    }
                });
            });
    }

    /**
     * Só o que mudou.
     *
     * Mostrar os 40 campos lado a lado obrigaria o revisor a caçar a diferenca
     * com o olho — que e exatamente o trabalho que a tela deveria poupar.
     *
     * @return list<array{campo: string, rotulo: string, atual: string|null, proposto: string|null}>
     */
    private function comparativo(PreCadastro $proposta): array
    {
        $membro = $proposta->membro;

        if ($membro === null) {
            return [];
        }

        $linhas = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $proposto = $proposta->{$campo};

            if ($proposto === null) {
                continue;
            }

            $atual = $membro->{$campo};

            if ($this->comoTexto($atual) === $this->comoTexto($proposto)) {
                continue;
            }

            $linhas[] = [
                'campo' => $campo,
                'rotulo' => str_replace('_', ' ', $campo),
                'atual' => $this->comoTexto($atual),
                'proposto' => $this->comoTexto($proposto),
            ];
        }

        return $linhas;
    }

    private function comoTexto(mixed $valor): ?string
    {
        return match (true) {
            $valor === null => null,
            $valor instanceof \BackedEnum => (string) $valor->value,
            $valor instanceof \DateTimeInterface => $valor->format('Y-m-d'),
            is_bool($valor) => $valor ? '1' : '0',
            default => (string) $valor,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function paraTela(PreCadastro $proposta): array
    {
        $ficha = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $ficha[$campo] = $this->comoTexto($proposta->{$campo});
        }

        return [
            ...$ficha,
            'id' => $proposta->id,
            'status' => $proposta->status->value,
            'status_rotulo' => $proposta->status->rotulo(),
            'status_tom' => $proposta->status->tom(),
            'origem_rotulo' => $proposta->origem->rotulo(),
            'origem_referencia' => $proposta->origem_referencia,
            'congregacao_nome' => $proposta->congregacao?->nome,
            'eh_atualizacao' => $proposta->ehAtualizacao(),
            'membro_id' => $proposta->membro_id,
            'membro_nome' => $proposta->membro?->nome,
            'tem_foto' => $proposta->foto !== null,
            'motivo_recusa' => $proposta->motivo_recusa,
            'revisado_por' => $proposta->revisadoPor?->name,
            'revisado_em' => $proposta->revisado_em?->format('d/m/Y H:i'),
            'criado_em' => $proposta->created_at?->format('d/m/Y H:i'),
            'filhos' => $proposta->filhos->map(fn ($filho): array => [
                'nome' => $filho->nome,
                'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
            ])->all(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function congregacoesParaSelect(Request $request): array
    {
        return \App\Models\Congregacao::query()
            ->when(
                ! ($request->user()?->veTodasCongregacoes() ?? false),
                fn (Builder $q) => $q->whereKey($request->user()?->congregacao_id),
            )
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(fn ($c): array => ['value' => (string) $c->id, 'label' => $c->nome])
            ->all();
    }

    /**
     * Anti-IDOR: id na URL nao autoriza nada por si.
     */
    private function garantirAcesso(Request $request, PreCadastro $proposta): void
    {
        $usuario = $request->user();

        if ($usuario === null) {
            throw new NotFoundHttpException;
        }

        if (! $usuario->veTodasCongregacoes() && $proposta->congregacao_id !== $usuario->congregacao_id) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Proposta ja resolvida nao volta a ser decidida.
     *
     * Acontece de verdade: duas pessoas com a fila aberta, uma aprova, a outra
     * clica em seguida na tela desatualizada.
     */
    private function garantirPendente(PreCadastro $proposta): void
    {
        if ($proposta->status !== StatusPreCadastro::Pendente) {
            throw new NotFoundHttpException;
        }
    }
}
```

- [ ] **Step 5: Registrar as rotas**

Em `routes/ibpaz.php`, dentro do grupo `Route::middleware(['auth', 'verified', 'usuario.ativo', 'throttle:escrita'])`, **logo após** o bloco de `membros`:

```php
    // ------------------------------------------------------------ Pre-cadastro
    Route::prefix('pre-cadastros')->name('pre-cadastros.')->group(function (): void {
        Route::get('/', [PreCadastroController::class, 'index'])
            ->middleware('permission:pre-cadastros.visualizar')
            ->name('index');

        Route::get('{preCadastro}', [PreCadastroController::class, 'show'])
            ->middleware('permission:pre-cadastros.visualizar')
            ->name('show');

        Route::post('lote/aprovar', [PreCadastroController::class, 'lote'])
            ->middleware('permission:pre-cadastros.editar')
            ->name('lote');

        Route::post('{preCadastro}/aprovar', [PreCadastroController::class, 'aprovar'])
            ->middleware('permission:pre-cadastros.editar')
            ->name('aprovar');

        Route::post('{preCadastro}/recusar', [PreCadastroController::class, 'recusar'])
            ->middleware('permission:pre-cadastros.editar')
            ->name('recusar');
    });
```

> **Ordem importa:** `lote/aprovar` vem **antes** de `{preCadastro}/aprovar`. Invertido, o Laravel casaria `lote` como se fosse o parâmetro `{preCadastro}` e a rota de lote nunca seria alcançada.

Importar `use App\Http\Controllers\PreCadastroController;` no topo do arquivo.

- [ ] **Step 6: Rodar os testes**

```bash
"$PHP" artisan test --filter=FilaHttpTest
```

Esperado: PASS, 13 testes. As telas Vue ainda não existem, mas `withoutVite()` no `TestCase` faz o Inertia responder sem bundle — o teste verifica a resposta, não o componente.

- [ ] **Step 7: Rodar a suíte completa e commitar**

```bash
composer test
git add app/Http routes/ibpaz.php tests/Feature/PreCadastros/FilaHttpTest.php
git commit -m "feat(pre-cadastro): rotas, controller e requests da fila de aprovacao"
```

---

## Task 10: `CheckboxField`, máscara de CPF e a tela da fila

**Files:**
- Create: `resources/js/components/CheckboxField.vue` (cópia do alugia), `resources/js/pages/PreCadastros/Index.vue`
- Modify: `resources/js/lib/mascaras.ts`, `resources/js/components/AppSidebar.vue`
- Test: `resources/js/lib/mascaras.test.ts`

**Interfaces:**
- Consumes: props de `PreCadastros/Index` produzidas pelo `PreCadastroController::index()` (Task 9) — `propostas` (paginador com `data[]`), `filtros`, `congregacoes`, `opcoes.{status,origens}`, `estatisticas.{pendentes,aprovados,recusados}`.
- Produces: `CheckboxField` disponível para a Task 15; `formatarCpf(valor)` em `mascaras.ts`.

- [ ] **Step 1: Copiar o `CheckboxField` do alugia**

O `CLAUDE.md` de `Aplicativos/` já lista essa cópia como pendência de propagação, e as telas novas precisam de checkbox (seleção múltipla aqui, consentimento LGPD na Task 15). Regra do repositório: **nunca `<input type="checkbox">` nativo**.

```bash
cp ../alugia/resources/js/components/CheckboxField.vue resources/js/components/CheckboxField.vue
```

**Nenhuma adaptação é necessária** — conferido: o arquivo importa `Check` de `lucide-vue-next` (mesmo pacote do ibpaz), `CheckboxIndicator`/`CheckboxRoot` de `reka-ui` (presente, `^2.9.8`) e `cn` de `@/lib/utils` (existe em `resources/js/lib/utils.ts:6`). Os tokens `*-soft-foreground` que ele usa já estão no `app.css` do ibpaz.

Conferir depois da cópia:

```bash
npm run types:check
grep -c "soft-foreground" resources/css/app.css   # esperado: > 0
```

- [ ] **Step 2: Escrever o teste da máscara de CPF**

Em `resources/js/lib/mascaras.test.ts` (criar se não existir, no padrão de `PasswordInput.test.ts`):

```ts
import { describe, expect, it } from 'vitest';
import { formatarCpf } from '@/lib/mascaras';

describe('formatarCpf', () => {
    it('formata 11 dígitos', () => {
        expect(formatarCpf('00474330192')).toBe('004.743.301-92');
    });

    it('formata parcialmente enquanto a pessoa digita', () => {
        expect(formatarCpf('004')).toBe('004');
        expect(formatarCpf('004743')).toBe('004.743');
        expect(formatarCpf('00474330')).toBe('004.743.301'.slice(0, 11));
    });

    it('ignora o que não for dígito e não passa de 11', () => {
        expect(formatarCpf('004.743.301-92')).toBe('004.743.301-92');
        expect(formatarCpf('004743301923456')).toBe('004.743.301-92');
    });

    it('devolve vazio para nulo', () => {
        expect(formatarCpf(null)).toBe('');
        expect(formatarCpf(undefined)).toBe('');
    });
});
```

Rodar `npm run test` (vitest) — esperado FAIL, `formatarCpf` não existe.

- [ ] **Step 3: Acrescentar `formatarCpf` ao `mascaras.ts`**

Em `resources/js/lib/mascaras.ts`, junto de `formatarTelefone` e `formatarCep`:

```ts
/**
 * CPF mascarado, formatando parcialmente enquanto a pessoa digita.
 *
 * O corte em 11 dígitos é o que impede o campo de aceitar um "CPF" de 15
 * números — validar isso só no backend deixaria a pessoa descobrir o erro
 * depois de preencher a ficha inteira.
 */
export function formatarCpf(valor?: string | null): string {
    const digitos = somenteDigitos(valor).slice(0, 11);

    if (digitos.length <= 3) return digitos;
    if (digitos.length <= 6) return `${digitos.slice(0, 3)}.${digitos.slice(3)}`;
    if (digitos.length <= 9) return `${digitos.slice(0, 3)}.${digitos.slice(3, 6)}.${digitos.slice(6)}`;

    return `${digitos.slice(0, 3)}.${digitos.slice(3, 6)}.${digitos.slice(6, 9)}-${digitos.slice(9)}`;
}
```

Rodar `npm run test` — esperado PASS.

- [ ] **Step 4: Gerar as rotas do Wayfinder**

As rotas do frontend são geradas, não escritas à mão (`/resources/js/routes` está no `.gitignore`).

```bash
"$PHP" artisan wayfinder:generate
ls resources/js/routes/ | grep pre
```

Esperado: um diretório `pre-cadastros`. **Conferir o nome gerado** — o hífen no nome da rota pode virar `pre-cadastros` ou `preCadastros` conforme a versão do Wayfinder. Usar o que aparecer nos imports das etapas seguintes.

- [ ] **Step 5: Criar `resources/js/pages/PreCadastros/Index.vue`**

Copiar a estrutura de `resources/js/pages/Membros/Index.vue` (PageHero → StatCards → `.adm-card` com `.adm-table` → Paginacao) e trocar o conteúdo. O que muda em relação à listagem de membros é a coluna de seleção e a barra de ação em lote.

```vue
<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Clock, XCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHero from '@/components/PageHero.vue';
import StatCard from '@/components/StatCard.vue';
import StatusTag from '@/components/StatusTag.vue';
import Paginacao from '@/components/Paginacao.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import { SimpleSelect, SearchableSelect } from '@/components/ui/searchable-select';
import { useSwal } from '@/composables/useSwal';
import { formatarCpf, formatarTelefone } from '@/lib/mascaras';
import * as preCadastros from '@/routes/pre-cadastros';

interface Proposta {
    id: number;
    nome: string;
    cpf: string | null;
    celular: string | null;
    email: string | null;
    idade: number | null;
    congregacao_nome: string | null;
    origem_rotulo: string;
    origem_tom: string;
    status: string;
    status_rotulo: string;
    status_tom: string;
    eh_atualizacao: boolean;
    membro_nome: string | null;
    criado_em: string | null;
}

const props = defineProps<{
    propostas: {
        data: Proposta[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        from: number | null;
        to: number | null;
        total: number;
    };
    filtros: { busca: string; origem: string; status: string; congregacao_id: string };
    congregacoes: Array<{ value: string; label: string }>;
    opcoes: {
        status: Array<{ value: string; label: string }>;
        origens: Array<{ value: string; label: string }>;
    };
    estatisticas: { pendentes: number; aprovados: number; recusados: number };
}>();

const { confirmAction, toastError } = useSwal();

const filtros = ref({ ...props.filtros });
const selecionados = ref<number[]>([]);

/**
 * Só proposta pendente pode ser aprovada em lote — as já resolvidas aparecem
 * na lista quando o filtro de status muda, e marcar uma delas não faria nada.
 */
const selecionaveis = computed(() =>
    props.propostas.data.filter((p) => p.status === 'pendente').map((p) => p.id),
);

const todasMarcadas = computed(
    () => selecionaveis.value.length > 0 && selecionados.value.length === selecionaveis.value.length,
);

function alternarTodas(marcado: boolean) {
    selecionados.value = marcado ? [...selecionaveis.value] : [];
}

function alternar(id: number, marcado: boolean) {
    selecionados.value = marcado
        ? [...selecionados.value, id]
        : selecionados.value.filter((atual) => atual !== id);
}

// A troca de página traz outras linhas: manter a seleção antiga aprovaria
// fichas que ninguém está mais vendo.
watch(() => props.propostas.data, () => { selecionados.value = []; });

let debounce: ReturnType<typeof setTimeout> | undefined;

watch(
    filtros,
    (valores) => {
        clearTimeout(debounce);
        debounce = setTimeout(() => {
            router.get(preCadastros.index().url, valores, {
                preserveState: true,
                replace: true,
            });
        }, 300);
    },
    { deep: true },
);

const loteForm = useForm<{ ids: number[] }>({ ids: [] });

async function aprovarSelecionadas() {
    const quantas = selecionados.value.length;

    const confirmado = await confirmAction({
        title: `Aprovar ${quantas} ficha(s)?`,
        text: 'Cada uma vira um membro ativo. Fichas com CPF já cadastrado ficam na fila.',
        confirmButtonText: 'Aprovar',
    });

    if (!confirmado) return;

    loteForm.ids = [...selecionados.value];
    loteForm.post(preCadastros.lote().url, {
        preserveScroll: true,
        onSuccess: () => { selecionados.value = []; },
        onError: (erros) => toastError(Object.values(erros)[0] ?? 'Não foi possível aprovar.'),
    });
}
</script>

<template>
    <Head title="Pré-cadastros" />

    <AppLayout>
        <PageHero
            eyebrow="Secretaria"
            title="Pré-cadastros"
            description="Fichas aguardando aprovação — vindas da importação do sistema antigo e do link público."
        />

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard label="Pendentes" :value="estatisticas.pendentes" :icon="Clock" tone="warning" />
            <StatCard label="Aprovados" :value="estatisticas.aprovados" :icon="CheckCircle2" tone="success" />
            <StatCard label="Recusados" :value="estatisticas.recusados" :icon="XCircle" tone="danger" />
        </div>

        <div class="adm-card mt-6">
            <div class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                <input
                    v-model="filtros.busca"
                    class="field-input"
                    placeholder="Buscar por nome, CPF, celular ou e-mail"
                />
                <SimpleSelect
                    v-model="filtros.status"
                    :options="opcoes.status"
                    allow-empty
                    empty-label="Todos os status"
                />
                <SimpleSelect
                    v-model="filtros.origem"
                    :options="opcoes.origens"
                    allow-empty
                    empty-label="Todas as origens"
                />
                <SearchableSelect
                    v-model="filtros.congregacao_id"
                    :options="congregacoes"
                    allow-empty
                    empty-label="Todas as congregações"
                />
            </div>

            <div
                v-if="selecionados.length > 0"
                class="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3"
            >
                <span class="text-sm">{{ selecionados.length }} ficha(s) selecionada(s)</span>
                <button
                    type="button"
                    class="btn-primary"
                    :disabled="loteForm.processing"
                    @click="aprovarSelecionadas"
                >
                    Aprovar selecionadas
                </button>
            </div>

            <table class="adm-table">
                <thead>
                    <tr>
                        <th class="w-10">
                            <CheckboxField
                                :model-value="todasMarcadas"
                                label="Selecionar todas as fichas pendentes desta página"
                                hide-label
                                @update:model-value="alternarTodas"
                            />
                        </th>
                        <th>Nome</th>
                        <th>CPF</th>
                        <th>Contato</th>
                        <th>Congregação</th>
                        <th>Origem</th>
                        <th>Situação</th>
                        <th>Recebida</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="propostas.data.length === 0">
                        <td colspan="8" class="py-10 text-center text-muted-foreground">
                            Nenhuma ficha nesta situação. Quando alguém se cadastrar pelo link
                            público, ela aparece aqui.
                        </td>
                    </tr>

                    <tr
                        v-for="proposta in propostas.data"
                        :key="proposta.id"
                        class="cursor-pointer"
                        @click="router.get(preCadastros.show(proposta.id).url)"
                    >
                        <td @click.stop>
                            <CheckboxField
                                :model-value="selecionados.includes(proposta.id)"
                                :disabled="proposta.status !== 'pendente'"
                                :label="`Selecionar a ficha de ${proposta.nome}`"
                                hide-label
                                @update:model-value="(marcado: boolean) => alternar(proposta.id, marcado)"
                            />
                        </td>
                        <td>
                            <div class="font-medium">{{ proposta.nome }}</div>
                            <div v-if="proposta.eh_atualizacao" class="text-xs text-muted-foreground">
                                Atualização da ficha de {{ proposta.membro_nome }}
                            </div>
                            <div v-else-if="proposta.idade" class="text-xs text-muted-foreground">
                                {{ proposta.idade }} anos
                            </div>
                        </td>
                        <td>{{ formatarCpf(proposta.cpf) }}</td>
                        <td>
                            <div>{{ formatarTelefone(proposta.celular) }}</div>
                            <div class="text-xs text-muted-foreground">{{ proposta.email }}</div>
                        </td>
                        <td>{{ proposta.congregacao_nome }}</td>
                        <td><StatusTag :label="proposta.origem_rotulo" :tone="proposta.origem_tom" /></td>
                        <td><StatusTag :label="proposta.status_rotulo" :tone="proposta.status_tom" /></td>
                        <td>{{ proposta.criado_em }}</td>
                    </tr>
                </tbody>
            </table>

            <Paginacao
                :links="propostas.links"
                :de="propostas.from"
                :ate="propostas.to"
                :total="propostas.total"
            />
        </div>
    </AppLayout>
</template>
```

> **Conferir ao implementar:** os nomes exatos das props de `StatCard`, `StatusTag` e `PageHero`, e a classe do botão primário, copiando de `resources/js/pages/Membros/Index.vue`. O plano usa os nomes prováveis; a fonte da verdade é o componente. O mesmo vale para o `useSwal` — usar a assinatura real de `confirmAction`.

- [ ] **Step 6: Acrescentar o item na navegação**

Em `resources/js/components/AppSidebar.vue`, no grupo **Secretaria**, logo após o item de Membros:

```ts
            {
                title: 'Pré-cadastros',
                href: preCadastros.index(),
                permission: 'pre-cadastros.visualizar',
            },
```

e o import junto dos demais (ordem alfabética):

```ts
import * as preCadastros from '@/routes/pre-cadastros';
```

- [ ] **Step 7: Conferir tipos, lint e build**

```bash
npm run types:check && npm run lint:check && npm run format:check && npm run build
```

- [ ] **Step 8: Rodar a suíte e commitar**

```bash
composer test
git add resources/js/components/CheckboxField.vue resources/js/components/AppSidebar.vue resources/js/lib/mascaras.ts resources/js/lib/mascaras.test.ts resources/js/pages/PreCadastros/Index.vue
git commit -m "feat(pre-cadastro): CheckboxField, mascara de CPF e tela da fila"
```

---

## Task 11: Tela de detalhe com comparativo

**Files:**
- Create: `resources/js/pages/PreCadastros/Show.vue`
- Test: manual, mais o `FilaHttpTest` da Task 9 (que já cobre as props)

**Interfaces:**
- Consumes: props de `PreCadastroController::show()` (Task 9) — `proposta` (ficha achatada em strings + metadados), `comparativo` (lista de `{campo, rotulo, atual, proposto}`), `opcoes.sexos`.
- Produces: nada para tasks seguintes.

**A decisão de desenho que importa:** quando a proposta é atualização de uma ficha existente, a tela mostra **só os campos que mudaram**, lado a lado. Despejar os 40 campos obrigaria o revisor a caçar a diferença com o olho — que é exatamente o trabalho que a tela deveria poupar. Quando é ficha nova, mostra a ficha inteira, porque aí tudo é novidade.

- [ ] **Step 1: Criar `resources/js/pages/PreCadastros/Show.vue`**

```vue
<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHero from '@/components/PageHero.vue';
import StatusTag from '@/components/StatusTag.vue';
import Modal from '@/components/Modal.vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import { SimpleSelect } from '@/components/ui/searchable-select';
import { useSwal } from '@/composables/useSwal';
import { formatarCpf, formatarTelefone, formatarCep, formatarData } from '@/lib/mascaras';
import * as preCadastros from '@/routes/pre-cadastros';

interface LinhaComparativo {
    campo: string;
    rotulo: string;
    atual: string | null;
    proposto: string | null;
}

const props = defineProps<{
    proposta: Record<string, unknown> & {
        id: number;
        nome: string;
        cpf: string | null;
        status: string;
        status_rotulo: string;
        status_tom: string;
        origem_rotulo: string;
        origem_referencia: string | null;
        congregacao_nome: string | null;
        eh_atualizacao: boolean;
        membro_id: number | null;
        membro_nome: string | null;
        tem_foto: boolean;
        motivo_recusa: string | null;
        revisado_por: string | null;
        revisado_em: string | null;
        criado_em: string | null;
        filhos: Array<{ nome: string; data_nascimento: string | null }>;
    };
    comparativo: LinhaComparativo[];
    opcoes: { sexos: Array<{ value: string; label: string }> };
}>();

const { confirmAction } = useSwal();

const pendente = computed(() => props.proposta.status === 'pendente');
const modalRecusa = ref(false);

/**
 * A planilha antiga não trazia sexo. Se a proposta chegou sem, o revisor pode
 * completar aqui na hora de aprovar — mas não é obrigado: o campo é opcional
 * na ficha desde a migration de 2026-08-20.
 */
const aprovacao = useForm<{ sexo: string }>({ sexo: (props.proposta.sexo as string) ?? '' });
const recusa = useForm<{ motivo_recusa: string }>({ motivo_recusa: '' });

/** Campos da ficha nova, na ordem em que a ficha física pergunta. */
const CAMPOS: Array<{ campo: string; rotulo: string; formato?: 'cpf' | 'telefone' | 'cep' | 'data' }> = [
    { campo: 'nome', rotulo: 'Nome' },
    { campo: 'cpf', rotulo: 'CPF', formato: 'cpf' },
    { campo: 'sexo', rotulo: 'Sexo' },
    { campo: 'data_nascimento', rotulo: 'Nascimento', formato: 'data' },
    { campo: 'estado_civil', rotulo: 'Estado civil' },
    { campo: 'natural_de', rotulo: 'Natural de' },
    { campo: 'nome_pai', rotulo: 'Pai' },
    { campo: 'nome_mae', rotulo: 'Mãe' },
    { campo: 'endereco', rotulo: 'Endereço' },
    { campo: 'bairro', rotulo: 'Bairro' },
    { campo: 'cidade', rotulo: 'Cidade' },
    { campo: 'estado', rotulo: 'UF' },
    { campo: 'cep', rotulo: 'CEP', formato: 'cep' },
    { campo: 'celular', rotulo: 'Celular', formato: 'telefone' },
    { campo: 'telefone_residencial', rotulo: 'Telefone', formato: 'telefone' },
    { campo: 'email', rotulo: 'E-mail' },
    { campo: 'cargo', rotulo: 'Cargo' },
    { campo: 'ocupacao_principal', rotulo: 'Ocupação' },
    { campo: 'empresa', rotulo: 'Empresa' },
    { campo: 'escolaridade', rotulo: 'Escolaridade' },
    { campo: 'batismo_data', rotulo: 'Batismo', formato: 'data' },
    { campo: 'batismo_igreja', rotulo: 'Igreja do batismo' },
    { campo: 'igreja_anterior_nome', rotulo: 'Igreja anterior' },
    { campo: 'conjuge_nome', rotulo: 'Cônjuge' },
    { campo: 'data_casamento', rotulo: 'Casamento', formato: 'data' },
    { campo: 'talentos', rotulo: 'Talentos' },
    { campo: 'motivo_escolha_ibpaz', rotulo: 'Por que a IBPaz' },
];

function formatar(valor: unknown, formato?: string): string {
    const texto = valor === null || valor === undefined ? '' : String(valor);

    if (texto === '') return '—';

    switch (formato) {
        case 'cpf': return formatarCpf(texto);
        case 'telefone': return formatarTelefone(texto);
        case 'cep': return formatarCep(texto);
        case 'data': return formatarData(texto);
        default: return texto;
    }
}

const preenchidos = computed(() =>
    CAMPOS.filter(({ campo }) => {
        const valor = props.proposta[campo];
        return valor !== null && valor !== undefined && valor !== '';
    }),
);

async function aprovar() {
    const confirmado = await confirmAction({
        title: props.proposta.eh_atualizacao ? 'Aplicar a atualização?' : 'Aprovar e cadastrar?',
        text: props.proposta.eh_atualizacao
            ? `Os dados abaixo substituem os da ficha de ${props.proposta.membro_nome}.`
            : 'A pessoa passa a constar como membro ativo.',
        confirmButtonText: 'Aprovar',
    });

    if (!confirmado) return;

    aprovacao.post(preCadastros.aprovar(props.proposta.id).url);
}

function recusar() {
    recusa.post(preCadastros.recusar(props.proposta.id).url, {
        onSuccess: () => { modalRecusa.value = false; },
    });
}
</script>

<template>
    <Head :title="`Pré-cadastro — ${proposta.nome}`" />

    <AppLayout>
        <PageHero eyebrow="Pré-cadastro" :title="proposta.nome">
            <template #actions>
                <a :href="preCadastros.index().url" class="btn-ghost">
                    <ArrowLeft class="size-4" /> Voltar para a fila
                </a>
            </template>
        </PageHero>

        <div class="adm-card p-4">
            <div class="flex flex-wrap items-center gap-3">
                <StatusTag :label="proposta.status_rotulo" :tone="proposta.status_tom" />
                <span class="text-sm text-muted-foreground">
                    {{ proposta.origem_rotulo }}
                    <template v-if="proposta.origem_referencia">
                        ({{ proposta.origem_referencia }})
                    </template>
                    · {{ proposta.congregacao_nome }} · recebida em {{ proposta.criado_em }}
                </span>
            </div>

            <p v-if="proposta.motivo_recusa" class="mt-3 text-sm">
                <strong>Motivo da recusa:</strong> {{ proposta.motivo_recusa }}
            </p>
            <p v-if="proposta.revisado_por" class="mt-1 text-xs text-muted-foreground">
                Revisado por {{ proposta.revisado_por }} em {{ proposta.revisado_em }}
            </p>
        </div>

        <AlertError v-if="aprovacao.errors.cpf" class="mt-4" :message="aprovacao.errors.cpf" />

        <!-- Atualização: só o que mudou, lado a lado. -->
        <div v-if="proposta.eh_atualizacao" class="adm-card mt-6">
            <div class="p-4">
                <h2 class="adm-title">O que muda na ficha de {{ proposta.membro_nome }}</h2>
                <p class="text-sm text-muted-foreground">
                    Campos não listados continuam como estão — a proposta não apaga o que veio em branco.
                </p>
            </div>

            <table class="adm-table">
                <thead>
                    <tr><th>Campo</th><th>Hoje</th><th>Proposto</th></tr>
                </thead>
                <tbody>
                    <tr v-if="comparativo.length === 0">
                        <td colspan="3" class="py-8 text-center text-muted-foreground">
                            Nada mudou — a pessoa reenviou os mesmos dados.
                        </td>
                    </tr>
                    <tr v-for="linha in comparativo" :key="linha.campo">
                        <td class="capitalize">{{ linha.rotulo }}</td>
                        <td class="text-muted-foreground line-through">{{ linha.atual ?? '—' }}</td>
                        <td class="font-medium">{{ linha.proposto ?? '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Ficha nova: tudo é novidade. -->
        <div v-else class="adm-card mt-6 p-4">
            <h2 class="adm-title mb-4">Ficha proposta</h2>

            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="item in preenchidos" :key="item.campo">
                    <dt class="field-label">{{ item.rotulo }}</dt>
                    <dd>{{ formatar(proposta[item.campo], item.formato) }}</dd>
                </div>
            </dl>

            <div v-if="proposta.filhos.length > 0" class="mt-6">
                <h3 class="field-label">Filhos</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="(filho, i) in proposta.filhos" :key="i">
                        {{ filho.nome }}
                        <span v-if="filho.data_nascimento" class="text-muted-foreground">
                            — {{ formatarData(filho.data_nascimento) }}
                        </span>
                    </li>
                </ul>
            </div>

            <img
                v-if="proposta.tem_foto"
                :src="preCadastros.foto(proposta.id).url"
                alt="Foto enviada no pré-cadastro"
                class="mt-6 size-40 rounded-xl object-cover"
            />
        </div>

        <div v-if="pendente" class="adm-card mt-6 p-4">
            <h2 class="adm-title">Decisão</h2>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <SimpleSelect
                        v-model="aprovacao.sexo"
                        label="Sexo"
                        :options="opcoes.sexos"
                        allow-empty
                        empty-label="Não informado"
                    />
                    <p class="mt-1 text-xs text-muted-foreground">
                        As fichas importadas do sistema antigo não trazem este campo. Preencher é
                        opcional — dá para completar depois, na ficha do membro.
                    </p>
                    <InputError :message="aprovacao.errors.sexo" />
                </div>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <button type="button" class="btn-primary" :disabled="aprovacao.processing" @click="aprovar">
                    {{ proposta.eh_atualizacao ? 'Aplicar atualização' : 'Aprovar e cadastrar' }}
                </button>
                <button type="button" class="btn-ghost" @click="modalRecusa = true">
                    Recusar
                </button>
            </div>
        </div>

        <Modal v-model:open="modalRecusa" title="Recusar esta ficha">
            <label class="field-label" for="motivo">Motivo</label>
            <textarea
                id="motivo"
                v-model="recusa.motivo_recusa"
                class="field-input"
                rows="4"
                placeholder="Ex.: ficha duplicada, já cadastrada em 2019."
            />
            <InputError :message="recusa.errors.motivo_recusa" />
            <p class="mt-2 text-xs text-muted-foreground">
                O motivo fica registrado. Recusa sem explicação vira mistério daqui a seis meses.
            </p>

            <template #footer>
                <button type="button" class="btn-ghost" @click="modalRecusa = false">Cancelar</button>
                <button type="button" class="btn-danger" :disabled="recusa.processing" @click="recusar">
                    Recusar ficha
                </button>
            </template>
        </Modal>
    </AppLayout>
</template>
```

> A rota `preCadastros.foto(...)` é criada na **Task 13**. Até lá, `proposta.tem_foto` é sempre `false` (nada grava foto ainda), então o `<img>` não renderiza e o build passa — mas o import da rota só existirá depois. **Comentar o bloco do `<img>` nesta task e descomentá-lo na Task 13**, ou implementar a Task 13 antes desta se preferir ordem diferente.

- [ ] **Step 2: Conferir tipos, lint e build**

```bash
npm run types:check && npm run lint:check && npm run format:check && npm run build
```

- [ ] **Step 3: Ver a tela funcionando**

```bash
"$PHP" artisan ibpaz:importar-fichas storage/app/private/ficha-1.xls --congregacao=1
```

Abrir `/pre-cadastros`, conferir a fila com as 312 fichas, abrir uma, aprovar uma. Depois desfazer o teste local se for o caso (`migrate:fresh` **exige confirmação** — pedir antes de rodar).

- [ ] **Step 4: Rodar a suíte e commitar**

```bash
composer test
git add resources/js/pages/PreCadastros/Show.vue
git commit -m "feat(pre-cadastro): tela de detalhe com comparativo do que muda"
```

---

## Task 12: Identificação pública por CPF + data de nascimento

**Files:**
- Create: `routes/publico.php`, `app/Http/Controllers/PreCadastroPublicoController.php`, `app/Http/Requests/IdentificacaoPublicaRequest.php`, `app/Support/IdentidadePublica.php`
- Modify: `routes/web.php`, `app/Providers/FortifyServiceProvider.php`
- Test: `tests/Feature/Seguranca/PreCadastroPublicoTest.php`

**Interfaces:**
- Consumes: `CpfValido` (Task 1), `PreCadastro` (Task 4).
- Produces: rotas `pre-cadastro.{inicio,identificar,ficha,enviar,recibo}`; `IdentidadePublica` guardada em sessão sob a chave `pre_cadastro.identidade`, com `cpf`, `membro_id`, `pre_cadastro_id`, `data_nascimento`, `expira_em`; limitadores `pre-cadastro-identificacao` e `pre-cadastro-envio`.

**O ponto desta task.** Se a resposta a "CPF não existe" fosse diferente da resposta a "CPF existe mas a data não bate", a diferença seria um oráculo: bastaria testar CPFs com uma data qualquer para descobrir quem é membro da igreja, sem autenticação nenhuma. Os dois casos precisam levar à **mesma tela, com a mesma resposta HTTP e as mesmas props**. Há um teste dedicado a isso, e ele é o mais importante do arquivo.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/Seguranca/PreCadastroPublicoTest.php`:

```php
<?php

namespace Tests\Feature\Seguranca;

use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PreCadastroPublicoTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '00474330192';

    private const MASCARADO = '004.743.301-92';

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('pre-cadastro-identificacao');
    }

    private function membroCadastrado(): Membro
    {
        return Membro::factory()->for(Congregacao::factory()->sede()->create())->create([
            'cpf' => self::CPF,
            'nome' => 'Laíze Santos',
            'data_nascimento' => '1991-01-01',
            'celular' => '65996299503',
            'endereco' => 'Rua das Flores, 100',
        ]);
    }

    public function test_a_tela_inicial_e_publica(): void
    {
        $this->get(route('pre-cadastro.inicio'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Publico/PreCadastro/Identificacao'));
    }

    public function test_membro_com_data_correta_ve_a_ficha_preenchida(): void
    {
        $this->membroCadastrado();

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1991-01-01',
        ])->assertRedirect(route('pre-cadastro.ficha'));

        $this->get(route('pre-cadastro.ficha'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Publico/PreCadastro/Ficha')
                ->where('identificado', true)
                ->where('ficha.nome', 'Laíze Santos')
                ->where('ficha.endereco', 'Rua das Flores, 100')
            );
    }

    /**
     * O teste que sustenta o desenho inteiro do link publico.
     *
     * Data errada em CPF que existe e CPF que nao existe precisam produzir a
     * **mesma resposta**. Qualquer diferenca — status, redirect, prop, mensagem
     * de erro — vira um oraculo de quem e membro da igreja.
     */
    public function test_data_errada_e_cpf_inexistente_sao_indistinguiveis(): void
    {
        $this->membroCadastrado();

        $comDataErrada = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        $this->flushSession();

        // CPF valido no digito verificador que nao pertence a ninguem no banco.
        $inexistente = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => '063.610.639-09',
            'data_nascimento' => '1980-05-05',
        ]);

        $this->assertSame($comDataErrada->getStatusCode(), $inexistente->getStatusCode());
        $this->assertSame(
            $comDataErrada->headers->get('Location'),
            $inexistente->headers->get('Location'),
        );
        $comDataErrada->assertSessionHasNoErrors();
        $inexistente->assertSessionHasNoErrors();
    }

    public function test_data_errada_leva_a_ficha_em_branco(): void
    {
        $this->membroCadastrado();

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ]);

        $this->get(route('pre-cadastro.ficha'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('identificado', false)
                // Nenhum dado do membro vaza para a tela.
                ->where('ficha.nome', null)
                ->where('ficha.endereco', null)
                ->where('ficha.celular', null)
            );
    }

    public function test_a_resposta_nunca_contem_dado_de_terceiro(): void
    {
        $membro = $this->membroCadastrado();

        $resposta = $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ])->followingRedirects()->get(route('pre-cadastro.ficha'));

        foreach ([$membro->nome, $membro->endereco, $membro->celular] as $sigilo) {
            $resposta->assertDontSee($sigilo, escape: false);
        }
    }

    public function test_proposta_pendente_tambem_serve_de_identificacao(): void
    {
        // Quem foi importado das planilhas ainda nao e membro, mas ja tem
        // ficha na fila — e precisa conseguir completar os proprios dados.
        PreCadastro::factory()->create([
            'cpf' => self::CPF,
            'nome' => 'Laíze Santos',
            'data_nascimento' => '1991-01-01',
        ]);

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1991-01-01',
        ]);

        $this->get(route('pre-cadastro.ficha'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('identificado', true)->where('ficha.nome', 'Laíze Santos'));
    }

    public function test_cpf_invalido_e_recusado_na_validacao(): void
    {
        // Digito verificador errado nao chega a consultar o banco — nao ha
        // informacao a proteger, so um campo mal preenchido.
        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => '004.743.301-93',
            'data_nascimento' => '1991-01-01',
        ])->assertSessionHasErrors(['cpf']);
    }

    public function test_data_de_nascimento_e_obrigatoria(): void
    {
        $this->post(route('pre-cadastro.identificar'), ['cpf' => self::MASCARADO])
            ->assertSessionHasErrors(['data_nascimento']);
    }

    public function test_ficha_sem_identificacao_volta_para_o_inicio(): void
    {
        $this->get(route('pre-cadastro.ficha'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_identificacao_expirada_volta_para_o_inicio(): void
    {
        $this->membroCadastrado();

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1991-01-01',
        ]);

        $this->travel(31)->minutes();

        $this->get(route('pre-cadastro.ficha'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_rate_limit_por_cpf(): void
    {
        $this->membroCadastrado();

        for ($tentativa = 0; $tentativa < 5; $tentativa++) {
            $this->post(route('pre-cadastro.identificar'), [
                'cpf' => self::MASCARADO,
                'data_nascimento' => '1980-05-05',
            ])->assertRedirect();
        }

        $this->post(route('pre-cadastro.identificar'), [
            'cpf' => self::MASCARADO,
            'data_nascimento' => '1980-05-05',
        ])->assertStatus(429);
    }

    public function test_a_rota_publica_nao_exige_login(): void
    {
        // Regressao: o sistema e fechado e todo o resto vive sob `auth`.
        // Se alguem mover este grupo para dentro do middleware por engano,
        // o link publico morre sem ninguem perceber.
        $this->get(route('pre-cadastro.inicio'))->assertOk();
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=PreCadastroPublicoTest
```

Esperado: FAIL — rota `pre-cadastro.inicio` não existe.

- [ ] **Step 3: Criar os limitadores**

Em `app/Providers/FortifyServiceProvider.php`, dentro de `configureRateLimiting()`:

```php
        // Link publico de pre-cadastro. Dois tetos ao mesmo tempo: por CPF e
        // por IP.
        //
        // O teto por CPF e o que encarece a enumeracao — descobrir se alguem e
        // membro exige acertar a data de nascimento, e cinco palpites por hora
        // tornam a busca inviavel. O teto por IP cobre quem varre uma lista de
        // CPFs em vez de insistir num so.
        RateLimiter::for('pre-cadastro-identificacao', function (Request $request) {
            $cpf = preg_replace('/\D/', '', (string) $request->input('cpf')) ?: 'sem-cpf';

            return [
                Limit::perHour(5)->by('cpf:'.$cpf),
                Limit::perHour(10)->by('ip:'.$request->ip()),
            ];
        });

        // Envio da ficha: mais apertado ainda, porque cada envio pode carregar
        // uma foto e ocupar disco.
        RateLimiter::for('pre-cadastro-envio', function (Request $request) {
            return Limit::perHour(3)->by($request->ip());
        });
```

- [ ] **Step 4: Criar `app/Support/IdentidadePublica.php`**

```php
<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Quem esta preenchendo a ficha publica, guardado em sessao.
 *
 * Guarda o **minimo**: o CPF que a pessoa digitou, a data que ela declarou, e
 * — so quando a conferencia bateu — o vinculo com a ficha existente. Nunca o
 * nome, o endereco ou qualquer outro dado: se a conferencia falhou, nao ha
 * nada de terceiro na sessao para vazar.
 *
 * Expira em 30 minutos. Uma ficha longa deixada aberta num computador
 * compartilhado nao pode continuar valendo horas depois.
 */
class IdentidadePublica
{
    public const CHAVE = 'pre_cadastro.identidade';

    private const MINUTOS = 30;

    public function __construct(
        public readonly string $cpf,
        public readonly string $dataNascimento,
        public readonly ?int $membroId,
        public readonly ?int $preCadastroId,
        public readonly int $expiraEm,
    ) {}

    public static function nova(string $cpf, string $dataNascimento, ?int $membroId, ?int $preCadastroId): self
    {
        return new self(
            cpf: $cpf,
            dataNascimento: $dataNascimento,
            membroId: $membroId,
            preCadastroId: $preCadastroId,
            expiraEm: now()->addMinutes(self::MINUTOS)->getTimestamp(),
        );
    }

    public static function daSessao(Request $request): ?self
    {
        /** @var array<string, mixed>|null $guardado */
        $guardado = $request->session()->get(self::CHAVE);

        if (! is_array($guardado)) {
            return null;
        }

        $identidade = new self(
            cpf: (string) ($guardado['cpf'] ?? ''),
            dataNascimento: (string) ($guardado['data_nascimento'] ?? ''),
            membroId: isset($guardado['membro_id']) ? (int) $guardado['membro_id'] : null,
            preCadastroId: isset($guardado['pre_cadastro_id']) ? (int) $guardado['pre_cadastro_id'] : null,
            expiraEm: (int) ($guardado['expira_em'] ?? 0),
        );

        if ($identidade->cpf === '' || $identidade->expiraEm < now()->getTimestamp()) {
            $request->session()->forget(self::CHAVE);

            return null;
        }

        return $identidade;
    }

    public function guardar(Request $request): void
    {
        $request->session()->put(self::CHAVE, [
            'cpf' => $this->cpf,
            'data_nascimento' => $this->dataNascimento,
            'membro_id' => $this->membroId,
            'pre_cadastro_id' => $this->preCadastroId,
            'expira_em' => $this->expiraEm,
        ]);
    }

    /** A conferencia bateu: a ficha existente pode ser mostrada. */
    public function conferida(): bool
    {
        return $this->membroId !== null || $this->preCadastroId !== null;
    }
}
```

- [ ] **Step 5: Criar `app/Http/Requests/IdentificacaoPublicaRequest.php`**

```php
<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Rules\CpfValido;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A porta de entrada do link publico.
 *
 * Valida **forma**, nunca existencia: dizer "este CPF nao esta cadastrado"
 * seria entregar de graca a informacao que o desenho inteiro protege. CPF com
 * digito verificador errado e recusado porque ai nao ha o que proteger — e
 * campo mal preenchido, nao consulta.
 */
class IdentificacaoPublicaRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cpf' => ['required', 'string', 'digits:11', new CpfValido],
            'data_nascimento' => ['required', 'date', 'before:today', 'after:1900-01-01'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['cpf' => 'CPF', 'data_nascimento' => 'data de nascimento'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cpf.digits' => 'O CPF deve ter 11 dígitos.',
            'data_nascimento.before' => 'A data de nascimento precisa ser anterior a hoje.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(camposDigitos: ['cpf']);
    }
}
```

- [ ] **Step 6: Criar o controller com `inicio()`, `identificar()` e `ficha()`**

`app/Http/Controllers/PreCadastroPublicoController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Http\Requests\IdentificacaoPublicaRequest;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * O link publico de pre-cadastro.
 *
 * E o **primeiro endpoint publico** de um sistema construido para ser fechado
 * — a rota `/` sempre redireciona e o autocadastro do Fortify foi desligado de
 * proposito em 2026-08-18. Nada aqui cria usuario com login: cria ficha de
 * membro, que vai para aprovacao humana.
 *
 * A regra que atravessa a classe inteira: **CPF que nao confere e CPF que nao
 * existe produzem exatamente a mesma resposta.** Ver `identificar()`.
 */
class PreCadastroPublicoController extends Controller
{
    public function inicio(): Response
    {
        return inertia('Publico/PreCadastro/Identificacao');
    }

    public function identificar(IdentificacaoPublicaRequest $request): RedirectResponse
    {
        /** @var string $cpf */
        $cpf = $request->validated('cpf');
        /** @var string $nascimento */
        $nascimento = $request->validated('data_nascimento');

        $membro = Membro::withTrashed()->firstWhere('cpf', $cpf);
        $proposta = PreCadastro::query()->pendentes()->firstWhere('cpf', $cpf);

        // A conferencia. Os tres desfechos convergem para o mesmo `redirect` —
        // o que muda e so o que fica na sessao, e a sessao e do proprio
        // visitante.
        $identidade = match (true) {
            $membro !== null && $membro->data_nascimento?->toDateString() === $nascimento
                => IdentidadePublica::nova($cpf, $nascimento, $membro->getKey(), null),

            $proposta !== null && $proposta->data_nascimento?->toDateString() === $nascimento
                => IdentidadePublica::nova($cpf, $nascimento, null, $proposta->getKey()),

            // CPF inexistente **ou** data que nao bate: identidade sem vinculo.
            // A pessoa segue para a ficha em branco, e quem estiver testando
            // CPFs alheios nao aprende nada com a resposta.
            default => IdentidadePublica::nova($cpf, $nascimento, null, null),
        };

        $identidade->guardar($request);

        return redirect()->route('pre-cadastro.ficha');
    }

    public function ficha(Request $request): Response|RedirectResponse
    {
        $identidade = IdentidadePublica::daSessao($request);

        if ($identidade === null) {
            return redirect()->route('pre-cadastro.inicio');
        }

        return inertia('Publico/PreCadastro/Ficha', [
            'identificado' => $identidade->conferida(),
            'ficha' => $this->fichaInicial($identidade),
            'congregacoes' => Congregacao::query()
                ->where('ativa', true)
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn (Congregacao $c): array => ['value' => (string) $c->id, 'label' => $c->nome])
                ->all(),
            'congregacao_padrao' => (string) (Congregacao::sede()?->id ?? ''),
            'opcoes' => [
                'sexos' => Sexo::paraSelect(),
                'estados_civis' => EstadoCivil::paraSelect(),
                'escolaridades' => Escolaridade::paraSelect(),
            ],
        ]);
    }

    /**
     * O que a ficha ja vem preenchida.
     *
     * Quando a conferencia **nao** bateu, sai daqui um formulario com apenas o
     * CPF e a data que a propria pessoa digitou — nada que ela ja nao tenha
     * escrito. E o que torna a resposta indistinguivel de um CPF novo.
     *
     * @return array<string, mixed>
     */
    private function fichaInicial(IdentidadePublica $identidade): array
    {
        $vazia = array_fill_keys(PreCadastro::camposDaProposta(), null);
        $vazia['cpf'] = $identidade->cpf;
        $vazia['data_nascimento'] = $identidade->dataNascimento;
        $vazia['filhos'] = [];

        if (! $identidade->conferida()) {
            return $vazia;
        }

        $origem = $identidade->membroId !== null
            ? Membro::withTrashed()->with('filhos')->find($identidade->membroId)
            : PreCadastro::with('filhos')->find($identidade->preCadastroId);

        if ($origem === null) {
            return $vazia;
        }

        $ficha = [];

        foreach (PreCadastro::camposDaProposta() as $campo) {
            $valor = $origem->{$campo};

            $ficha[$campo] = match (true) {
                $valor === null => null,
                $valor instanceof \BackedEnum => $valor->value,
                $valor instanceof \DateTimeInterface => $valor->format('Y-m-d'),
                is_bool($valor) => $valor,
                default => (string) $valor,
            };
        }

        $ficha['congregacao_id'] = (string) $origem->congregacao_id;
        $ficha['filhos'] = $origem->filhos->map(fn ($filho): array => [
            'nome' => $filho->nome,
            'data_nascimento' => $filho->data_nascimento?->format('Y-m-d'),
        ])->all();

        return $ficha;
    }
}
```

- [ ] **Step 7: Criar `routes/publico.php` e incluí-lo**

`routes/publico.php`:

```php
<?php

use App\Http\Controllers\PreCadastroPublicoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas publicas
|--------------------------------------------------------------------------
|
| **Este e o unico arquivo de rotas do IBPaz que roda sem autenticacao.** Tudo
| aqui e alcancavel por qualquer pessoa na internet — pensar duas vezes antes
| de acrescentar rota neste arquivo, e nunca mover rota existente para ca sem
| revisar o que ela expoe.
|
| Continua valendo o grupo `web` (sessao, CSRF e os cabecalhos de seguranca do
| `CabecalhosDeSeguranca`), porque este arquivo e incluido pelo `web.php`.
|
| Os limitadores estao em FortifyServiceProvider::configureRateLimiting().
|
*/

Route::prefix('pre-cadastro')->name('pre-cadastro.')->group(function (): void {
    Route::get('/', [PreCadastroPublicoController::class, 'inicio'])->name('inicio');

    Route::post('identificar', [PreCadastroPublicoController::class, 'identificar'])
        ->middleware('throttle:pre-cadastro-identificacao')
        ->name('identificar');

    Route::get('ficha', [PreCadastroPublicoController::class, 'ficha'])->name('ficha');
});
```

Em `routes/web.php`, antes do `require` de `ibpaz.php`:

```php
require __DIR__.'/publico.php';
```

- [ ] **Step 8: Rodar os testes**

```bash
"$PHP" artisan test --filter=PreCadastroPublicoTest
```

Esperado: PASS, 12 testes. Os que dependem de `enviar`/`recibo` ainda não existem — são da Task 14.

- [ ] **Step 9: Conferir o `HandleInertiaRequests` com visitante**

O middleware compartilha `auth` em toda página. Confirmar que ele lida com usuário nulo — a tela pública é a primeira do sistema a renderizar Inertia sem sessão autenticada.

```bash
"$PHP" artisan test --filter=PreCadastroPublicoTest
grep -n "auth" app/Http/Middleware/HandleInertiaRequests.php
```

Se houver `$request->user()->algumaCoisa()` sem `?->`, corrigir — quebraria só na rota pública.

- [ ] **Step 10: Rodar a suíte e commitar**

```bash
composer test
git add routes app/Http/Controllers/PreCadastroPublicoController.php app/Http/Requests/IdentificacaoPublicaRequest.php app/Support/IdentidadePublica.php app/Providers/FortifyServiceProvider.php tests/Feature/Seguranca/PreCadastroPublicoTest.php
git commit -m "feat(pre-cadastro): identificacao publica por CPF e data, com resposta indistinguivel"
```

---

## Task 13: Foto — recepção segura e entrega autenticada

**Files:**
- Create: `app/Services/FotoDePreCadastro.php`
- Modify: `app/Http/Controllers/PreCadastroController.php` (ação `foto`), `routes/ibpaz.php`
- Test: `tests/Feature/PreCadastros/FotoTest.php`

**Interfaces:**
- Consumes: `AprovarPreCadastro::DISCO_PRIVADO` (Task 8).
- Produces: `FotoDePreCadastro::guardar(UploadedFile): ?string` (caminho no disco privado) e `::apagar(?string): void`; rota `pre-cadastros.foto`.

**O que de fato protege.** A validação do Laravel (`image`, `mimes`, `max`) é a primeira barreira, **mas não é a que protege** — extensão e MIME declarado pelo cliente são texto que quem envia escolhe. A proteção real é **re-encodificar via GD**: `imagecreatefromstring` → redimensiona → `imagejpeg`. Um arquivo PHP disfarçado de JPEG não sobrevive a um decode/encode; o que vai para o disco é um JPEG novo gerado pelo servidor, sem EXIF, sem payload anexado, sem chunk estranho.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/PreCadastros/FotoTest.php`:

```php
<?php

namespace Tests\Feature\PreCadastros;

use App\Models\Congregacao;
use App\Models\PreCadastro;
use App\Services\FotoDePreCadastro;
use App\Support\Permissoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CriaUsuariosComPapel;
use Tests\TestCase;

class FotoTest extends TestCase
{
    use CriaUsuariosComPapel, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function servico(): FotoDePreCadastro
    {
        return app(FotoDePreCadastro::class);
    }

    /** JPEG de verdade, com um comentario EXIF plantado. */
    private function jpegComExif(): UploadedFile
    {
        $imagem = imagecreatetruecolor(120, 120);
        $caminho = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $caminho);
        imagedestroy($imagem);

        // Marcador facil de procurar no arquivo depois.
        file_put_contents($caminho, file_get_contents($caminho)."\x00PAYLOAD-PLANTADO");

        return new UploadedFile($caminho, 'foto.jpg', 'image/jpeg', test: true);
    }

    public function test_aceita_jpeg_de_verdade(): void
    {
        $caminho = $this->servico()->guardar($this->jpegComExif());

        $this->assertNotNull($caminho);
        Storage::disk('local')->assertExists($caminho);
        $this->assertStringEndsWith('.jpg', $caminho);
    }

    public function test_o_conteudo_plantado_nao_sobrevive_ao_reencode(): void
    {
        // O coracao da protecao: o arquivo gravado e um JPEG novo, feito pelo
        // servidor a partir dos pixels — nao o arquivo que chegou.
        $caminho = $this->servico()->guardar($this->jpegComExif());

        $this->assertNotNull($caminho);
        $conteudo = Storage::disk('local')->get($caminho);

        $this->assertStringNotContainsString('PAYLOAD-PLANTADO', (string) $conteudo);
    }

    public function test_recusa_php_disfarcado_de_jpeg(): void
    {
        $caminho = tempnam(sys_get_temp_dir(), 'falso').'.jpg';
        file_put_contents($caminho, "<?php system(\$_GET['c']); ?>");

        $arquivo = new UploadedFile($caminho, 'inocente.jpg', 'image/jpeg', test: true);

        $this->assertNull($this->servico()->guardar($arquivo));
    }

    public function test_recusa_svg(): void
    {
        // SVG e XML: carrega <script> e serve de vetor de XSS se for servido
        // como imagem. GD nao decodifica SVG, entao ele morre no re-encode —
        // este teste garante que a porta continua fechada.
        $caminho = tempnam(sys_get_temp_dir(), 'svg').'.svg';
        file_put_contents($caminho, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $arquivo = new UploadedFile($caminho, 'foto.svg', 'image/svg+xml', test: true);

        $this->assertNull($this->servico()->guardar($arquivo));
    }

    public function test_o_nome_enviado_nunca_vai_para_o_disco(): void
    {
        $imagem = imagecreatetruecolor(50, 50);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $arquivo = new UploadedFile($origem, '../../etc/passwd.jpg', 'image/jpeg', test: true);
        $caminho = $this->servico()->guardar($arquivo);

        $this->assertNotNull($caminho);
        $this->assertStringNotContainsString('passwd', $caminho);
        $this->assertStringNotContainsString('..', $caminho);
    }

    public function test_a_imagem_e_reduzida(): void
    {
        $imagem = imagecreatetruecolor(2400, 1800);
        $origem = tempnam(sys_get_temp_dir(), 'grande').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $caminho = $this->servico()->guardar(new UploadedFile($origem, 'g.jpg', 'image/jpeg', test: true));

        $this->assertNotNull($caminho);
        $temporario = tempnam(sys_get_temp_dir(), 'saida');
        file_put_contents($temporario, Storage::disk('local')->get($caminho));
        [$largura, $altura] = getimagesize($temporario);

        $this->assertLessThanOrEqual(800, $largura);
        $this->assertLessThanOrEqual(800, $altura);
    }

    public function test_a_foto_nao_abre_sem_autenticacao(): void
    {
        $proposta = PreCadastro::factory()->create(['foto' => 'ibpaz/pre-cadastros/x.jpg']);

        $this->get(route('pre-cadastros.foto', $proposta))->assertRedirect(route('login'));
    }

    public function test_lider_de_departamento_nao_ve_a_foto(): void
    {
        $lider = $this->usuarioComPapel(Permissoes::PAPEL_LIDER_DEPARTAMENTO);
        $proposta = PreCadastro::factory()->create(['foto' => 'ibpaz/pre-cadastros/x.jpg']);

        $this->actingAs($lider)->get(route('pre-cadastros.foto', $proposta))->assertForbidden();
    }

    public function test_secretaria_baixa_a_foto_como_anexo(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $sede = Congregacao::factory()->sede()->create();

        $imagem = imagecreatetruecolor(50, 50);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $caminho = $this->servico()->guardar(new UploadedFile($origem, 'f.jpg', 'image/jpeg', test: true));
        $proposta = PreCadastro::factory()->for($sede, 'congregacao')->create(['foto' => $caminho]);

        $this->actingAs($secretaria)
            ->get(route('pre-cadastros.foto', $proposta))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg')
            // Anexo, nunca inline: mesmo com re-encode, o navegador nao
            // interpreta o que vem de fora dentro da origem do sistema.
            ->assertHeader('content-disposition', 'attachment; filename=foto.jpg');
    }

    public function test_proposta_sem_foto_devolve_404(): void
    {
        $secretaria = $this->usuarioComPapel(Permissoes::PAPEL_SECRETARIA);
        $proposta = PreCadastro::factory()->create(['foto' => null]);

        $this->actingAs($secretaria)->get(route('pre-cadastros.foto', $proposta))->assertNotFound();
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=FotoTest
```

Esperado: FAIL — `FotoDePreCadastro` não existe.

- [ ] **Step 3: Criar `app/Services/FotoDePreCadastro.php`**

```php
<?php

namespace App\Services;

use App\Services\AprovarPreCadastro as Aprovacao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Recebe a foto enviada pelo link publico.
 *
 * Esta e a **unica porta de upload publica do sistema**, entao ela e tratada
 * como hostil por definicao. Tres camadas, em ordem de importancia crescente:
 *
 * 1. **Validacao do Form Request** (`image`, `mimes`, `max`) — barreira barata,
 *    filtra o engano honesto. Nao protege: extensao e Content-Type sao texto
 *    que quem envia escolhe.
 * 2. **Conferencia do conteudo real** com `getimagesize()`, que le os bytes e
 *    ignora o que o cliente declarou.
 * 3. **Re-encodificacao obrigatoria** — a que de fato protege. O arquivo e
 *    decodificado em pixels e um JPEG **novo** e escrito a partir deles. PHP
 *    disfarcado de JPEG, payload colado no fim, EXIF com script, chunk
 *    malformado: nada disso sobrevive a um decode/encode. O que vai para o
 *    disco foi gerado por este servidor, nao recebido dele.
 *
 * Alem disso: nome aleatorio (o nome enviado nunca toca o disco), extensao
 * sempre `.jpg`, e gravacao no **disco privado**, fora de `public/` e sem link
 * simbolico — a entrega e por rota autenticada, nunca por URL direta.
 */
class FotoDePreCadastro
{
    public const PASTA = 'ibpaz/pre-cadastros';

    /** Foto de ficha nao precisa de mais que isto. */
    private const LADO_MAXIMO = 800;

    private const QUALIDADE = 82;

    /** Devolve o caminho no disco privado, ou null se o arquivo nao for imagem. */
    public function guardar(UploadedFile $arquivo): ?string
    {
        $origem = $arquivo->getRealPath();

        if ($origem === false || ! is_readable($origem)) {
            return null;
        }

        // Le os bytes, nao o que o cliente disse que mandou.
        $dimensoes = @getimagesize($origem);

        if ($dimensoes === false) {
            return null;
        }

        $conteudo = file_get_contents($origem);

        if ($conteudo === false) {
            return null;
        }

        $imagem = @imagecreatefromstring($conteudo);

        if ($imagem === false) {
            return null;
        }

        $reduzida = $this->reduzir($imagem);
        imagedestroy($imagem);

        $jpeg = $this->paraJpeg($reduzida);
        imagedestroy($reduzida);

        if ($jpeg === null) {
            return null;
        }

        $caminho = self::PASTA.'/'.Str::random(40).'.jpg';

        return Storage::disk(Aprovacao::DISCO_PRIVADO)->put($caminho, $jpeg) ? $caminho : null;
    }

    public function apagar(?string $caminho): void
    {
        if ($caminho === null || $caminho === '') {
            return;
        }

        Storage::disk(Aprovacao::DISCO_PRIVADO)->delete($caminho);
    }

    private function reduzir(\GdImage $imagem): \GdImage
    {
        $largura = imagesx($imagem);
        $altura = imagesy($imagem);
        $maior = max($largura, $altura);

        if ($maior <= self::LADO_MAXIMO) {
            // Mesmo sem redimensionar, a imagem passa pelo re-encode abaixo —
            // e ele que limpa o arquivo, nao o redimensionamento.
            return $imagem;
        }

        $escala = self::LADO_MAXIMO / $maior;
        $nova = imagescale($imagem, (int) round($largura * $escala), (int) round($altura * $escala));

        return $nova === false ? $imagem : $nova;
    }

    private function paraJpeg(\GdImage $imagem): ?string
    {
        ob_start();
        $sucesso = imagejpeg($imagem, null, self::QUALIDADE);
        $bytes = ob_get_clean();

        return $sucesso && is_string($bytes) && $bytes !== '' ? $bytes : null;
    }
}
```

- [ ] **Step 4: Servir a foto por rota autenticada**

Em `app/Http/Controllers/PreCadastroController.php`:

```php
    /**
     * A foto do pre-cadastro, so para quem pode ver a fila.
     *
     * O arquivo mora no disco privado, fora de `public/` e sem link simbolico
     * — nao existe URL que o alcance sem passar por aqui. Vai como **anexo**,
     * nao inline: mesmo re-encodificado, arquivo vindo de fora nao e
     * interpretado pelo navegador dentro da origem do sistema.
     */
    public function foto(Request $request, PreCadastro $preCadastro): StreamedResponse
    {
        $this->garantirAcesso($request, $preCadastro);

        $disco = Storage::disk(AprovarPreCadastro::DISCO_PRIVADO);

        if ($preCadastro->foto === null || ! $disco->exists($preCadastro->foto)) {
            throw new NotFoundHttpException;
        }

        return $disco->download($preCadastro->foto, 'foto.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
```

Importar `use Illuminate\Support\Facades\Storage;` e `use Symfony\Component\HttpFoundation\StreamedResponse;`.

Em `routes/ibpaz.php`, dentro do grupo `pre-cadastros`, **antes** das rotas com `{preCadastro}` de POST (a ordem entre GETs não conflita, mas mantém a leitura agrupada):

```php
        Route::get('{preCadastro}/foto', [PreCadastroController::class, 'foto'])
            ->middleware('permission:pre-cadastros.visualizar')
            ->name('foto');
```

> Atenção: `{preCadastro}/foto` precisa vir **antes** de `{preCadastro}` (o `show`), senão o `show` captura `foto` como se fosse continuação do parâmetro em alguns padrões de rota. Colocar logo acima do `show`.

- [ ] **Step 5: Descomentar o `<img>` na tela de detalhe**

Na `resources/js/pages/PreCadastros/Show.vue` (Task 11), a rota `preCadastros.foto` agora existe. Regerar o Wayfinder e descomentar o bloco:

```bash
"$PHP" artisan wayfinder:generate
```

- [ ] **Step 6: Rodar os testes**

```bash
"$PHP" artisan test --filter=FotoTest
```

Esperado: PASS, 10 testes.

- [ ] **Step 7: Conferir que GD existe no destino de produção**

```bash
"$PHP" -m | grep -x gd
grep -n "gd" Dockerfile
```

Esperado: `gd` no PHP local **e** entre as extensões instaladas no stage `app` do Dockerfile. Se não estiver no Dockerfile, acrescentar — sem GD o upload devolve `null` silenciosamente em produção.

- [ ] **Step 8: Rodar a suíte e commitar**

```bash
composer test && npm run types:check && npm run build
git add app/Services/FotoDePreCadastro.php app/Http/Controllers/PreCadastroController.php routes/ibpaz.php resources/js/pages/PreCadastros/Show.vue tests/Feature/PreCadastros/FotoTest.php
git commit -m "feat(pre-cadastro): foto com re-encodificacao obrigatoria e entrega autenticada"
```

---

## Task 14: Envio da proposta e recibo

**Files:**
- Create: `app/Http/Requests/PreCadastroPublicoRequest.php`
- Modify: `app/Http/Controllers/PreCadastroPublicoController.php`, `routes/publico.php`
- Test: `tests/Feature/PreCadastros/LinkPublicoTest.php`

**Interfaces:**
- Consumes: `IdentidadePublica` (Task 12), `FotoDePreCadastro` (Task 13), `PreCadastro` (Task 4).
- Produces: rotas `pre-cadastro.enviar` (POST) e `pre-cadastro.recibo` (GET); página `Publico/PreCadastro/Recibo` com prop `protocolo`.

**A regra que não pode ser afrouxada:** o CPF gravado vem **da sessão**, nunca do corpo do request. Quem se identifica com o próprio CPF e depois troca o campo escondido no envio estaria cadastrando ficha em nome de outra pessoa. O campo `cpf` do formulário existe só para exibição.

- [ ] **Step 1: Escrever o teste que falha**

Criar `tests/Feature/PreCadastros/LinkPublicoTest.php`:

```php
<?php

namespace Tests\Feature\PreCadastros;

use App\Enums\OrigemPreCadastro;
use App\Enums\StatusPreCadastro;
use App\Models\Congregacao;
use App\Models\Membro;
use App\Models\PreCadastro;
use App\Support\IdentidadePublica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LinkPublicoTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '00474330192';

    private Congregacao $sede;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        RateLimiter::clear('pre-cadastro-envio');
        $this->sede = Congregacao::factory()->sede()->create();
    }

    private function identificado(?int $membroId = null): void
    {
        $this->withSession([
            IdentidadePublica::CHAVE => [
                'cpf' => self::CPF,
                'data_nascimento' => '1991-01-01',
                'membro_id' => $membroId,
                'pre_cadastro_id' => null,
                'expira_em' => now()->addMinutes(30)->getTimestamp(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $extras
     * @return array<string, mixed>
     */
    private function ficha(array $extras = []): array
    {
        return [
            'nome' => 'Laíze Santos',
            'congregacao_id' => $this->sede->id,
            'data_nascimento' => '1991-01-01',
            'consentimento' => true,
            ...$extras,
        ];
    }

    public function test_envio_cria_proposta_pendente(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'celular' => '(65) 99629-9503',
            'cidade' => 'Cuiabá',
            'estado' => 'mt',
        ]))->assertRedirect(route('pre-cadastro.recibo'));

        $proposta = PreCadastro::firstWhere('cpf', self::CPF);

        $this->assertNotNull($proposta);
        $this->assertSame(StatusPreCadastro::Pendente, $proposta->status);
        $this->assertSame(OrigemPreCadastro::LinkPublico, $proposta->origem);
        $this->assertSame('65996299503', $proposta->celular);
        $this->assertSame('MT', $proposta->estado);
        $this->assertNotNull($proposta->consentimento_em);
        $this->assertNotNull($proposta->consentimento_ip);
    }

    public function test_o_cpf_gravado_vem_da_sessao_e_nao_do_formulario(): void
    {
        // Sem isto, quem se identifica com o proprio CPF poderia cadastrar
        // ficha em nome de outra pessoa trocando o campo no envio.
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['cpf' => '06361063909']));

        $this->assertSame(1, PreCadastro::count());
        $this->assertSame(self::CPF, PreCadastro::first()?->cpf);
    }

    public function test_membro_identificado_gera_proposta_de_atualizacao(): void
    {
        $membro = Membro::factory()->for($this->sede)->create([
            'cpf' => self::CPF,
            'data_nascimento' => '1991-01-01',
        ]);
        $this->identificado($membro->id);

        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $proposta = PreCadastro::firstWhere('cpf', self::CPF);

        $this->assertSame($membro->id, $proposta?->membro_id);
        // A ficha viva nao e tocada antes da aprovacao.
        $this->assertNotSame('Laíze Santos', $membro->fresh()?->nome);
    }

    public function test_reenvio_substitui_a_propria_proposta_pendente(): void
    {
        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Primeira Versão']));

        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha(['nome' => 'Segunda Versão']));

        $this->assertSame(1, PreCadastro::count());
        $this->assertSame('Segunda Versão', PreCadastro::first()?->nome);
    }

    public function test_consentimento_e_obrigatorio(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha(['consentimento' => false]))
            ->assertSessionHasErrors(['consentimento']);

        $this->assertSame(0, PreCadastro::count());
    }

    public function test_nome_e_congregacao_sao_obrigatorios(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), [
            'consentimento' => true,
            'data_nascimento' => '1991-01-01',
        ])->assertSessionHasErrors(['nome', 'congregacao_id']);
    }

    public function test_sexo_nao_e_obrigatorio(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha())
            ->assertSessionHasNoErrors();
    }

    public function test_envio_sem_identificacao_volta_para_o_inicio(): void
    {
        $this->post(route('pre-cadastro.enviar'), $this->ficha())
            ->assertRedirect(route('pre-cadastro.inicio'));

        $this->assertSame(0, PreCadastro::count());
    }

    public function test_a_identificacao_e_encerrada_apos_o_envio(): void
    {
        // A ficha nao continua editavel num computador compartilhado.
        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $this->get(route('pre-cadastro.ficha'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_recibo_mostra_o_protocolo(): void
    {
        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha());

        $this->get(route('pre-cadastro.recibo'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Publico/PreCadastro/Recibo')
                ->has('protocolo')
            );
    }

    public function test_recibo_sem_envio_volta_para_o_inicio(): void
    {
        $this->get(route('pre-cadastro.recibo'))->assertRedirect(route('pre-cadastro.inicio'));
    }

    public function test_filhos_sao_gravados(): void
    {
        $this->identificado();

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'filhos' => [
                ['nome' => 'Joana', 'data_nascimento' => '2015-03-02'],
                ['nome' => 'Pedro', 'data_nascimento' => null],
            ],
        ]));

        $this->assertSame(2, PreCadastro::first()?->filhos()->count());
    }

    public function test_a_foto_e_gravada_no_disco_privado(): void
    {
        $this->identificado();

        $imagem = imagecreatetruecolor(60, 60);
        $origem = tempnam(sys_get_temp_dir(), 'foto').'.jpg';
        imagejpeg($imagem, $origem);
        imagedestroy($imagem);

        $this->post(route('pre-cadastro.enviar'), $this->ficha([
            'foto' => new UploadedFile($origem, 'minha.jpg', 'image/jpeg', test: true),
        ]));

        $proposta = PreCadastro::first();

        $this->assertNotNull($proposta?->foto);
        $this->assertStringStartsWith('ibpaz/pre-cadastros/', $proposta->foto);
        Storage::disk('local')->assertExists($proposta->foto);
    }

    public function test_rate_limit_do_envio(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->identificado();
            $this->post(route('pre-cadastro.enviar'), $this->ficha())->assertRedirect();
        }

        $this->identificado();
        $this->post(route('pre-cadastro.enviar'), $this->ficha())->assertStatus(429);
    }
}
```

- [ ] **Step 2: Rodar e confirmar que falha**

```bash
"$PHP" artisan test --filter=LinkPublicoTest
```

Esperado: FAIL — rota `pre-cadastro.enviar` não existe.

- [ ] **Step 3: Criar `app/Http/Requests/PreCadastroPublicoRequest.php`**

```php
<?php

namespace App\Http\Requests;

use App\Enums\Escolaridade;
use App\Enums\EstadoCivil;
use App\Enums\Sexo;
use App\Http\Requests\Concerns\SanitizaCamposDeFicha;
use App\Support\IdentidadePublica;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A ficha enviada pelo link publico.
 *
 * Espelha o `MembroRequest`, com tres diferencas deliberadas:
 *
 * - **nao aceita `cpf`** — ele vem da sessao, nunca do formulario (ver
 *   `PreCadastroPublicoController::enviar`);
 * - **nao aceita `conjuge_membro_id`** — escolher conjuge numa lista exigiria
 *   expor a lista de membros numa tela publica;
 * - **exige `consentimento`** — base legal do tratamento (LGPD).
 *
 * `sexo` e opcional, como na ficha de membro desde a migration de 2026-08-20.
 */
class PreCadastroPublicoRequest extends FormRequest
{
    use SanitizaCamposDeFicha;

    public function authorize(): bool
    {
        // Quem passou pela identificacao pode enviar. O `enviar()` confere a
        // sessao de novo antes de gravar — aqui e so o portao.
        return IdentidadePublica::daSessao($this) !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'congregacao_id' => ['required', 'integer', 'exists:congregacoes,id'],
            'consentimento' => ['accepted'],

            'nome' => ['required', 'string', 'max:255'],
            'sexo' => ['nullable', Rule::enum(Sexo::class)],
            'estado_civil' => ['nullable', Rule::enum(EstadoCivil::class)],
            'data_nascimento' => ['nullable', 'date', 'before_or_equal:today'],
            'natural_de' => ['nullable', 'string', 'max:255'],
            'nome_pai' => ['nullable', 'string', 'max:255'],
            'nome_mae' => ['nullable', 'string', 'max:255'],
            'endereco' => ['nullable', 'string', 'max:255'],
            'bairro' => ['nullable', 'string', 'max:255'],
            'cidade' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', 'string', 'size:2'],
            'cep' => ['nullable', 'string', 'digits:8'],
            'telefone_residencial' => ['nullable', 'string', 'digits_between:10,11'],
            'celular' => ['nullable', 'string', 'digits_between:10,11'],
            'email' => ['nullable', 'email', 'max:255'],

            'ocupacao_principal' => ['nullable', 'string', 'max:255'],
            'empresa' => ['nullable', 'string', 'max:255'],
            'telefone_empresa' => ['nullable', 'string', 'digits_between:10,11'],
            'endereco_empresa' => ['nullable', 'string', 'max:255'],
            'escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'curso_formacao' => ['nullable', 'string', 'max:255'],

            'batismo_data' => ['nullable', 'date', 'before_or_equal:today'],
            'batismo_igreja' => ['nullable', 'string', 'max:255'],
            'batismo_cidade' => ['nullable', 'string', 'max:255'],
            'batismo_estado' => ['nullable', 'string', 'size:2'],

            'igreja_anterior_nome' => ['nullable', 'string', 'max:255'],
            'igreja_anterior_cidade' => ['nullable', 'string', 'max:255'],
            'igreja_anterior_estado' => ['nullable', 'string', 'size:2'],

            'preferencia_esporte' => ['nullable', 'string', 'max:255'],
            'preferencia_comida' => ['nullable', 'string', 'max:255'],
            'preferencia_leitura' => ['nullable', 'string', 'max:255'],
            'talentos' => ['nullable', 'string', 'max:2000'],

            'conjuge_nome' => ['nullable', 'string', 'max:255'],
            'conjuge_escolaridade' => ['nullable', Rule::enum(Escolaridade::class)],
            'conjuge_profissao' => ['nullable', 'string', 'max:255'],
            'conjuge_religiao' => ['nullable', 'string', 'max:255'],
            'data_casamento' => ['nullable', 'date', 'before_or_equal:today'],

            'filhos' => ['array', 'max:20'],
            'filhos.*.nome' => ['required', 'string', 'max:255'],
            'filhos.*.data_nascimento' => ['nullable', 'date', 'before_or_equal:today'],

            'pertence_pg' => ['boolean'],
            'pg_qual' => ['nullable', 'string', 'max:255'],
            'motivo_escolha_ibpaz' => ['nullable', 'string', 'max:2000'],

            // 4 MB. A primeira barreira, nao a que protege — o que protege e a
            // re-encodificacao no `FotoDePreCadastro`.
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'congregacao_id' => 'congregação',
            'nome' => 'nome',
            'data_nascimento' => 'data de nascimento',
            'cep' => 'CEP',
            'consentimento' => 'consentimento',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consentimento.accepted' => 'É preciso concordar com o uso dos dados para enviar a ficha.',
            'cep.digits' => 'O CEP deve ter 8 dígitos.',
            'celular.digits_between' => 'O celular deve ter 10 ou 11 dígitos (com DDD).',
            'telefone_residencial.digits_between' => 'O telefone deve ter 10 ou 11 dígitos (com DDD).',
            'foto.max' => 'A foto precisa ter no máximo 4 MB.',
            'foto.mimes' => 'Envie a foto em JPG, PNG ou WEBP.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->sanitizarFicha(
            camposDigitos: ['cep', 'telefone_residencial', 'celular', 'telefone_empresa'],
            camposUf: ['estado', 'batismo_estado', 'igreja_anterior_estado'],
        );

        // Mesmo criterio do `MembroRequest`: o bloco de conjuge so vale para
        // casados. Os filhos ficam — mae solteira tambem tem filhos.
        if ($this->input('estado_civil') !== EstadoCivil::Casado->value) {
            $this->merge([
                'conjuge_nome' => null,
                'conjuge_escolaridade' => null,
                'conjuge_profissao' => null,
                'conjuge_religiao' => null,
                'data_casamento' => null,
            ]);
        }
    }
}
```

- [ ] **Step 4: Acrescentar `enviar()` e `recibo()` ao controller público**

Em `app/Http/Controllers/PreCadastroPublicoController.php`:

```php
    /** Chave de sessao do protocolo, lida uma vez pela tela de recibo. */
    private const PROTOCOLO = 'pre_cadastro.protocolo';

    public function enviar(PreCadastroPublicoRequest $request, FotoDePreCadastro $fotos): RedirectResponse
    {
        $identidade = IdentidadePublica::daSessao($request);

        if ($identidade === null) {
            return redirect()->route('pre-cadastro.inicio');
        }

        $dados = $request->validated();
        /** @var list<array{nome: string, data_nascimento: string|null}> $filhos */
        $filhos = $dados['filhos'] ?? [];
        unset($dados['filhos'], $dados['foto'], $dados['consentimento']);

        $proposta = DB::transaction(function () use ($request, $dados, $filhos, $identidade, $fotos): PreCadastro {
            // `updateOrCreate` sobre a proposta pendente: reenviar corrige a
            // propria ficha em vez de empilhar uma segunda na fila do mesmo
            // CPF — o que o unique de `cpf_pendente` impediria de qualquer jeito.
            $proposta = PreCadastro::query()->pendentes()->firstWhere('cpf', $identidade->cpf)
                ?? new PreCadastro;

            $proposta->fill($dados);

            // O CPF **sempre** vem da sessao. O campo do formulario e so
            // exibicao: aceitar o do request deixaria qualquer pessoa cadastrar
            // ficha em nome de outra.
            $proposta->cpf = $identidade->cpf;
            $proposta->membro_id = $identidade->membroId;
            $proposta->origem = OrigemPreCadastro::LinkPublico;
            $proposta->status = StatusPreCadastro::Pendente;
            $proposta->consentimento_em = now();
            $proposta->consentimento_ip = $request->ip();

            if ($request->hasFile('foto')) {
                $novaFoto = $fotos->guardar($request->file('foto'));

                if ($novaFoto !== null) {
                    $fotos->apagar($proposta->foto);
                    $proposta->foto = $novaFoto;
                }
            }

            $proposta->save();

            // A lista de filhos e substituida, nao somada: quem tirou um filho
            // da lista esta corrigindo a ficha, nao pedindo para manter os dois.
            $proposta->filhos()->delete();

            foreach ($filhos as $filho) {
                $proposta->filhos()->create($filho);
            }

            return $proposta;
        });

        // A identificacao morre aqui: a ficha nao continua editavel num
        // computador compartilhado depois de enviada.
        $request->session()->forget(IdentidadePublica::CHAVE);
        $request->session()->put(self::PROTOCOLO, $this->protocolo($proposta));

        return redirect()->route('pre-cadastro.recibo');
    }

    public function recibo(Request $request): Response|RedirectResponse
    {
        $protocolo = $request->session()->pull(self::PROTOCOLO);

        if (! is_string($protocolo)) {
            return redirect()->route('pre-cadastro.inicio');
        }

        return inertia('Publico/PreCadastro/Recibo', ['protocolo' => $protocolo]);
    }

    /**
     * Numero para a pessoa citar ao procurar a secretaria.
     *
     * Nao e segredo nem chave de acesso — a ficha so abre por rota autenticada.
     * E so um jeito de a secretaria achar a linha certa na fila.
     */
    private function protocolo(PreCadastro $proposta): string
    {
        return 'PC-'.now()->format('Y').'-'.str_pad((string) $proposta->getKey(), 6, '0', STR_PAD_LEFT);
    }
```

Importar `use App\Enums\OrigemPreCadastro;`, `use App\Enums\StatusPreCadastro;`, `use App\Http\Requests\PreCadastroPublicoRequest;`, `use App\Services\FotoDePreCadastro;`, `use Illuminate\Support\Facades\DB;`.

- [ ] **Step 5: Registrar as rotas**

Em `routes/publico.php`, dentro do grupo:

```php
    Route::post('ficha', [PreCadastroPublicoController::class, 'enviar'])
        ->middleware('throttle:pre-cadastro-envio')
        ->name('enviar');

    Route::get('recibo', [PreCadastroPublicoController::class, 'recibo'])->name('recibo');
```

- [ ] **Step 6: Rodar os testes**

```bash
"$PHP" artisan test --filter="LinkPublicoTest|PreCadastroPublicoTest"
```

Esperado: PASS — 14 do `LinkPublicoTest` e 12 do `PreCadastroPublicoTest`.

- [ ] **Step 7: Rodar a suíte e commitar**

```bash
composer test
git add app/Http routes/publico.php tests/Feature/PreCadastros/LinkPublicoTest.php
git commit -m "feat(pre-cadastro): envio da ficha publica e recibo com protocolo"
```

---

## Task 15: Telas públicas

**Files:**
- Create: `resources/js/layouts/PublicoLayout.vue`, `resources/js/pages/Publico/PreCadastro/Identificacao.vue`, `resources/js/pages/Publico/PreCadastro/Ficha.vue`, `resources/js/pages/Publico/PreCadastro/Recibo.vue`
- Test: manual + os testes de Inertia das Tasks 12 e 14

**Interfaces:**
- Consumes: props de `inicio()`, `ficha()` e `recibo()` (Tasks 12 e 14); `CheckboxField` (Task 10); `formatarCpf` (Task 10).
- Produces: nada para tasks seguintes.

- [ ] **Step 1: Criar o layout público**

`resources/js/layouts/PublicoLayout.vue` — sem sidebar, sem menu de usuário, sem nada que pressuponha sessão autenticada. Copiar os tokens e a moldura do `AuthSplitLayout`, que já é a tela sem-sistema do design system.

```vue
<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';

defineProps<{ titulo: string; descricao?: string }>();
</script>

<template>
    <div class="min-h-svh bg-background">
        <header class="border-b">
            <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
                <AppLogo />
                <ThemeToggle />
            </div>
        </header>

        <main class="mx-auto max-w-3xl px-4 py-10">
            <div class="mb-8">
                <p class="adm-eyebrow">Igreja Batista da Paz</p>
                <h1 class="adm-title">{{ titulo }}</h1>
                <p v-if="descricao" class="mt-2 text-muted-foreground">{{ descricao }}</p>
            </div>

            <slot />
        </main>

        <footer class="mx-auto max-w-3xl px-4 py-8 text-xs text-muted-foreground">
            Seus dados são usados apenas para o cadastro de membros da IBPaz e ficam sob
            responsabilidade da secretaria da igreja.
        </footer>
    </div>
</template>
```

- [ ] **Step 2: Criar a tela de identificação**

`resources/js/pages/Publico/PreCadastro/Identificacao.vue`:

```vue
<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import InputError from '@/components/InputError.vue';
import { formatarCpf } from '@/lib/mascaras';
import { somenteDigitos } from '@/lib/mascaras';
import * as preCadastro from '@/routes/pre-cadastro';

const form = useForm({ cpf: '', data_nascimento: '' });

const cpfMascarado = computed({
    get: () => formatarCpf(form.cpf),
    set: (valor: string) => { form.cpf = somenteDigitos(valor).slice(0, 11); },
});

function enviar() {
    form.post(preCadastro.identificar().url);
}
</script>

<template>
    <Head title="Pré-cadastro de membro" />

    <PublicoLayout
        titulo="Pré-cadastro de membro"
        descricao="Informe seu CPF e sua data de nascimento. Se você já tem cadastro, a ficha vem preenchida para você conferir e atualizar."
    >
        <form class="adm-card space-y-4 p-6" @submit.prevent="enviar">
            <div>
                <label class="field-label" for="cpf">CPF</label>
                <input
                    id="cpf"
                    v-model="cpfMascarado"
                    class="field-input"
                    inputmode="numeric"
                    autocomplete="off"
                    placeholder="000.000.000-00"
                />
                <InputError :message="form.errors.cpf" />
            </div>

            <div>
                <label class="field-label" for="nascimento">Data de nascimento</label>
                <input
                    id="nascimento"
                    v-model="form.data_nascimento"
                    class="field-input"
                    type="date"
                />
                <InputError :message="form.errors.data_nascimento" />
            </div>

            <button type="submit" class="btn-primary w-full" :disabled="form.processing">
                Continuar
            </button>
        </form>
    </PublicoLayout>
</template>
```

- [ ] **Step 3: Criar a ficha em etapas**

`resources/js/pages/Publico/PreCadastro/Ficha.vue` — seis etapas **client-side** com um único POST no fim. Nada de ficha parcial em sessão, e o `useForm` do Inertia segura o estado entre etapas.

```vue
<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PublicoLayout from '@/layouts/PublicoLayout.vue';
import SecaoFicha from '@/components/ficha/SecaoFicha.vue';
import CampoTexto from '@/components/ficha/CampoTexto.vue';
import CampoData from '@/components/ficha/CampoData.vue';
import CampoSelect from '@/components/ficha/CampoSelect.vue';
import CampoArea from '@/components/ficha/CampoArea.vue';
import CheckboxField from '@/components/CheckboxField.vue';
import InputError from '@/components/InputError.vue';
import AlertError from '@/components/AlertError.vue';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { formatarCpf } from '@/lib/mascaras';
import { UNIDADES_FEDERATIVAS } from '@/lib/mascaras';
import * as preCadastro from '@/routes/pre-cadastro';

const props = defineProps<{
    identificado: boolean;
    ficha: Record<string, unknown> & { filhos: Array<{ nome: string; data_nascimento: string | null }> };
    congregacoes: Array<{ value: string; label: string }>;
    congregacao_padrao: string;
    opcoes: {
        sexos: Array<{ value: string; label: string }>;
        estados_civis: Array<{ value: string; label: string }>;
        escolaridades: Array<{ value: string; label: string }>;
    };
}>();

const texto = (campo: string) => (props.ficha[campo] as string | null) ?? '';

const form = useForm({
    congregacao_id: texto('congregacao_id') || props.congregacao_padrao,
    nome: texto('nome'),
    sexo: texto('sexo'),
    estado_civil: texto('estado_civil'),
    data_nascimento: texto('data_nascimento'),
    natural_de: texto('natural_de'),
    nome_pai: texto('nome_pai'),
    nome_mae: texto('nome_mae'),
    endereco: texto('endereco'),
    bairro: texto('bairro'),
    cidade: texto('cidade'),
    estado: texto('estado'),
    cep: texto('cep'),
    telefone_residencial: texto('telefone_residencial'),
    celular: texto('celular'),
    email: texto('email'),
    ocupacao_principal: texto('ocupacao_principal'),
    empresa: texto('empresa'),
    telefone_empresa: texto('telefone_empresa'),
    endereco_empresa: texto('endereco_empresa'),
    escolaridade: texto('escolaridade'),
    curso_formacao: texto('curso_formacao'),
    batismo_data: texto('batismo_data'),
    batismo_igreja: texto('batismo_igreja'),
    batismo_cidade: texto('batismo_cidade'),
    batismo_estado: texto('batismo_estado'),
    igreja_anterior_nome: texto('igreja_anterior_nome'),
    igreja_anterior_cidade: texto('igreja_anterior_cidade'),
    igreja_anterior_estado: texto('igreja_anterior_estado'),
    preferencia_esporte: texto('preferencia_esporte'),
    preferencia_comida: texto('preferencia_comida'),
    preferencia_leitura: texto('preferencia_leitura'),
    talentos: texto('talentos'),
    conjuge_nome: texto('conjuge_nome'),
    conjuge_escolaridade: texto('conjuge_escolaridade'),
    conjuge_profissao: texto('conjuge_profissao'),
    conjuge_religiao: texto('conjuge_religiao'),
    data_casamento: texto('data_casamento'),
    pertence_pg: Boolean(props.ficha.pertence_pg),
    pg_qual: texto('pg_qual'),
    motivo_escolha_ibpaz: texto('motivo_escolha_ibpaz'),
    filhos: [...props.ficha.filhos],
    foto: null as File | null,
    consentimento: false,
});

const ETAPAS = [
    'Identificação',
    'Contato e endereço',
    'Família',
    'Vida na igreja',
    'Foto',
    'Confirmação',
] as const;

const etapa = ref(0);
const ultima = computed(() => etapa.value === ETAPAS.length - 1);

function avancar() {
    if (etapa.value < ETAPAS.length - 1) etapa.value++;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function voltar() {
    if (etapa.value > 0) etapa.value--;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function adicionarFilho() {
    form.filhos.push({ nome: '', data_nascimento: null });
}

function removerFilho(indice: number) {
    form.filhos.splice(indice, 1);
}

function selecionarFoto(evento: Event) {
    const alvo = evento.target as HTMLInputElement;
    form.foto = alvo.files?.[0] ?? null;
}

function enviar() {
    // `forceFormData` porque a ficha carrega arquivo.
    form.post(preCadastro.enviar().url, { forceFormData: true });
}
</script>

<template>
    <Head title="Ficha de pré-cadastro" />

    <PublicoLayout
        titulo="Ficha de pré-cadastro"
        :descricao="`Etapa ${etapa + 1} de ${ETAPAS.length} — ${ETAPAS[etapa]}`"
    >
        <p v-if="!identificado" class="mb-6 rounded-xl border p-4 text-sm text-muted-foreground">
            Já é membro e seus dados não apareceram? Volte e confira a data de nascimento.
            <a :href="preCadastro.inicio().url" class="underline">Tentar de novo</a>.
        </p>

        <AlertError v-if="Object.keys(form.errors).length > 0" class="mb-4"
            message="Confira os campos destacados antes de enviar." />

        <form class="adm-card space-y-6 p-6" @submit.prevent="ultima ? enviar() : avancar()">
            <SecaoFicha v-show="etapa === 0" titulo="Identificação">
                <div>
                    <label class="field-label">CPF</label>
                    <!-- Somente leitura: o CPF gravado vem da sessão, não deste campo. -->
                    <input class="field-input" :value="formatarCpf(ficha.cpf as string)" disabled />
                </div>
                <CampoTexto v-model="form.nome" label="Nome completo" :error="form.errors.nome" required />
                <CampoSelect v-model="form.sexo" label="Sexo" :opcoes="opcoes.sexos" permitir-vazio :error="form.errors.sexo" />
                <CampoSelect v-model="form.estado_civil" label="Estado civil" :opcoes="opcoes.estados_civis" permitir-vazio :error="form.errors.estado_civil" />
                <CampoData v-model="form.data_nascimento" label="Data de nascimento" :error="form.errors.data_nascimento" />
                <CampoTexto v-model="form.natural_de" label="Natural de" :error="form.errors.natural_de" />
                <CampoTexto v-model="form.nome_pai" label="Nome do pai" :error="form.errors.nome_pai" />
                <CampoTexto v-model="form.nome_mae" label="Nome da mãe" :error="form.errors.nome_mae" />
            </SecaoFicha>

            <SecaoFicha v-show="etapa === 1" titulo="Contato e endereço">
                <CampoTexto v-model="form.celular" label="Celular" :error="form.errors.celular" />
                <CampoTexto v-model="form.telefone_residencial" label="Telefone" :error="form.errors.telefone_residencial" />
                <CampoTexto v-model="form.email" label="E-mail" :error="form.errors.email" />
                <CampoTexto v-model="form.endereco" label="Endereço" :error="form.errors.endereco" />
                <CampoTexto v-model="form.bairro" label="Bairro" :error="form.errors.bairro" />
                <CampoTexto v-model="form.cidade" label="Cidade" :error="form.errors.cidade" />
                <CampoSelect v-model="form.estado" label="UF" :opcoes="UNIDADES_FEDERATIVAS" permitir-vazio :error="form.errors.estado" />
                <CampoTexto v-model="form.cep" label="CEP" :error="form.errors.cep" />
                <CampoTexto v-model="form.ocupacao_principal" label="Ocupação" :error="form.errors.ocupacao_principal" />
                <CampoTexto v-model="form.empresa" label="Empresa" :error="form.errors.empresa" />
                <CampoSelect v-model="form.escolaridade" label="Escolaridade" :opcoes="opcoes.escolaridades" permitir-vazio :error="form.errors.escolaridade" />
                <CampoTexto v-model="form.curso_formacao" label="Curso de formação" :error="form.errors.curso_formacao" />
            </SecaoFicha>

            <SecaoFicha v-show="etapa === 2" titulo="Família">
                <CampoTexto v-model="form.conjuge_nome" label="Nome do cônjuge" :error="form.errors.conjuge_nome" />
                <CampoTexto v-model="form.conjuge_profissao" label="Profissão do cônjuge" :error="form.errors.conjuge_profissao" />
                <CampoTexto v-model="form.conjuge_religiao" label="Religião do cônjuge" :error="form.errors.conjuge_religiao" />
                <CampoData v-model="form.data_casamento" label="Data do casamento" :error="form.errors.data_casamento" />

                <div class="sm:col-span-2">
                    <h3 class="field-label">Filhos</h3>

                    <div v-for="(filho, i) in form.filhos" :key="i" class="mt-2 flex gap-2">
                        <input v-model="filho.nome" class="field-input" placeholder="Nome" />
                        <input v-model="filho.data_nascimento" class="field-input" type="date" />
                        <button type="button" class="btn-ghost" @click="removerFilho(i)">Remover</button>
                    </div>

                    <button type="button" class="btn-ghost mt-2" @click="adicionarFilho">
                        Adicionar filho
                    </button>
                </div>
            </SecaoFicha>

            <SecaoFicha v-show="etapa === 3" titulo="Vida na igreja">
                <div class="sm:col-span-2">
                    <label class="field-label">Congregação que você frequenta</label>
                    <SearchableSelect v-model="form.congregacao_id" :options="congregacoes" />
                    <InputError :message="form.errors.congregacao_id" />
                </div>
                <CampoData v-model="form.batismo_data" label="Data do batismo" :error="form.errors.batismo_data" />
                <CampoTexto v-model="form.batismo_igreja" label="Igreja onde foi batizado" :error="form.errors.batismo_igreja" />
                <CampoTexto v-model="form.batismo_cidade" label="Cidade do batismo" :error="form.errors.batismo_cidade" />
                <CampoSelect v-model="form.batismo_estado" label="UF do batismo" :opcoes="UNIDADES_FEDERATIVAS" permitir-vazio :error="form.errors.batismo_estado" />
                <CampoTexto v-model="form.igreja_anterior_nome" label="Igreja anterior" :error="form.errors.igreja_anterior_nome" />
                <CampoTexto v-model="form.igreja_anterior_cidade" label="Cidade da igreja anterior" :error="form.errors.igreja_anterior_cidade" />

                <div class="sm:col-span-2">
                    <CheckboxField v-model="form.pertence_pg" label="Participo de um PG (Pequeno Grupo)" />
                </div>
                <CampoTexto v-show="form.pertence_pg" v-model="form.pg_qual" label="Qual PG" :error="form.errors.pg_qual" />

                <CampoTexto v-model="form.preferencia_esporte" label="Esporte preferido" :error="form.errors.preferencia_esporte" />
                <CampoTexto v-model="form.preferencia_comida" label="Comida preferida" :error="form.errors.preferencia_comida" />
                <CampoTexto v-model="form.preferencia_leitura" label="Leitura preferida" :error="form.errors.preferencia_leitura" />
                <CampoArea v-model="form.talentos" label="Talentos e dons" :error="form.errors.talentos" />
                <CampoArea v-model="form.motivo_escolha_ibpaz" label="Por que escolheu a IBPaz" :error="form.errors.motivo_escolha_ibpaz" />
            </SecaoFicha>

            <SecaoFicha v-show="etapa === 4" titulo="Foto">
                <div class="sm:col-span-2">
                    <label class="field-label" for="foto">Foto (opcional)</label>
                    <input
                        id="foto"
                        type="file"
                        class="field-input"
                        accept="image/jpeg,image/png,image/webp"
                        @change="selecionarFoto"
                    />
                    <InputError :message="form.errors.foto" />
                    <p class="mt-2 text-xs text-muted-foreground">
                        JPG, PNG ou WEBP, até 4 MB. A imagem é reprocessada pelo servidor e
                        reduzida — dados embutidos no arquivo, como localização, não são guardados.
                    </p>
                </div>
            </SecaoFicha>

            <SecaoFicha v-show="etapa === 5" titulo="Confirmação">
                <div class="sm:col-span-2 space-y-4">
                    <p class="text-sm">
                        Ao enviar, sua ficha vai para a secretaria da igreja, que confere os dados
                        antes de incluí-la no cadastro de membros. Você não precisa fazer mais nada.
                    </p>

                    <CheckboxField
                        v-model="form.consentimento"
                        label="Concordo com o uso dos meus dados"
                        description="Os dados desta ficha são usados apenas para o cadastro de membros da IBPaz e para a comunicação da igreja com você. A qualquer momento é possível pedir correção ou exclusão à secretaria."
                        :error="form.errors.consentimento"
                    />
                </div>
            </SecaoFicha>

            <div class="flex items-center justify-between gap-3 border-t pt-4">
                <button v-if="etapa > 0" type="button" class="btn-ghost" @click="voltar">Voltar</button>
                <span v-else />

                <button type="submit" class="btn-primary" :disabled="form.processing">
                    {{ ultima ? 'Enviar ficha' : 'Continuar' }}
                </button>
            </div>
        </form>
    </PublicoLayout>
</template>
```

> **Conferir ao implementar:** os nomes reais das props de `SecaoFicha`, `CampoTexto`, `CampoSelect`, `CampoData` e `CampoArea`, copiando do uso em `resources/js/components/ficha/FichaDadosPessoais.vue`. O plano usa `label`/`opcoes`/`error`/`permitir-vazio`; a fonte da verdade é o componente. Conferir também se `UNIDADES_FEDERATIVAS` já está no formato `{value,label}` — se for lista de strings, mapear.

- [ ] **Step 4: Criar o recibo**

`resources/js/pages/Publico/PreCadastro/Recibo.vue`:

```vue
<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CheckCircle2 } from 'lucide-vue-next';
import PublicoLayout from '@/layouts/PublicoLayout.vue';

defineProps<{ protocolo: string }>();
</script>

<template>
    <Head title="Ficha enviada" />

    <PublicoLayout titulo="Ficha enviada">
        <div class="adm-card p-8 text-center">
            <CheckCircle2 class="mx-auto size-12 text-emerald-500" />

            <p class="mt-4 text-lg font-medium">Recebemos sua ficha.</p>

            <p class="mt-2 text-muted-foreground">
                A secretaria da igreja vai conferir os dados antes de incluir seu cadastro.
                Guarde o número abaixo caso precise falar com ela.
            </p>

            <p class="adm-eyebrow mt-6">Protocolo</p>
            <p class="text-2xl font-semibold tracking-wide">{{ protocolo }}</p>
        </div>
    </PublicoLayout>
</template>
```

- [ ] **Step 5: Gerar rotas, conferir tipos e build**

```bash
"$PHP" artisan wayfinder:generate
npm run types:check && npm run lint:check && npm run format:check && npm run build
```

- [ ] **Step 6: Passar pelo fluxo de ponta a ponta**

Com o servidor local no ar, abrir `/pre-cadastro` e testar os três caminhos:

1. CPF de alguém importado, **com a data certa** → ficha preenchida
2. O mesmo CPF, **com data errada** → ficha em branco, indistinguível de CPF novo
3. CPF que não existe → ficha em branco

Enviar uma ficha com foto, conferir o recibo, e abrir `/pre-cadastros` autenticado para ver a proposta na fila com a foto.

- [ ] **Step 7: Rodar a suíte e commitar**

```bash
composer test
git add resources/js/layouts/PublicoLayout.vue resources/js/pages/Publico
git commit -m "feat(pre-cadastro): telas publicas de identificacao, ficha em etapas e recibo"
```

---

## Task 16: Documentação e fechamento

**Files:**
- Modify: `docs/modulos.md`, `docs/rotas-e-permissoes.md`, `docs/banco-de-dados.md`, `docs/seguranca.md`, `docs/manual-usuario.md`
- Modify: `Obsidian/Desenvolvimento/ibpaz/{visao-geral,banco-de-dados,modulos-e-regras-de-negocio,frontend-vue,arquitetura-e-permissoes}.md`

**Interfaces:**
- Consumes: tudo.
- Produces: nada de código.

**Regra do `CLAUDE.md`:** as notas do Obsidian se **acrescentam**, nunca se reescrevem. Achar a seção certa e somar; se não couber em nota existente, criar nota nova na pasta do app.

- [ ] **Step 1: Rodar a verificação completa**

```bash
composer test
npm run types:check && npm run lint:check && npm run format:check && npm run build
composer audit && npm audit --audit-level=high
```

Tudo precisa passar. **Colar a saída real no relatório final** — não afirmar que passou sem mostrar.

- [ ] **Step 2: Conferir que nenhuma planilha entrou no git**

```bash
git status --porcelain --ignored | grep -i ficha
git log --stat --all | grep -i "\.xls" || echo "nenhum .xls versionado"
```

Esperado: os `.xls` aparecem como **ignorados**, e nenhum commit os contém. São dados pessoais de 740 pessoas.

- [ ] **Step 3: Atualizar `docs/`**

- `docs/modulos.md` — seção "Pré-cadastros": o que é a fila, as duas origens, o que aprovar e recusar fazem, a aprovação em lote.
- `docs/rotas-e-permissoes.md` — as 6 rotas internas (`pre-cadastros.*`) com o middleware de cada uma, as 5 rotas públicas (`pre-cadastro.*`) com os limitadores, e a linha do módulo na matriz de papéis.
- `docs/banco-de-dados.md` — `pre_cadastros` e `pre_cadastro_filhos`; as colunas novas em `membros` e `candidatos_batismo`; `membros.sexo` agora nullable; **explicar o `cpf_pendente`**, que é a parte não óbvia do schema.
- `docs/seguranca.md` — seção nova "Superfície pública": por que a resposta da identificação é indistinguível, os limitadores, a re-encodificação da foto, o consentimento LGPD, e o risco residual (quem souber um CPF com proposta pendente pode sobrescrevê-la; o dano é limitado porque a proposta vai para aprovação humana e o limite é 3 envios/hora por IP).
- `docs/manual-usuario.md` — como divulgar o link, como aprovar uma ficha, como aprovar em lote, o que fazer quando aparece conflito de CPF, e o que significa o protocolo que a pessoa recebe.

- [ ] **Step 4: Atualizar as notas do Obsidian**

Em `Obsidian/Desenvolvimento/ibpaz/`, **acrescentando**:

- `visao-geral.md` — linha nova na tabela de etapas (Etapa 12 — Pré-cadastro e link público) e um parágrafo curto registrando a decisão de abrir a primeira superfície pública de um sistema que nasceu fechado, com o link para a spec.
- `banco-de-dados.md` — as duas tabelas novas, as colunas novas, o `cpf_pendente` e o `sexo` nullable com o motivo.
- `modulos-e-regras-de-negocio.md` — o fluxo importação → fila → aprovação, o comando artisan, as regras de idempotência por CPF e a checagem anti-duplicata na aprovação.
- `frontend-vue.md` — as telas novas, o `PublicoLayout`, e o registro de que o `CheckboxField` **foi propagado do alugia** (fechando a pendência que o `CLAUDE.md` de `Aplicativos/` aponta).
- `arquitetura-e-permissoes.md` — o módulo `pre-cadastros` no catálogo, quem recebe o quê, e o fato de `routes/publico.php` ser o único arquivo de rotas sem `auth`.

- [ ] **Step 5: Fechar a pendência de propagação no `CLAUDE.md`**

Em `d:/e2aDigital/Aplicativos/CLAUDE.md`, na seção "Regra dos Checkboxes", o callout de pendência cita `ibpaz` e `newe2afoods`. Como o ibpaz passou a ter o componente, atualizar o callout para citar **apenas** `newe2afoods`.

> Não mexer na pendência do `RadioField` — ele continua só no alugia; este trabalho não precisou dele.

- [ ] **Step 6: Rodar a importação de verdade**

Decisão do usuário, não do implementador. Antes de rodar sem `--dry-run` em qualquer ambiente com dados reais, **perguntar** e confirmar que existe backup do banco.

```bash
"$PHP" artisan ibpaz:importar-fichas storage/app/private/ficha-1.xls storage/app/private/ficha-2.xls --dry-run
# só depois da confirmação:
"$PHP" artisan ibpaz:importar-fichas storage/app/private/ficha-1.xls storage/app/private/ficha-2.xls
```

- [ ] **Step 7: Commit final**

```bash
git add docs Obsidian ../CLAUDE.md
git commit -m "docs(pre-cadastro): documentacao tecnica, manual e notas do Obsidian"
```

- [ ] **Step 8: Relatar**

Relatar ao usuário, com a saída real dos comandos: total de testes, resultado do PHPStan e do Pint, número de fichas importadas no `--dry-run`, e a lista nominal dos casos que precisam de conferência manual (2 sem CPF, 1 data inválida, telefones descartados). Lembrar que `git push` e o merge `dev` → `main` **exigem confirmação** e não foram feitos.
