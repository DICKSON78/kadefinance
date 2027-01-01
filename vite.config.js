import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

/** The live server does not pack these large files itself, so a packed copy lies beside each (see public/.htaccess). */
const packLarge = () => ({
    name: 'pack-large',
    apply: 'build',
    closeBundle() {
        const folder = 'public/build/assets/';
        readdirSync(folder).filter((name) => /\.(wasm|txt)$/.test(name)).forEach((name) => writeFileSync(`${folder}${name}.gz`, gzipSync(readFileSync(folder + name), { level: 9 })));
    },
});

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/site.js', 'resources/js/meeting/page.js', 'resources/js/writer/index.js'],
            refresh: true,
        }),
        tailwindcss(),
        packLarge(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});