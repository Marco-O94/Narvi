// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import Checkout from '@/pages/modules/booking/site/checkout';
import Offer from '@/pages/modules/booking/site/offer';
import Reservation from '@/pages/modules/booking/site/reservation';
import Thanks from '@/pages/modules/booking/site/thanks';

const { measure, page, polled } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

    return {
        page: { props: { errors: {} as Record<string, string> } },
        measure: vi.fn<(...said: unknown[]) => boolean>(),
        polled: vi.fn(),
    };
});

vi.mock('@/lib/measure', () => ({ measure }));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
        method,
    }: {
        children: (state: object) => ReactNode;
        action: string;
        method: string;
    }) => (
        <form action={action} method={method}>
            {children({ errors: {}, processing: false })}
        </form>
    ),
    usePage: () => page,
    usePoll: (interval: number) => {
        polled(interval);

        return { stop: () => {} };
    },
}));

// Each word is its own name.
const words = new Proxy({} as never, { get: (_, name) => String(name) });
let root: Root;

const show = (content: ReactNode) => act(async () => root.render(content));
const forms = () =>
    [...document.querySelectorAll('form')].map((form) => [
        form.getAttribute('action'),
        Object.fromEntries(new FormData(form)),
    ]);
const text = () => document.body.textContent;

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
    page.props.errors = {};
    sessionStorage.clear();
});

afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    vi.clearAllMocks();
});

const what = {
    title: 'Double room',
    when: ['Arrival', 'Departure', 'Local time'],
    people: '2 people',
    resource: null,
};

test('a free day is a link that says so, and another one is said to be taken', async () => {
    measure.mockReturnValue(true);
    const day = { name: 'Friday 1', isChosen: false };
    const offer = (
        <Offer
            offer={{
                title: 'Bar',
                summary: null,
                description: null,
                pictures: [],
                price: null,
                length: null,
                answer: null,
                children: [],
                rules: ['Rule'],
            }}
            isByNight={false}
            question={{ people: 2, units: 1, resource: null, date: null }}
            limits={{
                min_people: 1,
                max_people: 4,
                min_units: 1,
                max_units: 1,
            }}
            bands={[]}
            problem={null}
            lengths={null}
            resources={[]}
            free={{
                title: 'January',
                previous: null,
                next: '/book/bar?month=2027-02#days',
                weekdays: ['1', '2', '3', '4', '5', '6', '7'].map((name) => ({
                    short: name,
                    long: `day ${name}`,
                })),
                before: 4,
                days: [
                    { ...day, number: 1, href: '/book/bar?date=1' },
                    { ...day, number: 2, name: 'Saturday 2', href: null },
                ],
                chosen: {
                    day: 'Friday 1',
                    starts: ['a', 'b'].map((key, index) => ({
                        key,
                        time: `02:00 (UTC+${2 - index})`,
                        until: '03:00',
                        when: [],
                        price: null,
                        left: null,
                        href: `/booking/checkout?when=${key}`,
                    })),
                },
            }}
            zone="Local time"
            address="/book/bar"
            all="/book"
            event={{ sku: 'bar', value: 100, currency: 'EUR' }}
            words={words}
        />
    );
    await show(offer);

    expect(document.querySelectorAll('td')).toHaveLength(6);
    expect(document.querySelector('td a')!.getAttribute('aria-label')).toBe(
        'Friday 1, free',
    );
    expect(document.querySelectorAll('td a')).toHaveLength(1);
    expect(text()).toContain('Saturday 2, taken');
    // Both of an hour that comes twice.
    expect(document.querySelectorAll('#times a')).toHaveLength(2);
    expect(forms()).toEqual([['/book/bar#days', { people: '2' }]]);

    // Said once, also after the page was loaded again for another day.
    await act(async () => root.unmount());
    root = createRoot(document.body.appendChild(document.createElement('div')));
    await show(offer);
    expect(measure).toHaveBeenCalledTimes(1);
});

