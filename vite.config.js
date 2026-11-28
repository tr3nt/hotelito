import fs from 'node:fs';
import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import vue from '@vitejs/plugin-vue';
import vuetify, { transformAssetUrls } from 'vite-plugin-vuetify';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    // Local HTTPS for https://hotelito.test. Set both paths in .env to enable it;
    // otherwise the dev server runs over plain HTTP (browsers allow it from an HTTPS page on localhost).
    const hasTls = Boolean(
        env.VITE_DEV_SERVER_CERT &&
            env.VITE_DEV_SERVER_KEY &&
            fs.existsSync(env.VITE_DEV_SERVER_CERT) &&
            fs.existsSync(env.VITE_DEV_SERVER_KEY),
    );

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
                fonts: [
                    bunny('Nunito', {
                        weights: [400, 500, 600, 700, 800],
                        optimizedFallbacks: false,
                    }),
                ],
            }),
            vue({ template: { transformAssetUrls } }),
            vuetify({ autoImport: true }),
        ],
        server: {
            ...(hasTls && {
                host: 'hotelito.test',
                https: {
                    cert: fs.readFileSync(env.VITE_DEV_SERVER_CERT),
                    key: fs.readFileSync(env.VITE_DEV_SERVER_KEY),
                },
            }),
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
