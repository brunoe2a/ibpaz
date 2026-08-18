import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import SearchableSelect from './SearchableSelect.vue';
import SimpleSelect from './SimpleSelect.vue';

/**
 * A caixa de busca aparece pela contagem de opções, não pelo nome do
 * componente escolhido. O limite (`LIMITE_BUSCA`) vive no `SearchableSelect`;
 * o `SimpleSelect` é o mesmo componente por baixo.
 *
 * O painel é teleportado para o `body`, então as buscas do DOM são feitas no
 * documento, e não dentro do wrapper.
 */
const opcoes = (quantidade: number) =>
    Array.from({ length: quantidade }, (_, i) => ({
        value: String(i),
        label: `Opção ${i}`,
    }));

const temCaixaDeBusca = () =>
    document.querySelector('input[placeholder="Pesquisar..."]') !== null;

const abrirPainel = async (wrapper: { find: (s: string) => { trigger: (e: string) => Promise<void> } }) => {
    await wrapper.find('button').trigger('click');
    await nextTick();
};

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('SimpleSelect', () => {
    it('não mostra a busca quando a lista cabe no limite', async () => {
        const wrapper = mount(SimpleSelect, {
            props: { modelValue: '', options: opcoes(6) },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(false);
        wrapper.unmount();
    });

    it('mostra a busca quando a lista passa do limite', async () => {
        const wrapper = mount(SimpleSelect, {
            props: { modelValue: '', options: opcoes(7) },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(true);
        wrapper.unmount();
    });

    it('respeita searchable=false mesmo numa lista longa', async () => {
        const wrapper = mount(SimpleSelect, {
            props: { modelValue: '', options: opcoes(12), searchable: false },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(false);
        wrapper.unmount();
    });
});

describe('SearchableSelect', () => {
    /**
     * Antes deste comportamento o `searchable` vinha com default `true`, e uma
     * lista curta vinda do banco exibia uma caixa de pesquisa inútil.
     */
    it('não mostra a busca quando a lista cabe no limite', async () => {
        const wrapper = mount(SearchableSelect, {
            props: { modelValue: '', options: opcoes(6) },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(false);
        wrapper.unmount();
    });

    it('mostra a busca quando a lista passa do limite', async () => {
        const wrapper = mount(SearchableSelect, {
            props: { modelValue: '', options: opcoes(7) },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(true);
        wrapper.unmount();
    });

    it('respeita searchable=true mesmo numa lista curta', async () => {
        const wrapper = mount(SearchableSelect, {
            props: { modelValue: '', options: opcoes(3), searchable: true },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(true);
        wrapper.unmount();
    });

    /**
     * A opção vazia é uma linha a mais no painel, mas não é um item
     * pesquisável — por isso não entra na contagem.
     */
    it('não conta a opção vazia do allowEmpty para o limite', async () => {
        const wrapper = mount(SearchableSelect, {
            props: {
                modelValue: '',
                options: opcoes(6),
                allowEmpty: true,
                emptyLabel: 'Todos',
            },
            attachTo: document.body,
        });

        await abrirPainel(wrapper);

        expect(temCaixaDeBusca()).toBe(false);
        wrapper.unmount();
    });
});
