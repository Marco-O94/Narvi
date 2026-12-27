// @vitest-environment jsdom
import {
    chooseDay,
    dayIn,
    lookAt,
    openCalendar,
} from '@/components/date-field.testing';
import { act, useState } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import BookingPage from '@/pages/modules/booking/booking';
import type { BookingProps } from '@/pages/modules/booking/booking';
import Bookings from '@/pages/modules/booking/bookings';
import Calendar from '@/pages/modules/booking/calendar';
import type {
    CalendarProps,
    Elsewhere,
    Shown,
} from '@/pages/modules/booking/calendar';
import { Calendars } from '@/pages/modules/booking/calendars';
import NewBooking from '@/pages/modules/booking/new-booking';
import Terms from '@/pages/modules/booking/offer-terms';
import { spanOf, Weekdays } from '@/pages/modules/booking/parts';
import Resource from '@/pages/modules/booking/resource';
import { Hours, hoursOf } from '@/pages/modules/booking/schedule-rows';
import type { Answer, Tried } from '@/pages/modules/booking/trial';

const { sent, posted, submit, visit, post } = vi.hoisted(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );

    return {
        sent: vi.fn(),
        posted: vi.fn(),
        submit: vi.fn(),
        visit: vi.fn(),
        post: vi.fn(),
    };
});

vi.mock('@inertiajs/react', async () => {
    const { useRef, useState } = await import('react');

    return {
        Form: ({
            children,
            action,
            transform = (data) => data,
        }: {
            children: ReactNode | ((state: object) => ReactNode);
            action: string;
            transform?: (data: object) => object;
        }) => (
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    sent(action, transform({}));
                }}
            >
                {typeof children === 'function'
                    ? children({ errors: {}, processing: false })
                    : children}
            </form>
        ),
        Head: () => null,
        usePage: () => ({ url: '/admin/booking/bookings' }),
        Link: ({
            children,
            preserveScroll,
            ...props
        }: {
            children: ReactNode;
            preserveScroll?: boolean;
            href: string;
        }) => (
            <a data-scroll={preserveScroll} {...props}>
                {children}
            </a>
        ),
        router: { on: () => () => {}, get: visit, post },
        useHttp: () => ({ submit }),
        useForm: (initial: object) => {
            const [data, setData] = useState(initial);
            const transform = useRef((data: object) => data);

            return {
                data,
                errors: {},
                processing: false,
                isDirty: false,
                setData: (name: string | object, value?: unknown) =>
                    setData(
                        typeof name === 'string'
                            ? { ...data, [name]: value }
                            : name,
                    ),
                transform: (change: (data: object) => object) => {
                    transform.current = change;
                },
                post: (url: string) => posted(url, transform.current(data)),
            };
        },
    };
});

let container: HTMLElement;
let root: Root;

beforeEach(() => {
    vi.clearAllMocks();
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);
});

afterEach(() => {
    act(() => root.unmount());
    container.remove();
});

const show = (page: ReactNode) => act(async () => root.render(page));

const button = (text: string, inside: ParentNode = document) =>
    [...inside.querySelectorAll('button')].find(
        ({ textContent }) => textContent?.trim() === text,
    );

/** A Button that is off keeps the focus, so it says it itself. */
const isOff = (element?: HTMLElement) =>
    element!.getAttribute('aria-disabled') === 'true';

const click = (element?: HTMLElement | null) => {
    expect(element).toBeTruthy();

    return act(async () => element!.click());
};

const type = (id: string, value: string) =>
    act(async () => {
        const input = document.getElementById(id) as HTMLInputElement;
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });

const start = (time: string, values: Partial<Tried> = {}): Tried => ({
    key: `2027-06-19T${time}:00Z`,
    time,
    ends: '22:00',
    refusal: null,
    says: null,
    beyond: false,
    left: 1,
    resource: 'Table 1',
    resource_id: 1,
    price: { currency: 'EUR', total: 2500, due: 0, lines: [] },
    ...values,
});

const answers = (answer: Partial<Answer>) =>
    submit.mockResolvedValueOnce({
        starts: [],
        says: null,
        near: [],
        ...answer,
    });