const checkout = {
    booking: { ...what, image: null },
    rules: { title: 'If you cancel', lines: ['Rule'] },
    accept: 'I accept',
    begin: null,
    pages: [{ name: 'Conditions', href: '/conditions' }],
    minutes: 45,
    isTest: false,
    sent: {
        offer: 'room',
        when: '2027-06-24',
        people: 2,
        units: 1,
        resource: null,
        form_key: 'k',
        seen: 's',
    },
    address: '/booking/checkout',
    back: '/book/room',
    old: {},
    words,
};
const amounts = {
    lines: [{ text: '1 night', total: '€100.00' }],
    total: '€100.00',
    vat: null,
    now: '€30.00',
    rest: '€70.00',
};

test('the checkout says the obligation to pay only when something is to pay', async () => {
    page.props.errors = { form: 'Something changed.', email: 'Write one.' };
    await show(
        <Checkout
            {...checkout}
            amounts={amounts}
            providers={[
                { name: 'stripe', label: 'Card' },
                { name: 'paypal', label: 'PayPal' },
            ]}
            begin="I ask for it"
            event={{ items: [], value: 10000, currency: 'EUR' }}
        />,
    );
    const button = () => document.querySelector('form button')!.textContent;

    expect(button()).toBe('place');
    expect(text()).toContain('€70.00');
    expect(forms()[0][1]).toMatchObject({
        offer: 'room',
        form_key: 'k',
        seen: 's',
        provider: 'stripe',
    });
    expect(forms()[0][1]).not.toHaveProperty('resource');
    expect(document.querySelector('[data-refused]')!.textContent).toBe(
        'Something changed.',
    );
    expect(
        document.getElementById('email')!.getAttribute('aria-describedby'),
    ).toContain('email-error');
    expect(document.querySelector('[name=begin]')).not.toBeNull();
    expect(measure).toHaveBeenCalledOnce();

    await show(
        <Checkout {...checkout} amounts={null} providers={[]} event={null} />,
    );
    expect(button()).toBe('place_free');
    expect(document.querySelector('[name=provider]')).toBeNull();
    expect(document.querySelector('[name=begin]')).toBeNull();
});

const reservation = {
    booking: {
        ...what,
        number: 'Booking B-1001',
        isTest: false,
        day: 'today',
        name: 'Anna',
        email: 'anna@example.com',
        paidWith: null,
        state: 'confirmed' as const,
        stateText: 'Confirmed.',
        refusal: null,
        isWaiting: false,
        amounts: null,
    },
    rules: null,
    providers: [],
    pay: null,
    cancel: null,
    withdraw: null,
    words,
};

test('the page of a booking offers only what can be done', async () => {
    await show(<Reservation {...reservation} />);
    expect(forms()).toEqual([]);
    expect(polled).not.toHaveBeenCalled();

    const withdraw = { action: '/withdraw', confirm: null, address: '/b' };
    await show(
        <Reservation
            {...reservation}
            cancel={{ action: '/cancel', back: 3300, text: '€33.00' }}
            withdraw={withdraw}
        />,
    );
    // What the visitor saw goes with it.
    expect(forms()).toEqual([
        ['/cancel', { back: '3300' }],
        ['/withdraw', {}],
    ]);

    await show(
        <Reservation
            {...reservation}
            withdraw={{ ...withdraw, confirm: '/withdraw/confirm' }}
        />,
    );
    expect(forms()).toEqual([['/withdraw/confirm', {}]]);

    await show(
        <Reservation
            {...reservation}
            booking={{
                ...reservation.booking,
                state: 'waiting',
                isWaiting: true,
            }}
        />,
    );
    expect(polled).toHaveBeenCalledWith(4000);
});

test('the thanks say the booking to the tools once, and nothing for a test', async () => {
    measure.mockReturnValue(true);
    const thanks = { number: 'B', test: null, href: '/b', words };
    await show(
        <Thanks
            {...thanks}
            event={{
                name: 'form_sent',
                fields: { form: '/booking/checkout' },
                id: 'B-1001',
            }}
        />,
    );
    expect(measure.mock.calls).toEqual([
        ['form_sent', { form: '/booking/checkout' }, 'B-1001'],
    ]);
    await show(<Thanks {...thanks} event={null} />);
    expect(measure).toHaveBeenCalledOnce();
});
