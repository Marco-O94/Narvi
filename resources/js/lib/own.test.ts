import { expect, test } from 'vite-plus/test';
import { own } from '@/lib/own';

const sizes = { sm: 'small', 2: 'two' };

test('a name of the object gives its value', () => {
    expect(own(sizes, 'sm')).toBe('small');
    expect(own(sizes, 2)).toBe('two');
});

test.each(['constructor', 'toString', '__proto__', 'lg'])(
    '%s gives undefined',
    (name) => {
        expect(own(sizes, name as 'sm')).toBeUndefined();
    },
);

test('an object that changes its text gives no inherited value', () => {
    const texts = ['sm', 'constructor'];
    const name = { toString: () => texts.shift() } as unknown as 'sm';

    expect(own(sizes, name)).toBe('small');
});