const dinner = {
    id: 3,
    title: 'Dinner',
    unit: 'slot' as const,
    unit_minutes: 120,
    min_units: 1,
    max_units: 1,
    min_people: 1,
    max_people: 4,
    timezone: 'Europe/Rome',
    bands: [],
    resources: [
        { id: 1, name: 'Table 1' },
        { id: 2, name: 'Table 2' },
    ],
};

const booking: Shown & BookingProps['booking'] = {
    id: 7,
    code: 'B-1001',
    status: 'confirmed',
    is_test: false,
    title: 'Double room',
    people: 2,
    party: null,
    units: 3,
    unit: 'night',
    first_date: '2027-06-24',
    last_date: '2027-06-27',
    starts: '15:00',
    ends: '10:00',
    resources: ['Room 1'],
    currency: 'EUR',
    total: 34000,
    money: 'part',
    problem: null,
    no_show: false,
    name: 'Anna Rossi',
    hold_until: null,
    is_unanswered: false,
    revision: 4,
    url: '/admin/booking/bookings/7',
    from: 0,
    until: 0,
    places: [{ resource: 1, units: 1, from: 0, until: 0 }],
    email: null,
    phone: null,
    note: null,
    language: 'en',
    lines: [],
    vat_rate: null,
    vat_total: 0,
    payment: 'deposit',
    due_now: 10200,
    paid_total: 10200,
    paid_outside: 0,
    refunded_total: 0,
    to_give_back: 0,
    has_money: true,
    left_to_pay: 23800,
    left_to_give_back: 0,
    refundable: 10200,
    given_back_now: 5100,
    has_begun: false,
    cancellation: [],
    withdrawal: false,
    withdrawn_at: null,
    timezone: 'Europe/Rome',
    source: 'site',
    is_request: false,
    refusal: null,
    is_anonymised: false,
    resource_ids: [1],
};

const page = (values: Partial<BookingProps> = {}) => (
    <BookingPage
        booking={booking}
        trial={null}
        resources={[]}
        takesPeople={false}
        payments={[]}
        refunds={[]}
        mails={[]}
        clashes={[]}
        history={[]}
        mayRefund
        isLocked={false}
        {...values}
    />
);

const newBooking = (canAskToPay = true) => (
    <NewBooking
        offers={[dinner]}
        preset={{ offer: null, resource: '2', date: '2027-06-19', time: null }}
        languages={['en']}
        canAskToPay={canAskToPay}
        needsTimeZone={false}
        formKey="key"
    />
);

test('a booking by hand takes a start of the answer', async () => {
    answers({
        starts: [
            start('19:00'),
            start('19:30', { refusal: 'full', says: 'It is taken.' }),
        ],
    });
    await show(newBooking());
    expect(submit).toHaveBeenCalledWith({
        url: '/admin/booking/offers/3/try?date=2027-06-19&people=2&units=1&resource=2',
        method: 'get',
    });

    const [free, full] =
        document.querySelectorAll<HTMLInputElement>('input[name=start]');
    expect([free.disabled, full.disabled]).toEqual([false, true]);
    expect(isOff(button('Book'))).toBe(true);
    await click(free);
    await type('name', 'Teresa');
    await act(async () =>
        document
            .getElementById('booking')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            ),
    );
    expect(posted).toHaveBeenCalledWith(
        '/admin/booking/bookings',
        expect.objectContaining({
            form_key: 'key',
            offer: 3,
            when: '2027-06-19T19:00:00Z',
            people: 2,
            resource: 2,
            beyond: false,
            name: 'Teresa',
            asks_to_pay: false,
            pay_until: null,
        }),
    );
});

test('a night that is taken proposes days, and a time proposes times', async () => {
    const near = [{ date: '2027-06-18', time: '15:00' }];
    const taken = start('15:00', { refusal: 'full', says: 'It is taken.' });
    const ask = (unit: 'night' | 'slot') => (
        <NewBooking
            key={unit}
            offers={[{ ...dinner, unit }]}
            preset={{
                offer: null,
                resource: null,
                date: '2027-06-19',
                time: null,
            }}
            languages={['en']}
            canAskToPay
            needsTimeZone={false}
            formKey="key"
        />
    );
    answers({ starts: [taken], near });
    await show(ask('night'));
    expect(container.textContent).toContain('Free on days near it:');

    answers({ starts: [taken], near });
    await show(ask('slot'));
    expect(container.textContent).toContain('Free near it:');
});

