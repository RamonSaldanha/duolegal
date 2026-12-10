import vue from '@vitejs/plugin-vue';
import autoprefixer from 'autoprefixer';
import laravel from 'laravel-vite-plugin';
import path from 'path';
import tailwindcss from 'tailwindcss';
import { defineConfig, loadEnv, type ServerOptions } from 'vite';

// Para abrir o site pelo Tailscale com o `npm run dev`: TAILSCALE_HOST no .env
// (ex.: ramon.tail3a548c.ts.net) e `tailscale serve --bg --https=5174 http://127.0.0.1:5173`.
// Sem a variável, o Vite fica como sempre.
function tailscaleServer(host: string | undefined): ServerOptions | undefined {
    if (!host) {
        return undefined;
    }

    const port = 5174;

    return {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        origin: `https://${host}:${port}`,
        cors: true,
        allowedHosts: [host],
        hmr: { host, protocol: 'wss', clientPort: port },
    };
}

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    return {
        server: tailscaleServer(env.TAILSCALE_HOST),
        plugins: [
            laravel({
                // public.css: o único arquivo das páginas públicas em Blade (landing, /leis, /estudos)
                input: ['resources/js/app.ts', 'resources/css/public.css'],
                refresh: true,
            }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
        ],
        resolve: {
            alias: {
                '@': path.resolve(__dirname, './resources/js'),
            },
        },
        css: {
            postcss: {
                plugins: [tailwindcss, autoprefixer],
            },
        },
    };
});
