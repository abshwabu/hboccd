import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/field/style.css',
                'resources/field/main.js',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        vue(),
        tailwindcss(),
        VitePWA({
            registerType: 'autoUpdate',
            scope: '/field/',
            base: '/build/',
            manifest: {
                name: 'Haji Buno OCCD Field App',
                short_name: 'HBOCCD Field',
                description: 'Offline-capable field operations PWA for Haji Buno OCCD ERP',
                start_url: '/field',
                scope: '/field/',
                display: 'standalone',
                theme_color: '#dc2626',
                background_color: '#f8fafc',
            },
            workbox: {
                navigateFallback: null,
            },
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