test('children are counted apart from the adults, and sent by their kind', async () => {
    answers({ starts: [start('19:00')] });
    await show(
        <NewBooking
            offers={[
                {
                    ...dinner,
                    bands: [
                        { id: 1, name: 'Children 3 to 12', counts: true },
                        { id: 2, name: 'Under 3', counts: false },
                    ],
                },
            ]}
            preset={{
                offer: null,
                resource: null,
                date: '2027-06-19',
                time: null,
            }}
            languages={['en']}
            canAskToPay
            needsTimeZone={false}
            formKey="key"
        />,
    );
    expect(container.textContent).toContain('Adults');
    answers({ starts: [start('19:00')] });
    await type('try-children-2', '1');
    expect(submit).toHaveBeenLastCalledWith({
        url: '/admin/booking/offers/3/try?date=2027-06-19&people=2&units=1&children%5B2%5D=1',
        method: 'get',
    });
    await act(async () =>
        document
            .getElementById('booking')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            ),
    );
    expect(posted).toHaveBeenCalledWith(
        '/admin/booking/bookings',
        expect.objectContaining({ people: 2, children: { 2: 1 } }),
    );
});

test('a request is accepted or refused, and nothing else', async () => {
    const asked: BookingProps['booking'] = {
        ...booking,
        status: 'requested',
        code: null,
        is_request: true,
        paid_total: 0,
        has_money: false,
        due_now: 10200,
        first_date: '2099-06-24',
        hold_until: '2099-03-03T10:00:00Z',
        party: '2 adults, 1 × Under 3',
    };
    await show(page({ booking: asked }));
    expect(container.textContent).toContain('Waits for your answer');
    expect(container.textContent).toContain('2 adults, 1 × Under 3');
    expect(button('Mark as paid')).toBeUndefined();

    button('Accept')!.focus();
    await click(button('Accept'));
    const dialog = () => document.querySelector('[role=dialog]')!;
    expect(dayIn('pay_until')).toMatch(/^\d{4}-\d\d-\d\d$/);
    await click(button('Accept', dialog()));
    expect(sent).toHaveBeenCalledWith(
        '/admin/booking/bookings/7/accept',
        expect.objectContaining({
            revision: 4,
            pay_until: expect.stringMatching(/^\d{4}-\d\d-\d\d$/),
        }),
    );

    // The button is gone with the answer, and the focus stays on the page.
    await show(page({ booking: { ...asked, status: 'confirmed' } }));
    await click(button('Cancel', dialog()));
    // The dialog gives the focus back after it is gone.
    await act(async () => new Promise((resolve) => setTimeout(resolve)));
    expect(document.querySelector('[role=dialog]')).toBeNull();
    expect(document.activeElement).not.toBe(document.body);
    expect(document.activeElement!.querySelector('h1')).toBeTruthy();

    // Its time is over, and the schedule did not say so yet.
    await show(page({ booking: { ...asked, is_unanswered: true } }));
    expect(button('Accept', container)).toBeUndefined();
    expect(container.textContent).toContain('Not answered in time');
});

test('a request is refused only with a reason', async () => {
    await show(
        page({
            booking: { ...booking, status: 'requested', paid_total: 0 },
        }),
    );
    await click(button('Refuse'));
    const dialog = document.querySelector('[role=dialog]')!;
    expect(isOff(button('Refuse', dialog))).toBe(true);
});

test('what no visitor could book needs a choice, and is said', async () => {
    answers({
        starts: [
            start('13:00', {
                refusal: 'closed',
                says: 'It is closed.',
                beyond: true,
            }),
        ],
    });
    await show(newBooking());
    expect(isOff(button('Book'))).toBe(true);
    await click(document.querySelector<HTMLElement>('input[name=start]'));
    expect(document.body.textContent).toContain('No visitor could book this');
    expect(isOff(button('Book'))).toBe(false);

    // Another question takes the choice back.
    answers({ starts: [start('19:00'), start('19:30')] });
    await type('try-people', '4');
    expect(isOff(button('Book'))).toBe(true);
});

