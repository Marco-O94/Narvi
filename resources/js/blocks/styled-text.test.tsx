import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { components } from '@/blocks/components';
import { RenderBlock } from '@/blocks/render';

// The outline of a page depends on it, and the checks of the verifier accept both.
test.each([
    [undefined, '<p '],
    [2, '<h2 '],
])('a styled text of level %s starts with %s', (level, tag) => {
    const node = {
        type: 'core/styled-text',
        props: { text: 'Since 1987', ...(level && { level }) },
        children: [],
    };

    expect(
        renderToStaticMarkup(
            <RenderBlock node={node} components={components} />,
        ),
    ).toMatch(new RegExp(`^${tag}`));
});

// The pattern of the prop refuses the last one before it gets here.
test.each([
    ['/about#team', '/about#team'],
    ['mailto:hello@example.com', 'mailto:hello@example.com'],
    ['tel:+441234567890', 'tel:+441234567890'],
    ['javascript:alert(1)', undefined],
])('a styled text with the href %s links to %s', (href, expected) => {
    const html = renderToStaticMarkup(
        <RenderBlock
            node={{
                type: 'core/styled-text',
                props: { text: 'Write to us', href },
                children: [],
            }}
            components={components}
        />,
    );

    expect(html.match(/<a href="([^"]*)"/)?.[1]).toBe(expected);
});
