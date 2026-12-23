import { renderToStaticMarkup, renderToString } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { BlockText, BlockTextContext } from '@/lib/block-text';

test('a text without markers adds nothing to the page', () => {
    expect(
        renderToString(<BlockText at="text" value="a < b" format="inline" />),
    ).toBe('a &lt; b');
    expect(renderToString(<BlockText at="text" value="**a**" />)).toBe('**a**');
});

test('bold, italic and links become elements, and HTML stays text', () => {
    const html = renderToStaticMarkup(
        <BlockText
            at="text"
            value="**a** *b* [c](/d) <img src=x onerror=alert(1)>"
            format="inline"
        />,
    );

    expect(html.replace(/ class="[^"]*"/, '')).toBe(
        '<strong>a</strong> <em>b</em> <a href="/d">c</a> &lt;img src=x onerror=alert(1)&gt;',
    );
});

test('a link that is not accepted is shown as its text', () => {
    expect(
        renderToStaticMarkup(
            <BlockText
                at="text"
                value="[a](javascript:alert) [**b**](//x.example)"
                format="inline"
            />,
        ),
    ).toBe('a <strong>b</strong>');
});

test('a blank line starts a paragraph', () => {
    expect(
        renderToStaticMarkup(
            <BlockText
                at="text"
                value={' a\n \n**b**\nc\n'}
                format="inline"
                paragraphs
            />,
        ),
    ).toBe('<p>a</p><p><strong>b</strong>\nc</p>');
});

test('the page builder can put its own editor in place of the text', () => {
    expect(
        renderToStaticMarkup(
            <BlockTextContext value={({ at }) => <u>{at}</u>}>
                <BlockText at="items/2" value="a" />
            </BlockTextContext>,
        ),
    ).toBe('<u>items/2</u>');
});
