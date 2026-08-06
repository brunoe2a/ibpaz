import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    server: {
        /**
         * O servidor de desenvolvimento fica em IPv4, de propósito.
         *
         * Por padrão o Vite escuta em `[::1]` e escreve isso no `public/hot`.
         * A gramática do `Content-Security-Policy` **não aceita endereço IPv6
         * literal** como origem permitida: `http://[::1]:5173` entra na
         * política, mas o browser não consegue casar, e todo asset do dev
         * server é bloqueado. Com `127.0.0.1` a origem é expressável e a CSP
         * funciona igual em desenvolvimento e em produção.
         */
        host: '127.0.0.1',
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ],
});
