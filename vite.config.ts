import { fileURLToPath } from 'node:url';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins, loadEnv } from 'vite-plus';

const isTest = Boolean(process.env.VITEST);

const env = loadEnv(
    process.env.NODE_ENV ?? 'development',
    process.cwd(),
    'VITE_',
);
const parsedPort = Number(env.VITE_PORT);
const vitePort =
    Number.isInteger(parsedPort) && parsedPort >= 1 && parsedPort <= 65535
        ? parsedPort
        : 5173;

export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    plugins: isTest
        ? [vue()]
        : lazyPlugins(() => [
              laravel({
                  input: ['resources/css/app.css', 'resources/js/app.ts'],
                  refresh: true,
                  fonts: [
                      bunny('Plus Jakarta Sans', {
                          weights: [400, 500, 600, 700],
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
          ]),
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin: `http://127.0.0.1:${vitePort}`,
        cors: {
            origin: /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/,
        },
        hmr: {
            host: '127.0.0.1',
            clientPort: vitePort,
        },
        watch: {
            ignored: ['**/vendor/**'],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
    test: {
        environment: 'happy-dom',
        include: ['resources/js/**/*.test.ts'],
    },
});
