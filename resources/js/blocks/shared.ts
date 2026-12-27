import * as cva from 'class-variance-authority';
import * as clsx from 'clsx';
import * as React from 'react';
import * as jsx from 'react/jsx-runtime';
import * as actions from '@/blocks/actions';
import * as canvas from '@/blocks/canvas';
import * as movement from '@/blocks/movement';
import * as blockForm from '@/lib/block-form';
import * as blockImage from '@/lib/block-image';
import * as blockText from '@/lib/block-text';
import * as consent from '@/lib/consent';
import * as measure from '@/lib/measure';
import * as own from '@/lib/own';
import * as safeUrl from '@/lib/safe-url';
import * as useNow from '@/lib/use-now';
import * as utils from '@/lib/utils';

type Module = Record<string, unknown>;

const here: Record<string, Module> = {
    react: React,
    'react/jsx-runtime': jsx,
    clsx,
    'class-variance-authority': cva,
    '@/blocks/actions': actions,
    '@/blocks/canvas': canvas,
    '@/blocks/movement': movement,
    '@/lib/block-form': blockForm,
    '@/lib/block-image': blockImage,
    '@/lib/block-text': blockText,
    '@/lib/consent': consent,
    '@/lib/measure': measure,
    '@/lib/own': own,
    '@/lib/safe-url': safeUrl,
    '@/lib/use-now': useNow,
    '@/lib/utils': utils,
};

/** Read only for a block that imports them. */
const elsewhere: Record<string, () => Promise<Module>> = {
    // shortcut: all the icons for the one that a block uses, about 134 KB compressed. Put the drawing of an icon in the built file when that matters.
    'lucide-react': () => import('lucide-react'),
    ...Object.fromEntries(
        Object.entries(
            import.meta.glob<Module>([
                '../components/ui/*.{ts,tsx}',
                '!../components/ui/sidebar.tsx',
            ]),
        ).map(([file, load]) => [
            file.replace(/^\.\./, '@').replace(/\.tsx?$/, ''),
            load,
        ]),
    ),
};

/** Whether a block can import this. */
export const isShared = (name: string) =>
    Object.hasOwn(here, name) || Object.hasOwn(elsewhere, name);

/**
 * The modules of this page for a block that was built apart: the same React and the same helpers, so that its hooks work and the context of the
 * engine reaches it. They are what source-rules.mjs lets a block import, and nothing else.
 */
export async function share(names: string[]) {
    const found = new Map(
        await Promise.all(
            names.map(async (name) => {
                if (!isShared(name)) {
                    throw new Error(`A block cannot import "${name}".`);
                }

                const module = Object.hasOwn(here, name)
                    ? here[name]
                    : await elsewhere[name]();

                // As the code of esbuild knows a module of ES, whose "default" is what the block means by it.
                return [name, { ...module, __esModule: true }] as const;
            }),
        ),
    );

    return (name: string) => found.get(name);
}
