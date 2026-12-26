// @vitest-environment jsdom
import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import type { Root } from 'react-dom/client';
import {
    afterAll,
    afterEach,
    beforeEach,
    expect,
    test,
    vi,
} from 'vite-plus/test';
import { DateField, MomentField } from '@/components/date-field';
import {
    chooseDay,
    dayIn,
    lookAt,
    openCalendar,
} from '@/components/date-field.testing';
import { FieldRow } from '@/components/field-row';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { speak } from '@/lib/t';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
vi.stubGlobal(
    'ResizeObserver',
    class {
        observe() {}
        unobserve() {}
        disconnect() {}
    },
);

const zone = process.env.TZ;
let root: Root;

const show = (content: ReactNode) => act(async () => root.render(content));
const trigger = () => document.getElementById('day') as HTMLButtonElement;
const calendar = () =>
    document.querySelector<HTMLElement>('[data-slot="popover-content"]');
const cell = (day: string) =>
    calendar()!.querySelector<HTMLButtonElement>(`[data-day="${day}"] button`)!;
const named = (name: string) =>
    document.querySelector<HTMLButtonElement>(`[aria-label="${name}"]`);
const press = (key: string) =>
    act(async () => {
        document.activeElement!.dispatchEvent(
            new KeyboardEvent('keydown', { key, bubbles: true }),
        );
    });
/** Radix gives the focus back a moment after it closes. */
const settle = () => act(async () => new Promise((done) => setTimeout(done)));
const sent = () =>
    Object.fromEntries(new FormData(document.querySelector('form')!));

beforeEach(() => {
    root = createRoot(document.body.appendChild(document.createElement('div')));
});
afterEach(async () => {
    await act(async () => root.unmount());
    document.body.innerHTML = '';
    await speak();
});
afterAll(() => {
    process.env.TZ = zone;
});

test('it says the day and shows its calendar in the language of the panel', async () => {
    await show(<DateField id="day" value="2027-06-19" />);
    expect(trigger().textContent).toBe('Jun 19, 2027');
    await openCalendar('day');
    const weekdays = () =>
        [...calendar()!.querySelectorAll('thead th')].map(
            (day) => day.ariaLabel,
        );
    expect(weekdays()[0]).toBe('Sunday');
    expect(named('Go to the Next Month')).toBeTruthy();
    await press('Escape');

    await speak('it');
    await show(<DateField key="it" id="day" value="2027-06-19" />);
    expect(trigger().textContent).toBe('19 giu 2027');
    await openCalendar('day');
    expect(weekdays()[0]).toBe('lunedì');
    expect(named('Vai al mese successivo')).toBeTruthy();
    expect(calendar()!.querySelector('select')!.textContent).toContain('giu');

    await show(<DateField key="empty" id="day" value="" />);
    expect(trigger().textContent).toBe('Scegli un giorno');
});

test.each(['America/Los_Angeles', 'Pacific/Kiritimati', 'Europe/Rome'])(
    'the chosen day is the same day in %s, given to the screen and to the form',
    async (place) => {
        process.env.TZ = place;
        const chosen = vi.fn();
        const changed = vi.fn();
        await show(
            <form onChange={changed}>
                <DateField
                    id="day"
                    name="day"
                    defaultValue="2027-03-28"
                    onChange={chosen}
                />
            </form>,
        );
        expect(trigger().textContent).toBe('Mar 28, 2027');
        expect(sent()).toEqual({ day: '2027-03-28' });

        await chooseDay('day', '2027-01-01');
        expect(chosen.mock.calls).toEqual([['2027-01-01']]);
        expect(sent()).toEqual({ day: '2027-01-01' });
        expect(trigger().textContent).toBe('Jan 1, 2027');
        // The errors of a form go away with a change.
        expect(changed).toHaveBeenCalledTimes(1);
        expect(calendar()).toBeNull();
        await settle();
        expect(document.activeElement).toBe(trigger());
    },
);

test('the days before the first and after the last cannot be chosen', async () => {
    const chosen = vi.fn();
    await show(
        <DateField
            id="day"
            value="2027-06-19"
            min="2027-06-10"
            max="2027-06-20"
            onChange={chosen}
        />,
    );
    await openCalendar('day');
    expect(cell('2027-06-09').ariaDisabled).toBe('true');
    expect(cell('2027-06-10').ariaDisabled).toBeNull();
    await act(async () => cell('2027-06-09').click());
    await act(async () => cell('2027-06-21').click());
    expect(chosen).not.toHaveBeenCalled();
    await act(async () => cell('2027-06-10').click());
    expect(chosen).toHaveBeenCalledWith('2027-06-10');
});