test('a site that does not answer is asked again', async () => {
    submit.mockRejectedValueOnce(new Error());
    await show(newBooking(false));
    expect(document.body.textContent).toContain('The site did not answer.');
    answers({ says: 'Nothing begins on this day.' });
    await click(button('Try again'));
    expect(document.body.textContent).toContain('Nothing begins on this day.');
});

test('a slow answer to an earlier question changes nothing', async () => {
    let late: (answer: Answer) => void = () => {};
    submit.mockReturnValueOnce(
        new Promise<Answer>((resolve) => {
            late = resolve;
        }),
    );
    await show(newBooking());
    expect(document.body.textContent).toContain('Looking');
    answers({ starts: [start('21:00')] });
    await type('try-people', '3');
    await act(async () =>
        late({ starts: [start('19:00')], says: null, near: [] }),
    );
    expect(document.body.textContent).toContain('21:00 to');
    expect(document.body.textContent).not.toContain('19:00 to');
});

test('only an administrator with the password moves money', async () => {
    const waits = { ...booking, left_to_give_back: 10200 };
    await show(page({ booking: waits, mayRefund: false, isLocked: true }));
    expect(button('Refund')).toBeUndefined();
    expect(document.body.textContent).not.toContain('Type your password');

    await show(page({ booking: waits, isLocked: true }));
    expect(button('Refund')).toBeUndefined();
    expect(
        document.querySelector('a[href="/admin/booking/bookings/7/unlock"]'),
    ).toBeTruthy();
});

test('a refund says what was seen, also when the booking changed meanwhile', async () => {
    const waits = { ...booking, left_to_give_back: 10200 };
    await show(page({ booking: waits }));
    await click(button('Refund'));
    await type('refund-amount', '102.01');
    const dialog = document.querySelector('[role=dialog]')!;
    expect(isOff(button('Give back 102.01 EUR', dialog))).toBe(true);
    await type('refund-amount', '51');

    // As after a refusal: the page has the refund of somebody else now.
    await show(
        page({
            booking: waits,
            refunds: [
                {
                    id: 'a',
                    status: 'done',
                    amount: 5100,
                    currency: 'EUR',
                    reason: 'other',
                    is_outside: false,
                    error: null,
                    is_of_booking: true,
                    created_at: '2027-03-01T10:00:00Z',
                    done_at: null,
                },
            ],
        }),
    );
    await click(
        button('Give back 51.00 EUR', document.querySelector('[role=dialog]')!),
    );
    expect(sent).toHaveBeenCalledWith('/admin/booking/bookings/7/refunds', {
        seen: 0,
        amount: 5100,
        reason: 'agreement',
        elsewhere: false,
    });
});

const month: CalendarProps = {
    view: 'month',
    date: '2027-06-24',
    today: '2027-06-20',
    before: '2027-05-01',
    after: '2027-07-01',
    dates: Array.from(
        { length: 30 },
        (_, day) => `2027-06-${String(day + 1).padStart(2, '0')}`,
    ),
    resources: [
        {
            id: 1,
            name: 'Room 1',
            capacity: 1,
            is_active: true,
            closed: ['2027-06-28'],
        },
    ],
    bookings: [booking],
    elsewhere: [],
    hours: [],
    hasOffers: true,
};

test('the calendar draws a stay over its nights, and not over the day of departure', async () => {
    await show(<Calendar {...month} />);
    const cells = [...document.querySelectorAll('tbody td')];
    const stay = cells.find((cell) => cell.querySelector('a[title]'))!;
    expect(stay.getAttribute('colspan')).toBe('3');
    expect(
        cells.reduce(
            (sum, cell) => sum + (Number(cell.getAttribute('colspan')) || 1),
            0,
        ),
    ).toBe(30);

    const after = stay.nextElementSibling!;
    expect(after.querySelector('a')!.getAttribute('href')).toBe(
        '/admin/booking/bookings/create?resource=1&date=2027-06-27',
    );
    expect(after.nextElementSibling!.textContent).toBe('Closed');
    // Nobody books yesterday.
    expect(cells[18].querySelector('a')).toBeNull();
});

const portal: Elsewhere = {
    id: 'elsewhere-9',
    elsewhere: true,
    name: 'Portal',
    unit: 'night',
    first_date: '2027-06-10',
    last_date: '2027-06-12',
    starts: '15:00',
    ends: '10:00',
    from: 0,
    until: 0,
    places: [{ resource: 1, units: 1, from: 0, until: 0 }],
    url: '/admin/booking/resources/1#calendars',
};

