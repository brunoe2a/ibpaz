import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

/**
 * Config isolado de propósito: o `vite.config.ts` do projeto carrega o plugin
 * Wayfinder, que executa `php artisan wayfinder:generate`. Teste de frontend não
 * pode depender de PHP — no CI ele roda antes do build, e na máquina de quem
 * desenvolve o PHP nem está no PATH.
 *
 * Só o plugin `vue` entra aqui, porque sem ele os `.vue` não compilam. Tailwind,
 * Inertia e Laravel ficam de fora: teste de componente não renderiza CSS nem
 * resolve rota.
 */
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    test: {
        // Componente precisa de DOM. Para teste de função pura o ambiente
        // `node` seria suficiente, mas não vale manter dois projetos de teste.
        environment: 'jsdom',
        include: ['resources/js/**/*.test.ts'],
    },
});
