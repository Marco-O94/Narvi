import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny, fontsource } from 'laravel-vite-plugin/fonts';
import { build, defineConfig, lazyPlugins } from 'vite-plus';
import type { Plugin } from 'vite-plus';

// laravel-vite-plugin refuses to start a server where CI, Forge, Vapor or Envoyer set their variables, and the tests
// need one.
if (process.env.VITEST) {
    process.env.LARAVEL_BYPASS_ENV_CHECK = '1';
}

/**
 * laravel-vite-plugin writes one @font-face rule for the .woff2 file of a weight and then the same rule for the .woff one. The
 * last wins, so browsers would download the larger file. Every browser that can show this site reads .woff2.
 */
function onlyWoff2(): Plugin {
    return {
        name: 'narvi:only-woff2',
        apply: 'build',
        enforce: 'post',
        generateBundle: {
            order: 'post',
            handler(_, bundle) {
                const text = bundle['fonts-manifest.json'];

                if (text?.type !== 'asset') {
                    return;
                }

                const manifest = JSON.parse(String(text.source)) as {
                    style: {
                        file: string;
                        familyStyles: Record<string, string>;
                    };
                    families: Record<
                        string,
                        {
                            variants: Record<
                                string,
                                { files: { file: string; format: string }[] }
                            >;
                        }
                    >;
                };
                const withoutWoff = (css: string) =>
                    css.replace(
                        /@font-face \{[^}]*format\("woff"\)[^}]*\}\s*/g,
                        '',
                    );
                const { familyStyles, file } = manifest.style;

                for (const alias of Object.keys(familyStyles)) {
                    familyStyles[alias] = withoutWoff(familyStyles[alias]);
                }

                for (const { variants } of Object.values(manifest.families)) {
                    for (const variant of Object.values(variants)) {
                        for (const font of variant.files) {
                            if (font.format === 'woff') {
                                delete bundle[font.file];
                            }
                        }

                        variant.files = variant.files.filter(
                            ({ format }) => format !== 'woff',
                        );
                    }
                }

                const css = bundle[file];

                if (css?.type === 'asset') {
                    css.source = withoutWoff(String(css.source));
                }

                text.source = JSON.stringify(manifest, null, 2);
            },
        },
    };
}

/**
 * "virtual:narvi-preview" is the text of blocks/preview-runtime.tsx and of all that it imports, as one file: the frame that shows a block with code
 * has no network to read a second one.
 */
function previewRuntime(): Plugin {
    const scripts = `${import.meta.dirname}/resources/js`;

    return {
        name: 'narvi:preview-runtime',
        resolveId: (id) =>
            id === 'virtual:narvi-preview' ? `\0${id}` : undefined,
        async load(id) {
            if (id !== '\0virtual:narvi-preview') {
                return;
            }

            const result = await build({
                configFile: false,
                logLevel: 'error',
                publicDir: false,
                resolve: { alias: { '@': scripts } },
                build: {
                    write: false,
                    rollupOptions: {
                        input: `${scripts}/blocks/preview-runtime.tsx`,
                        output: { codeSplitting: false },
                    },
                },
            });
            const [{ output }] = [result].flat() as {
                output: { code?: string }[];
            }[];

            return `export default ${JSON.stringify(output[0].code)}`;
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            // A release builds in build/<version>: see App\Narvi::buildDirectory().
            buildDirectory: process.env.NARVI_BUILD_DIRECTORY ?? 'build',
            refresh: true,
            // Not for the tests: when their server stops, the plugin deletes public/fonts-manifest.dev.json, which is that of the
            // development server, and every page loses its fonts until that one starts again.
            fonts: process.env.VITEST
                ? []
                : [
                      bunny('Instrument Sans', {
                          weights: [400, 500, 600],
                      }),
                      // The other fonts of App\Theme. Their alias is the name there: "Source Serif 4" is source-serif-4.
                      ...[
                          'Inter',
                          'Figtree',
                          'Manrope',
                          'Space Grotesk',
                          'Fraunces',
                          'Source Serif 4',
                          'Playfair Display',
                          'DM Sans',
                          'Plus Jakarta Sans',
                          'Outfit',
                          'IBM Plex Sans',
                          'Newsreader',
                          'Lora',
                          'Cormorant Garamond',
                          'DM Serif Display',
                          'JetBrains Mono',
                      ].map((family) =>
                          fontsource(family, {
                              weights:
                                  family === 'DM Serif Display'
                                      ? [400]
                                      : [400, 500, 600],
                              subsets: ['latin', 'latin-ext'],
                              // Only the pages that use one download it.
                              preload: false,
                              optimizedFallbacks: false,
                          }),
                      ),
                  ],
        }),
        onlyWoff2(),
        previewRuntime(),
        // The renderer listens on every address by default, and whoever reaches it can stop it.
        inertia({ ssr: { host: '127.0.0.1' } }),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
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
            // Written by boost:update.
            '.claude/skills/**',
            'AGENTS.md',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            // Written by narvi:make:block and by agents; narvi:verify is their check.
            'blocks/**/*.json',
            'modules/*/blocks/**/*.json',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
