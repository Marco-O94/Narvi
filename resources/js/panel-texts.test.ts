import { expect, test } from 'vite-plus/test';
import {
    check,
    inLines,
    readPhp,
    readProvider,
    readScript,
    readTitles,
} from '../../tests/panel-texts.mjs';

/** Of one area: node tests/panel-texts.mjs modules/shop */
test('every text of the panel is in each of its languages', () => {
    const result = check();

    expect(result.count, inLines(result)).toBe(0);
});

test('the keys of a script are found, also in a choice, and what has no key is refused', () => {
    const { keys, wrong } = readScript(
        'some.tsx',
        `import { msg, t, tn, tx } from '@/lib/t';
        const tabs = [msg('One'), msg('Paid', 'order')];
        const early = t('Two');
        const Some = ({ on, title }) => <p title={t(on ? 'On' : "Off")}>
            {tn(':count page|:count pages', 2)}
            {tx('Read <a>it</a>', { a: (words) => <a>{words}</a> })}
            {t('Published', {}, 'product')}
            {t(title)}
            {t(\`Hello \${title}\`)}
            {t('Sent', {}, title)}
        </p>;`,
    );

    expect(keys.map(({ key }) => key)).toEqual([
        'One',
        'Paid [order]',
        'Two',
        'On',
        'Off',
        ':count page|:count pages',
        'Read <a>it</a>',
        'Published [product]',
    ]);
    expect(wrong).toEqual([
        expect.stringMatching(/^3: t\(\) outside a function/),
        expect.stringMatching(/^9: the key of t\(\) must be a whole text/),
        expect.stringMatching(
            /^10: the context of t\(\) must be written there/,
        ),
    ]);
});

test('the keys of PHP are found, but for those of a file', () => {
    const { keys, wrong } = readPhp(
        String.raw`__('It\'s here.', ['a' => 'b']); __("Say \"no\"."); __($a === 'x' ? 'One' : 'Two'); __($title);
        __('auth.failed'); trans_choice('{1} One|[2,*] :count', 2); $this->__('No'); __("This $one"); __('Two '.$parts);`,
    );

    expect(keys.map(({ key }) => key)).toEqual([
        "It's here.",
        'Say "no".',
        'One',
        'Two',
        '{1} One|[2,*] :count',
    ]);
    expect(wrong).toHaveLength(2);
});

test('what the modules and the blocks say of themselves is found', () => {
    const titles = readProvider(
        String.raw`$modules->navigation('shop', 'Orders', 'shop.orders');
        $modules->setupStep('shop', 'Say who\'s selling', 'shop.selling', fn (): bool => true);
        $modules->dashboardList('shop', 'orders', 'Orders to send', 'The five oldest.', 'shop.orders', fn () => []);
        $modules->pageTab('shop', 'Product', 'No text');`,
    );

    expect(titles.map(({ key, line }) => [line, key])).toEqual([
        [1, 'Orders'],
        [2, "Say who's selling"],
        [3, 'Orders to send'],
        [3, 'The five oldest.'],
    ]);
    expect(
        readTitles({
            title: 'Card',
            props: {
                properties: {
                    title: { type: 'string', description: 'One. Two.' },
                },
            },
        }).map(({ key, sentences }) => [key, sentences]),
    ).toEqual([
        ['Card', ['Card']],
        ['One. Two.', ['One.', 'Two.']],
    ]);
});
