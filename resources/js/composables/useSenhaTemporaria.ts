import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted } from 'vue';
import { useSwal } from '@/composables/useSwal';

/**
 * A senha temporária chega por flash e é mostrada uma única vez: depois disso
 * ela não existe em lugar nenhum além da anotação de quem a recebeu.
 * (O flash `toast` genérico é tratado globalmente em lib/flashToast.ts.)
 */
export function useSenhaTemporaria(): void {
    const { alertInfo } = useSwal();
    let pararDeOuvirFlash: (() => void) | undefined;

    onMounted(() => {
        pararDeOuvirFlash = router.on('flash', (evento) => {
            const flash = (evento as CustomEvent).detail?.flash;
            const dados = flash?.senha_temporaria as
                { usuario: string; senha: string } | undefined;

            if (!dados) {
                return;
            }

            alertInfo(
                `Senha temporária de ${dados.usuario}`,
                `${dados.senha} — anote agora, ela não será exibida novamente.`,
            );
        });
    });

    onUnmounted(() => pararDeOuvirFlash?.());
}
