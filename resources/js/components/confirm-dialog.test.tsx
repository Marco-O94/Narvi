// @vitest-environment jsdom
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { RowMenu } from '@/components/row-menu';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);
Element.prototype.scrollIntoView = () => {};

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
    }: {
        children: (state: {
            errors: Record<string, string>;
            processing: boolean;
            getData: () => object;
        }) => ReactNode;
    }) => (
        <form>
            {children({
                errors: { revision: 'Changed.' },
                processing: false,
                getData: () => ({}),
            })}
        </form>
    ),
    usePage: () => ({ flash: {} }),
}));

const settle = () => act(() => new Promise((resolve) => setTimeout(resolve)));
const press = async (key: string) => {
    act(() => {
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key, bubbles: true }),
        );
    });
    await settle();
};

function Row() {
    const [open, setOpen] = useState(false);

    return (
        <>
            <RowMenu label="Actions for About">
                <DropdownMenuItem onSelect={() => setOpen(true)}>
                    Delete
                </DropdownMenuItem>
            </RowMenu>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title="Delete About?"
                description="It goes to the trash."
                confirmLabel="Delete page"
                conflictHint="Reload the page."
                conflictAction={<button type="button">Reload</button>}
                form={{ action: '/', method: 'post' }}
            />
        </>
    );
}

test('a dialog opened from a menu gives the focus back to the menu', async () => {
    const container = document.createElement('div');
    document.body.append(container);
    act(() => createRoot(container).render(<Row />));

    const menu = container.querySelector('button')!;
    menu.focus();
    await press('Enter');
    act(() =>
        document.querySelector<HTMLElement>('[role="menuitem"]')!.focus(),
    );
    await press('Enter');

    const dialog = document.querySelector('[role="dialog"]')!;
    expect(dialog.contains(document.activeElement)).toBe(true);
    expect(dialog.textContent).toContain('Changed. Reload the page.Reload');

    await press('Escape');
    expect(document.querySelector('[role="dialog"]')).toBeNull();
    expect(document.activeElement).toBe(menu);
});