test('the calendar shows what another site sold, and where both did', async () => {
    await show(<Calendar {...month} elsewhere={[portal]} />);
    expect(document.querySelector('h2')!.textContent).toBe('June 2027');
    const bar = document.querySelector(`td a[href="${portal.url}"]`)!;
    expect(bar.getAttribute('aria-label')).toBe(
        'Busy in Portal, Thu, Jun 10, 15:00, until free again on Sat, Jun 12',
    );
    expect(bar.closest('td')!.getAttribute('colspan')).toBe('2');

    await show(
        <Calendar
            {...month}
            bookings={[{ ...booking, problem: 'clash' }]}
            elsewhere={[
                {
                    ...portal,
                    first_date: '2027-06-25',
                    last_date: '2027-06-26',
                },
            ]}
        />,
    );
    expect(
        document.querySelector('[aria-label*="with a problem, Room 1"]')!
            .textContent,
    ).toBe('2');
});

test('the calendars of a resource say what is wrong, and hide the address from who is no administrator', async () => {
    const read = [
        {
            id: 4,
            name: 'Portal',
            site: 'portal.example.com',
            busy: 3,
            read_at: '2027-03-01T10:00:00Z',
            error: 'It answered with the error 500.',
            unread: null,
        },
    ];
    await show(
        <Calendars
            url="/r/1"
            calendars={{
                mayChange: true,
                address: 'https://example.com/a.ics',
                most: 5,
                read,
            }}
        />,
    );
    expect(document.querySelector('input')!.value).toBe(
        'https://example.com/a.ics',
    );
    expect(document.body.textContent).toMatch(/What was read .+ still counts/);
    await click(
        document.querySelector<HTMLElement>('[aria-label="Read now: Portal"]'),
    );
    expect(post).toHaveBeenCalledWith(
        '/r/1/calendars/4/read',
        {},
        expect.anything(),
    );

    await show(
        <Calendars
            url="/r/1"
            calendars={{ mayChange: false, address: null, most: 5, read }}
        />,
    );
    expect(document.querySelectorAll('input, button')).toHaveLength(0);
});

test('what another calendar has is written with the dates of the screen', () => {
    const night = {
        first_date: '2027-01-19',
        last_date: '2027-01-21',
        starts: '15:00',
        ends: '10:00',
    };
    expect(spanOf(night)).toBe('Tue, Jan 19, 15:00 to Jan 21, 2027, 10:00');
    expect(spanOf({ ...night, last_date: '2027-01-19', ends: '16:30' })).toBe(
        'Jan 19, 2027, 15:00 to 16:30',
    );
});

test('who is no administrator is not offered to delete a resource with calendars', async () => {
    const read = [
        {
            id: 4,
            name: 'Portal',
            site: 'portal.example.com',
            busy: 3,
            read_at: '2027-03-01T10:00:00Z',
            error: null,
            unread: null,
        },
    ];
    const item = async (mayChange: boolean, calendars: typeof read) => {
        await show(
            <Resource
                key={`${mayChange} ${calendars.length}`}
                resource={{
                    id: 1,
                    name: 'Room 1',
                    capacity: 1,
                    shares: 'any',
                    min_people: 1,
                    max_people: null,
                    timezone: null,
                    is_active: true,
                    revision: 1,
                    texts: {},
                    schedule: [],
                    offers: [],
                }}
                over={[]}
                clashes={[]}
                calendars={{
                    mayChange,
                    address: null,
                    most: 5,
                    read: calendars,
                }}
                timezone="Europe/Rome"
                languages={['en']}
            />,
        );
        await act(async () =>
            document
                .querySelector('[aria-label="More actions for Room 1"]')!
                .dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key: 'Enter',
                        bubbles: true,
                    }),
                ),
        );
        const found = document.querySelector('[role="menuitem"]')!;

        return [found.textContent, found.getAttribute('aria-disabled')];
    };

    expect(await item(false, read)).toEqual([
        'Delete: it has calendars, so ask an administrator',
        'true',
    ]);
    expect(await item(false, [])).toEqual(['Delete resource', null]);
    expect(await item(true, read)).toEqual(['Delete resource', null]);
});

