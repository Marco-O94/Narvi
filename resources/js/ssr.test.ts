import type { Plugin } from 'vite-plus';
import { expect, test } from 'vite-plus/test';
import config from '../../vite.config';

test('the renderer of the server listens only on this machine', () => {
    const plugins = (config.plugins ?? []).flat() as unknown as Plugin[];
    const inertia = plugins.find((plugin) => plugin.name === '@inertiajs/vite');
    const transform = inertia!.transform as unknown as (
        code: string,
        id: string,
        options: { ssr: boolean },
    ) => { code: string };

    // What is left of app.tsx when the plugin adds the server to it.
    const { code } = transform(
        "import { createInertiaApp } from '@inertiajs/react';\nvoid createInertiaApp({});",
        'app.tsx',
        { ssr: true },
    );

    expect(code).toMatch(/host"?: ?"127\.0\.0\.1"/);
});
