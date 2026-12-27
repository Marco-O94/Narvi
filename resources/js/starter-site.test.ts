// Run in CI against the published starter site, with server-side rendering on. By hand: see docs/blocks.md.
import axe from 'axe-core';
import { chromium } from 'playwright-core';
import type { Browser, Page } from 'playwright-core';
import { afterAll, beforeAll, describe, expect, test } from 'vite-plus/test';

const baseURL = process.env.NARVI_BROWSER_URL;

/** What an agent and a screen reader have: the role and the name of each thing, and no selector. */
async function openContact(page: Page) {
    await page.goto('/');
    await page
        .getByRole('navigation', { name: 'Main' })
        .getByRole('link', { name: 'Contact' })
        .click();
    await page.getByRole('heading', { level: 1 }).waitFor();
    expect(new URL(page.url()).pathname).toBe('/contact');
}

async function send(page: Page, email: string) {
    await page.getByRole('textbox', { name: 'Name' }).fill('Ada');
    await page.getByRole('textbox', { name: 'Email' }).fill(email);
    await page.getByRole('textbox', { name: 'Message' }).fill('Hello.');
    await page.getByRole('button', { name: 'Send message' }).click();
}

describe.skipIf(!baseURL)('the starter site in a browser', () => {
    let browser: Browser;

    // The first start of Chrome on a CI runner can take more than the 10 seconds of a hook. One that never starts fails before the hook does, with
    // what Chrome said.
    beforeAll(async () => {
        browser = await chromium.launch({ channel: 'chrome', timeout: 50_000 });
    }, 60_000);
    afterAll(() => browser?.close());

    test.each([true, false])(
        'a visitor finds the form and sends it, with JavaScript: %s',
        { timeout: 60_000 },
        async (javaScriptEnabled) => {
            const context = await browser.newContext({
                baseURL,
                javaScriptEnabled,
                // A phone, where the form does not fit under the title.
                viewport: { width: 390, height: 844 },
            });
            const page = await context.newPage();
            await openContact(page);
            // Until React has taken over the form.
            await page.waitForLoadState('networkidle');
            let loads = 0;
            page.on('load', () => loads++);

            // An address that a browser accepts and the server refuses.
            await send(page, 'ada..b@example.com');
            await page.getByRole('alert').waitFor();
            expect(await page.getByRole('status').textContent()).toBe('');

            await send(page, 'ada@example.com');
            await page
                .getByRole('status')
                .getByText('Your message was sent')
                .waitFor();
            // Without JavaScript the page glides to the answer.
            await expect
                .poll(
                    async () => {
                        const { y, height } = (await page
                            .getByRole('status')
                            .boundingBox())!;

                        return y > 0 && y + height <= 844;
                    },
                    { timeout: 5_000 },
                )
                .toBe(true);
            expect(await page.getByRole('alert').count()).toBe(0);
            // With JavaScript the page stays, and without it each answer is a new one.
            expect(loads).toBe(javaScriptEnabled ? 0 : 2);

            await context.close();
        },
    );

    test(
        'the first press of Tab leads to the content',
        { timeout: 60_000 },
        async () => {
            const page = await browser.newPage({ baseURL });
            await page.goto('/');
            await page.getByRole('navigation', { name: 'Main' }).waitFor();
            await page.keyboard.press('Tab');

            const link = page.getByRole('link', {
                name: 'Skip to the content',
            });
            const { width, height } = (await link.boundingBox())!;
            expect(Math.min(width, height)).toBeGreaterThan(40);

            await page.keyboard.press('Enter');
            await page.locator('main:focus').waitFor();
            await page.keyboard.press('Tab');
            await page.locator('main :focus').waitFor();
            await page.close();
        },
    );

    test('whole pages are accessible', { timeout: 60_000 }, async () => {
        const page = await browser.newPage({ baseURL });

        for (const path of ['/', '/about', '/contact', '/no-such-page']) {
            await page.goto(path, { waitUntil: 'networkidle' });
            await page.evaluate(axe.source);
            const violations = await page.evaluate(async () => {
                const { violations } = await (
                    window as unknown as { axe: typeof axe }
                ).axe.run();

                return violations.map(({ id, nodes }) => [
                    id,
                    ...nodes.map(({ html }) => html),
                ]);
            });
            expect(violations, path).toEqual([]);
        }

        await page.close();
    });
});