test('the calendar puts who shares a resource under each other', async () => {
    const tour = (id: number, from: number, until: number): Shown => ({
        ...booking,
        id,
        unit: 'slot',
        url: `/b/${id}`,
        from,
        until,
        places: [{ resource: 1, units: 2, from, until }],
    });
    await show(
        <Calendar
            {...month}
            view="day"
            dates={['2027-06-24']}
            hours={[0, 1, 2, 3, 4].map((hour) => ({
                at: hour * 3600,
                label: `${10 + hour}:00`,
                date: '2027-06-24',
            }))}
            bookings={[
                tour(1, 0, 7200),
                tour(2, 3600, 7200),
                tour(3, 7200, 14400),
            ]}
        />,
    );
    const style = (id: number) =>
        document.querySelector<HTMLElement>(`a[title][href="/b/${id}"]`)!.style;
    expect(style(1).top).toBe(style(3).top);
    expect(style(2).top).not.toBe(style(1).top);
    expect([style(3).left, style(3).width]).toEqual(['50%', '50%']);
});

test('the header has one button, for what is due', async () => {
    const buttons = () =>
        ['Refund', 'Mark as paid', 'Move'].filter((text) => button(text));
    await show(page({ trial: dinner }));
    expect(buttons()).toEqual(['Mark as paid']);
    await show(page({ booking: { ...booking, left_to_give_back: 100 } }));
    expect(buttons()).toEqual(['Refund']);
    await show(page({ booking: { ...booking, left_to_pay: 0 } }));
    expect(buttons()).toEqual([]);
});

test('once all is paid, what was paid at the desk is only corrected', async () => {
    await show(
        page({ booking: { ...booking, left_to_pay: 0, paid_outside: 23800 } }),
    );
    expect(button('Mark as paid')).toBeUndefined();
    await act(async () =>
        document
            .querySelector('[aria-label^="More actions for"]')!
            .dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
            ),
    );
    await click(
        [...document.querySelectorAll('[role="menuitem"]')].find(
            ({ textContent }) => textContent === 'Correct the amount paid',
        ) as HTMLElement,
    );
    const dialog = document.querySelector('[role=dialog]')!;
    expect(dialog.querySelector('h2')!.textContent).toBe(
        'Correct the amount paid',
    );
    expect(button('Correct the amount paid', dialog)).toBeDefined();
});

test('until when it is held is in the time of the place', async () => {
    await show(
        page({
            booking: {
                ...booking,
                status: 'pending',
                timezone: 'Asia/Tokyo',
                hold_until: '2027-03-01T10:00:00Z',
            },
        }),
    );
    expect(container.textContent).toMatch(/Mar 1, 2027, 7:00\sPM/);
});

test('a date in the filters counts once its day is chosen', async () => {
    await show(
        <Bookings
            bookings={
                {
                    data: [booking],
                    search: '',
                    links: [],
                    total: 1,
                } as unknown as Parameters<typeof Bookings>[0]['bookings']
            }
            state="next"
            filters={{ status: 'confirmed' }}
            counts={{}}
            requests={0}
            offers={[]}
            resources={[]}
            mayExport={false}
        />,
    );
    await openCalendar('from');

    for (const month of ['2025-06', '2026-06', '2027-06']) {
        await lookAt(`${month}-19`);
        expect(document.querySelector(`[data-day="${month}-19"]`)).toBeTruthy();
    }

    expect(visit).not.toHaveBeenCalled();
    await click(
        document.querySelector<HTMLElement>('[data-day="2027-06-19"] button'),
    );
    expect(visit).toHaveBeenCalledTimes(1);
    expect(visit).toHaveBeenCalledWith(
        '/admin/booking/bookings',
        { state: 'next', status: 'confirmed', from: '2027-06-19' },
        { preserveScroll: true, preserveState: true },
    );
    // Before the server answers.
    expect(dayIn('from')).toBe('2027-06-19');
    await chooseDay('until', '2027-06-20');
    expect(visit).toHaveBeenLastCalledWith(
        '/admin/booking/bookings',
        {
            state: 'next',
            status: 'confirmed',
            from: '2027-06-19',
            until: '2027-06-20',
        },
        { preserveScroll: true, preserveState: true },
    );
});

