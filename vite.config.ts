import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, lazyPlugins } from 'vite-plus';
import { wayfinderCurrentPort } from './resources/js/build/wayfinder-current-port';
import legacyEnglish from './resources/js/i18n/legacy-english.json' with { type: 'json' };

// Port et hôte du serveur SSR, fixés à la compilation du bundle (le plugin Inertia les écrit dans le bundle) : le bundle du
// back-office garde le défaut (13714), celui du site invité est compilé avec 13715 (`pnpm build:ssr:guest`, ADR 005).
const ssrPort = process.env.INERTIA_SSR_PORT
    ? Number(process.env.INERTIA_SSR_PORT)
    : undefined;
const ssrHost = process.env.INERTIA_SSR_HOST || undefined;

/**
 * Puck charge sa police Inter depuis un CDN tiers (`cdn.puck.run`) : une feuille de style injectée à l'exécution, sauf si
 * `no-external.css` est déjà chargé (détection par variable CSS, invérifiable sans navigateur). On retire l'`@import` à la
 * compilation : aucun bundle ne contient plus l'URL, donc aucune requête tierce possible (conformité C, ADR 005).
 */
const puckWithoutCdn = {
    name: 'puck-without-cdn',
    transform(code: string, id: string) {
        if (
            !id.includes('@puckeditor/core') ||
            !code.includes('cdn.puck.run')
        ) {
            return null;
        }

        return {
            code: code.replace(
                /@import\s+"https:\/\/cdn\.puck\.run\/[^"]*";/g,
                '',
            ),
            map: null,
        };
    },
};

export default defineConfig({
    // Vitest (tests JS purs, `vp test run`) n'a besoin d'aucun plugin ; laravel-vite-plugin refuse de se charger en CI.
    plugins: lazyPlugins(() =>
        process.env.VITEST
            ? []
            : [
                  laravel({
                      input: [
                          'resources/css/app.css',
                          'resources/js/app.tsx',
                          'resources/css/guest.css',
                          'resources/js/guest.tsx',
                          'resources/css/admin.css',
                          'resources/js/admin.tsx',
                      ],
                      refresh: true,
                  }),
                  inertia({ ssr: { port: ssrPort, host: ssrHost } }),
                  puckWithoutCdn,
                  wayfinderCurrentPort,
                  react({ compiler: true }),
                  tailwindcss(),
                  wayfinder({
                      formVariants: true,
                  }),
              ],
    ),
    // Sans plugins (Vitest), l'alias `@` que pose laravel-vite-plugin manque : on le remet pour les tests.
    resolve: process.env.VITEST
        ? {
              // Les routes Wayfinder sont générées (et ignorées par git) : les tests utilisent de petits remplaçants.
              alias: [
                  {
                      find: /^@\/actions\/(.*)$/,
                      replacement: new URL(
                          './resources/js/test/actions/$1.ts',
                          import.meta.url,
                      ).pathname,
                  },
                  {
                      find: /^@\/routes\/(.*)$/,
                      replacement: new URL(
                          './resources/js/test/routes/$1.ts',
                          import.meta.url,
                      ).pathname,
                  },
                  {
                      find: /^@\/routes$/,
                      replacement: new URL(
                          './resources/js/test/routes/index.ts',
                          import.meta.url,
                      ).pathname,
                  },
                  {
                      find: '@',
                      replacement: new URL('./resources/js', import.meta.url)
                          .pathname,
                  },
              ],
          }
        : undefined,
    test: {
        include: ['resources/js/**/*.test.{ts,tsx}'],
        environment: 'node',
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        plugins: ['react'],
        // i18n (tâche 12) : aucun texte en dur dans le JSX. Les fichiers du kit encore en anglais sont listés (dette).
        rules: { 'react/jsx-no-literals': 'error' },
        overrides: [
            {
                files: legacyEnglish.files,
                rules: { 'react/jsx-no-literals': 'off' },
            },
        ],
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/generated/**',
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
            'CHANGELOG.md',
            '.release-please-manifest.json',
            'composer.json',
            'resources/js/generated/**',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            // JSON Schema généré (scripts/generate-block-schemas.mjs) et fixtures : octet pour octet, pas reformatés.
            'resources/blocks/**',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
