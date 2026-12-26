import { ImageUp } from 'lucide-react';
import type { ReactElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { actionIcon } from '@/components/action-icon';
import { Button, ButtonIconContext } from '@/components/ui/button';

const inPanel = (button: ReactElement) =>
    renderToStaticMarkup(
        <ButtonIconContext value={actionIcon}>{button}</ButtonIconContext>,
    );
const iconsOf = (button: ReactElement) =>
    [
        ...inPanel(button).matchAll(/<svg[^>]*class="lucide (lucide-[\w-]+)/g),
    ].map(([, icon]) => icon);

test('a main button of the panel shows what it does by its first word', () => {
    expect(iconsOf(<Button>Save and publish</Button>)).toEqual(['lucide-save']);
    expect(iconsOf(<Button variant="destructive">Delete page</Button>)).toEqual(
        ['lucide-trash2'],
    );
    // Any other word agrees to something.
    expect(iconsOf(<Button>It is settled</Button>)).toEqual(['lucide-check']);
});

test('a quiet button shows only that it makes, keeps or brings back something', () => {
    const quiet = (label: string) =>
        iconsOf(<Button variant="outline">{label}</Button>);

    expect(quiet('Save draft')).toEqual(['lucide-save']);
    expect(quiet('Restore')).toEqual(['lucide-undo2']);
    expect(quiet('Cancel')).toEqual([]);
    expect(quiet('Clear search')).toEqual([]);
    expect(iconsOf(<Button variant="ghost">Add</Button>)).toEqual([]);
});

test('a button with an icon keeps it, and the others get none', () => {
    expect(
        iconsOf(
            <Button>
                <ImageUp />
                Upload images
            </Button>,
        ),
    ).toEqual(['lucide-image-up']);
    expect(iconsOf(<Button size="icon">3</Button>)).toEqual([]);
});

test('a link that looks like a button has the icon inside, hidden from its name', () => {
    expect(
        inPanel(
            <Button asChild>
                <a href="/create">New page</a>
            </Button>,
        ),
    ).toMatch(
        /^<a [^>]*href="\/create"[^>]*><svg [^>]*aria-hidden="true".*<\/svg>New page<\/a>$/,
    );
});

test('a button of the public site has no icon of its own, also in a preview of the panel', () => {
    expect(renderToStaticMarkup(<Button>Send</Button>)).not.toContain('<svg');
    expect(
        iconsOf(
            <ButtonIconContext value={null}>
                <Button>Send</Button>
            </ButtonIconContext>,
        ),
    ).toEqual([]);
});
