import { act } from 'react';

const calendar = () =>
    document.querySelector<HTMLElement>('[data-slot="popover-content"]')!;

/** What a form sends for the date field with this id. */
export const dayIn = (id: string) =>
    document
        .getElementById(id)!
        .parentElement!.querySelector<HTMLInputElement>('input')!.value;

export const openCalendar = (id: string) =>
    act(async () => document.getElementById(id)!.click());

/** Goes to the month of "2027-06-19" in the calendar that is open. */
export async function lookAt(day: string) {
    const [year, month] = day.split('-').map(Number);

    // The month is first in the languages of the panel.
    for (const [index, value] of [
        [1, year],
        [0, month - 1],
    ]) {
        await act(async () => {
            const select = calendar().querySelectorAll('select')[index];
            select.value = String(value);
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }
}

/** For the tests: chooses "2027-06-19" as a person does. */
export async function chooseDay(id: string, day: string) {
    await openCalendar(id);
    await lookAt(day);
    await act(async () =>
        calendar()
            .querySelector<HTMLElement>(
                `[data-day="${day}"]:not([data-outside]) button`,
            )!
            .click(),
    );
}
