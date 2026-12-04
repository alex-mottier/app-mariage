import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, lazyPlugins } from 'vite-plus';
import legacyEnglish from './resources/js/i18n/legacy-english.json' with { type: 'json' };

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
                  inertia(),
                  react({ compiler: true }),
                  tailwindcss(),
                  wayfinder({
                      formVariants: true,
                  }),
              ],
    ),
    test: {
        include: ['resources/js/**/*.test.ts'],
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
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