test('the calendar goes to a day when asked, and not when it is chosen', async () => {
    await show(<Calendar {...month} />);
    const field = document.querySelector<HTMLButtonElement>(
        'button[aria-label="Go to the day"]',
    )!;
    field.id = 'day';
    await chooseDay('day', '2027-01-24');
    await chooseDay('day', '2027-12-24');
    expect(visit).not.toHaveBeenCalled();
    await click(button('Go'));
    expect(visit).toHaveBeenCalledWith(
        '/admin/booking/calendar?view=month&date=2027-12-24',
        {},
        { preserveScroll: true, preserveState: true },
    );
});

test('a problem is a shape and a word in the calendar', async () => {
    const wrong = { ...booking, problem: 'dispute' };
    await show(<Calendar {...month} bookings={[wrong]} />);
    const stay = document.querySelector('tbody a[title]')!;
    expect(stay.querySelector('svg')).toBeTruthy();
    expect(stay.getAttribute('aria-label')).toContain('with a problem');

    // Two in one room for a month are a number.
    await show(
        <Calendar {...month} bookings={[wrong, { ...booking, id: 8 }]} />,
    );
    const both = document.querySelector('tbody a[title]')!;
    expect(both.getAttribute('aria-label')).toContain('with a problem');
    expect(both.querySelector('svg')).toBeTruthy();
});

test('a free hour after midnight is of the next date', async () => {
    await show(
        <Calendar
            {...month}
            view="day"
            date="2099-06-19"
            dates={['2099-06-19']}
            bookings={[]}
            hours={[
                { label: '23:00', date: '2099-06-19' },
                { label: '00:00', date: '2099-06-20' },
                { label: '01:00', date: '2099-06-20' },
            ].map((hour, index) => ({
                ...hour,
                at: Date.UTC(2099, 5, 19, 21 + index) / 1000,
            }))}
        />,
    );
    const links = [...document.querySelectorAll('a[href*="time="]')].map(
        (link) => link.getAttribute('href')!.split('&').slice(1).join('&'),
    );
    expect(links).toEqual([
        'date=2099-06-19&time=23%3A00',
        'date=2099-06-20&time=00%3A00',
    ]);
});

test('the focus stays in the card when a row goes', async () => {
    const Rows = () => {
        const [rows, setRows] = useState([hoursOf({}), hoursOf({})]);

        return (
            <Hours
                of="slot"
                zone="Europe/Rome"
                rows={rows}
                errors={{}}
                onChange={setRows}
            />
        );
    };
    await show(<Rows />);
    expect(container.textContent).toContain('Times in Europe/Rome.');
    await click(
        document.querySelector<HTMLElement>('[aria-label="Remove row 1"]'),
    );
    expect(document.activeElement?.textContent).toBe('Add hours');
});

const anyPrice = {
    resource_id: null,
    from_date: null,
    until_date: null,
    weekdays: null,
    from_time: null,
    until_time: null,
    min_people: null,
    max_people: null,
    min_units: null,
    per: 'booking' as const,
};

test('the prices keep the focus on an arrow that works', async () => {
    await show(
        <Terms
            offer={{
                id: 3,
                title: 'Dinner',
                code: 'dinner',
                slug: 'dinner',
                published: false,
                revision: 1,
                picture: null,
                has_price: false,
                unit: 'slot',
                payment: 'full',
                deposit_percent: null,
                deposit_amount: null,
                cancellation: [{ hours: 24, percent: 100 }],
                vat_rate: null,
                withdrawal: false,
                by_request: false,
                answer_hours: 48,
                bands: [],
            }}
            languages={['en']}
            prices={[1, 2, 3].map((amount) => ({ ...anyPrice, amount }))}
            resources={[]}
            currency="EUR"
            trial={dinner}
            mayChange
        />,
    );
    const press = (label: string) =>
        click(document.querySelector<HTMLElement>(`[aria-label="${label}"]`));
    const focus = () =>
        document.activeElement?.getAttribute('aria-label') ??
        document.activeElement?.textContent;
    await press('Move row 3 up');
    expect(focus()).toBe('Move row 2 up');
    await press('Move row 2 up');
    expect(focus()).toBe('Move row 1 down');
    await press('Move row 2 down');
    expect(focus()).toBe('Move row 3 up');
    await press('Remove row 1');
    expect(focus()).toBe('Add row');
    await press('Remove step 1');
    expect(focus()).toBe('Add step');

    // Both rows are for the whole booking, so there is no price of an adult.
    await click(button('Add children'));
    expect(document.querySelector('#band-0-price')!.textContent).toBe(
        'Nothing',
    );
});

