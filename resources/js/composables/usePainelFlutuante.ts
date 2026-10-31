import { onMounted, onUnmounted, ref } from 'vue';
import type { Ref } from 'vue';

const ESPACO = 6;
const MARGEM_DA_TELA = 8;

type Opcoes = {
    alturaEstimada: number;
    alturaMinima: number;
    /** Largura fixa do painel. Sem ela, o painel acompanha o gatilho. */
    largura?: number;
};

/**
 * Posição de um painel teleportado para o `body`.
 *
 * Dentro de um container com `overflow-hidden` (o `Modal`, as tabelas em
 * `.adm-card`), um painel `absolute` sai cortado. Teleportado, ele escapa do
 * recorte, mas perde a referência do gatilho: quem o posiciona é esta função,
 * abrindo para cima quando falta espaço embaixo.
 */
export function usePainelFlutuante(
    aberto: Ref<boolean>,
    gatilho: Ref<HTMLElement | null>,
    painel: Ref<HTMLElement | null>,
    opcoes: Opcoes,
) {
    const estilo = ref<Record<string, string>>({});

    function atualizar(): void {
        if (!gatilho.value) {
            return;
        }

        const r = gatilho.value.getBoundingClientRect();
        const altura = painel.value?.offsetHeight || opcoes.alturaEstimada;
        const espacoAbaixo = window.innerHeight - r.bottom - ESPACO;
        const espacoAcima = r.top - ESPACO;
        const paraCima = espacoAbaixo < altura && espacoAcima > espacoAbaixo;
        const largura = opcoes.largura ?? r.width;

        // Painel de largura fixa pode ser maior que o gatilho e passar da borda.
        const esquerda = Math.max(
            MARGEM_DA_TELA,
            Math.min(r.left, window.innerWidth - largura - MARGEM_DA_TELA),
        );

        estilo.value = {
            left: `${esquerda}px`,
            width: `${largura}px`,
            maxHeight: `${Math.max(opcoes.alturaMinima, paraCima ? espacoAcima : espacoAbaixo)}px`,
            ...(paraCima
                ? { bottom: `${window.innerHeight - r.top + ESPACO}px` }
                : { top: `${r.bottom + ESPACO}px` }),
        };
    }

    function reposicionar(): void {
        if (aberto.value) {
            atualizar();
        }
    }

    onMounted(() => {
        window.addEventListener('scroll', reposicionar, true);
        window.addEventListener('resize', reposicionar);
    });

    onUnmounted(() => {
        window.removeEventListener('scroll', reposicionar, true);
        window.removeEventListener('resize', reposicionar);
    });

    return { estilo, atualizar };
}
