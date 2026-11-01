import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import PasswordInput from './PasswordInput.vue';

describe('PasswordInput', () => {
    it('usa o input do design system', () => {
        const wrapper = mount(PasswordInput);

        expect(wrapper.find('input').classes()).toContain('field-input');
    });

    it('comeca escondendo a senha', () => {
        const wrapper = mount(PasswordInput);

        expect(wrapper.find('input').attributes('type')).toBe('password');
        expect(wrapper.find('button').attributes('aria-label')).toBe(
            'Mostrar senha',
        );
    });

    it('aceita v-model', async () => {
        const wrapper = mount(PasswordInput, {
            props: {
                modelValue: 'abc',
                'onUpdate:modelValue': (valor: string | null | undefined) =>
                    wrapper.setProps({ modelValue: valor }),
            },
        });

        expect(wrapper.find('input').element.value).toBe('abc');

        await wrapper.find('input').setValue('nova');

        expect(wrapper.props('modelValue')).toBe('nova');
    });

    it('revela a senha ao clicar e troca o rotulo', async () => {
        const wrapper = mount(PasswordInput);

        await wrapper.find('button').trigger('click');

        expect(wrapper.find('input').attributes('type')).toBe('text');
        expect(wrapper.find('button').attributes('aria-label')).toBe(
            'Ocultar senha',
        );
    });

    it('repassa atributos para o input', () => {
        const wrapper = mount(PasswordInput, {
            attrs: { name: 'password', autocomplete: 'current-password' },
        });

        expect(wrapper.find('input').attributes('name')).toBe('password');
    });

    it('expoe focus() que foca o input nativo', () => {
        const wrapper = mount(PasswordInput, { attachTo: document.body });

        (wrapper.vm as unknown as { focus: () => void }).focus();

        expect(document.activeElement).toBe(wrapper.find('input').element);

        wrapper.unmount();
    });
});