test('the weekdays say what none of them means', async () => {
    await show(<Weekdays value={[]} onChange={() => {}} />);
    expect(container.textContent).toContain('None chosen: every day.');
    await show(<Weekdays value={[1, 5]} onChange={() => {}} />);
    expect(container.textContent).not.toContain('every day');
    expect(
        [...container.querySelectorAll('[aria-pressed=true]')].map((day) =>
            day.getAttribute('aria-label'),
        ),
    ).toEqual(['Monday', 'Friday']);
});

test('a price that stands alone has no arrows', async () => {
    const terms = (prices: number[]) => (
        <Terms
            key={prices.length}
            offer={{
                id: 3,
                title: 'Dinner',
                code: 'dinner',
                slug: 'dinner',
                published: false,
                revision: 1,
                picture: null,
                has_price: false,
                unit: 'slot',
                payment: 'arrival',
                deposit_percent: null,
                deposit_amount: null,
                cancellation: [],
                vat_rate: null,
                withdrawal: false,
                by_request: false,
                answer_hours: 48,
                bands: [],
            }}
            languages={['en']}
            prices={prices.map((amount) => ({ ...anyPrice, amount }))}
            resources={[]}
            currency="EUR"
            trial={dinner}
            mayChange
        />
    );
    const arrows = () =>
        document.querySelectorAll('[aria-label^="Move row"]').length;
    await show(terms([1]));
    expect(arrows()).toBe(0);
    expect(document.querySelector('[aria-label="Remove row 1"]')).toBeTruthy();
    // It is paid at the desk.
    expect(document.querySelector('#payment-hint')).toBeNull();
    await show(terms([1, 2]));
    expect(arrows()).toBe(4);
});

test('a long history shows the last ones, and a mail that failed however old it is', async () => {
    const at = '2027-03-01T10:00:00Z';
    await show(
        page({
            history: Array.from({ length: 7 }, (_, id) => ({
                id,
                at,
                what: id === 0 ? 'placed' : 'moved',
                user: null,
                data: {},
            })),
            mails: Array.from({ length: 7 }, (_, id) => ({
                id,
                kind: id === 0 ? 'pay' : 'moved',
                status: id === 0 ? ('failed' as const) : ('sent' as const),
                error: null,
                at,
            })),
        }),
    );
    expect(container.textContent).not.toContain('Booked on the site');
    expect(container.textContent).toContain('Failed');
    expect(
        document.querySelectorAll('[aria-label^="Send again: "]'),
    ).toHaveLength(6);
    await click(button('Show all events'));
    expect(container.textContent).toContain('Booked on the site');
    expect(button('Show fewer events')!.getAttribute('aria-expanded')).toBe(
        'true',
    );
});

test('the bookings hide a filter that chooses nothing', async () => {
    const list = (state: 'next' | 'all', filters: object) => (
        <Bookings
            bookings={
                {
                    data: [booking],
                    search: '',
                    links: [],
                    total: 1,
                } as unknown as Parameters<typeof Bookings>[0]['bookings']
            }
            state={state}
            filters={filters}
            counts={{ all: 1, back: 0 }}
            requests={0}
            offers={[{ id: 1, title: 'Dinner' }]}
            resources={[]}
            mayExport={false}
        />
    );
    const shown = () =>
        ['offer', 'resource', 'status'].filter((id) =>
            document.getElementById(id),
        );
    await show(list('next', {}));
    expect(shown()).toEqual([]);
    expect(container.textContent).not.toContain('To give back');
    // One that is set can be taken away.
    await show(list('next', { offer: '1' }));
    expect(shown()).toEqual(['offer']);
    await show(list('all', { status: 'confirmed', from: '2027-06-19' }));
    expect(shown()).toEqual(['status']);
    await click(button('To come'));
    expect(visit).toHaveBeenCalledWith(
        '/admin/booking/bookings',
        { from: '2027-06-19', state: 'next' },
        expect.anything(),
    );
});