test('the arrows move in the calendar, and it opens at the chosen day', async () => {
    await show(<DateField id="day" value="2027-06-19" />);
    await openCalendar('day');
    expect(document.activeElement).toBe(cell('2027-06-19'));
    await press('ArrowRight');
    expect(document.activeElement).toBe(cell('2027-06-20'));
});

test('what leads to the first control of the field leads to its button', async () => {
    await show(<DateField id="day" />);
    await act(async () => document.querySelector('input')!.focus());
    expect(document.activeElement).toBe(trigger());
});

test('a day that is not needed can be cleared', async () => {
    const chosen = vi.fn();
    await show(
        <form>
            <DateField
                id="day"
                name="day"
                defaultValue="2027-06-19"
                onChange={chosen}
            />
        </form>,
    );
    await act(async () => named('Clear the day')!.click());
    expect(chosen).toHaveBeenCalledWith('');
    expect(sent()).toEqual({ day: '' });
    expect(named('Clear the day')).toBeNull();
    expect(document.activeElement).toBe(trigger());

    await show(<DateField id="day" value="2027-06-19" required />);
    expect(named('Clear the day')).toBeNull();
});

test('a form without a day that it needs is not sent, and says so at the field', async () => {
    const submitted = vi.fn((event: { preventDefault: () => void }) =>
        event.preventDefault(),
    );
    await show(
        <form onSubmit={submitted}>
            <FieldRow id="day" label="First day" required>
                {(control) => <DateField {...control} name="day" />}
            </FieldRow>
            <button>Send</button>
        </form>,
    );
    const send = () =>
        act(async () =>
            document.querySelector<HTMLButtonElement>('form > button')!.click(),
        );
    await send();
    expect(submitted).not.toHaveBeenCalled();
    expect(document.activeElement).toBe(trigger());
    expect(trigger().getAttribute('aria-invalid')).toBe('true');
    const described = () =>
        trigger()
            .getAttribute('aria-describedby')!
            .split(' ')
            .map((id) => document.getElementById(id)!.textContent);
    expect(trigger().getAttribute('aria-required')).toBe('true');
    expect(described()).toEqual(['This cannot be empty.']);

    await chooseDay('day', '2027-06-19');
    expect(trigger().hasAttribute('aria-describedby')).toBe(false);
    await send();
    expect(submitted).toHaveBeenCalledTimes(1);
});

test('in a dialog only the calendar closes', async () => {
    const closed = vi.fn();
    await show(
        <Dialog open onOpenChange={closed}>
            <DialogContent aria-describedby={undefined}>
                <DialogTitle>New</DialogTitle>
                <DateField id="day" defaultValue="2027-06-19" />
            </DialogContent>
        </Dialog>,
    );
    await openCalendar('day');
    await settle();
    expect(document.activeElement).toBe(cell('2027-06-19'));
    await press('ArrowRight');
    expect(document.activeElement).toBe(cell('2027-06-20'));
    expect(calendar()!.style.pointerEvents).toBe('auto');
    await press('Escape');
    expect(calendar()).toBeNull();
    await settle();
    expect(document.activeElement).toBe(trigger());

    await openCalendar('day');
    // Radix listens for a press outside a moment after it opens.
    await settle();
    await act(async () => {
        const day = cell('2027-06-21');
        day.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
        day.click();
    });
    expect(dayIn('day')).toBe('2027-06-21');
    expect(closed).not.toHaveBeenCalled();
});

test('a moment is a day and a time, and begins at midnight', async () => {
    await show(
        <form>
            <MomentField id="day" name="from" />
        </form>,
    );
    const time = () => document.getElementById('day-time') as HTMLInputElement;
    expect(time().disabled).toBe(true);
    await openCalendar('day');
    await lookAt('2027-06-19');
    await act(async () => cell('2027-06-19').click());
    expect(sent()).toEqual({ from: '2027-06-19T00:00' });

    const type = (value: string) =>
        act(async () => {
            Object.getOwnPropertyDescriptor(
                HTMLInputElement.prototype,
                'value',
            )!.set!.call(time(), value);
            time().dispatchEvent(new Event('input', { bubbles: true }));
        });
    await type('09:30');
    expect(sent()).toEqual({ from: '2027-06-19T09:30' });
    // The hours are deleted to type others.
    await type('');
    expect(time().value).toBe('');
    expect(sent()).toEqual({ from: '2027-06-19T00:00' });
    await act(async () =>
        time().dispatchEvent(new FocusEvent('focusout', { bubbles: true })),
    );
    expect(time().value).toBe('00:00');
    await act(async () => named('Clear the day')!.click());
    expect(sent()).toEqual({ from: '' });
});
