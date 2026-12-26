// @vitest-environment jsdom
import { expect, test, vi } from 'vite-plus/test';

vi.stubGlobal('matchMedia', () => ({
    matches: false,
    addEventListener: () => {},
    removeEventListener: () => {},
}));

test('the panel gives its buttons their icons', async () => {
    const page = {
        component: 'auth/forgot-password',
        url: '/forgot-password',
        version: '',
        flash: {},
        props: { errors: {} },
    };
    document.body.innerHTML = `<script data-page="app" type="application/json">${JSON.stringify(page)}</script><div id="app"></div>`;

    await import('@/app');
    await vi.waitFor(() =>
        expect(
            document.querySelector('button[data-slot=button] svg')?.classList,
        ).toContain('lucide-send'),
    );
});
