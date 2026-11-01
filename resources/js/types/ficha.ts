import type { OpcaoSelect } from '@/components/ficha/CampoSelect.vue';

/**
 * Blocos comuns às fichas do IBPaz.
 *
 * A ficha de membro e a ficha de batismo pedem exatamente os mesmos dados
 * pessoais, profissionais e de família — a ficha física é a mesma nesses
 * trechos. Tipar isso num lugar só é o que permite os componentes
 * `FichaDadosPessoais`/`FichaDadosProfissionais`/`FichaFamilia` servirem às
 * duas telas sem cópia.
 */

export type FilhoDaFicha = {
    nome: string;
    data_nascimento: string | null;
    /** Ficha do filho, quando ele também é membro. */
    filho_membro_id?: number | null;
    /** Marcado: não pergunta nem cadastra. Só vale na tela. */
    nao_membro?: boolean;
    /** Dados básicos da ficha que nasce ao salvar. */
    cadastro?: {
        sexo: string | null;
        celular: string | null;
        email: string | null;
    } | null;
};

export type BlocoDadosPessoais = {
    nome: string;
    cpf: string | null;
    sexo: string;
    estado_civil: string | null;
    data_nascimento: string | null;
    natural_de: string | null;
    nome_pai: string | null;
    nome_mae: string | null;
    endereco: string | null;
    bairro: string | null;
    cidade: string | null;
    estado: string | null;
    cep: string | null;
    telefone_residencial: string | null;
    celular: string | null;
    email: string | null;
};

export type BlocoDadosProfissionais = {
    ocupacao_principal: string | null;
    empresa: string | null;
    telefone_empresa: string | null;
    endereco_empresa: string | null;
    escolaridade: string | null;
    curso_formacao: string | null;
};

export type BlocoFamilia = {
    estado_civil: string | null;
    conjuge_nome: string | null;
    /** Vínculo com a ficha do cônjuge, quando ele também é membro. */
    conjuge_membro_id: number | null;
    /** Marcado: o nome digitado não vira ficha de membro. */
    conjuge_nao_membro?: boolean;
    conjuge_escolaridade: string | null;
    conjuge_profissao: string | null;
    conjuge_religiao: string | null;
    data_casamento: string | null;
    filhos: FilhoDaFicha[];
};

/** Opções de select que o backend manda para as fichas. */
export type OpcoesDaFicha = {
    sexos: OpcaoSelect[];
    estados_civis: OpcaoSelect[];
    escolaridades: OpcaoSelect[];
    formas_entrada: OpcaoSelect[];
    status: OpcaoSelect[];
    /** PGs em atividade, pelo nome. */
    pgs?: OpcaoSelect[];
    /**
     * Cargo eclesiástico — só a ficha de membro pergunta isso. A ficha de
     * batismo não envia esta chave nem lê `opcoes.cargos`: o campo mora só em
     * `Membros/Form.vue`, fora do bloco `FichaDadosPessoais` compartilhado.
     */
    cargos: OpcaoSelect[];
    /** Membros disponíveis para vínculo (hoje: cônjuge). */
    membros: OpcaoSelect[];
};

/** Erros de validação do Inertia, no formato `campo => mensagem`. */
export type ErrosDaFicha = Partial<Record<string, string>>;

/** Máscaras usadas nas fichas — um lugar só para não divergirem entre telas. */
export const MASCARA_CEP = '#####-###';
export const MASCARA_TELEFONE = ['(##) ####-####', '(##) #####-####'];
