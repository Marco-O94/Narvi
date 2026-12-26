// @vitest-environment jsdom
import { act } from 'react';
import { createPortal } from 'react-dom';
import { createRoot } from 'react-dom/client';
import { expect, test, vi } from 'vite-plus/test';
import {
    DataCell,
    DataTable,
    DataTableRow,
    NameCell,
} from '@/components/data-table';

vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);

test('a click anywhere in a row presses its title, but not one on something else or in a dialog of the row', () => {
    const opened = vi.fn();
    const container = document.createElement('div');
    document.body.append(container);
    act(() =>
        createRoot(container).render(
            <DataTable columns={[{ title: 'Name' }, { title: 'State' }]}>
                <DataTableRow key="one">
                    <NameCell
                        title={<button onClick={opened}>One</button>}
                        meta="/one"
                    />
                    <DataCell>
                        <i>Draft</i>
                        <a href="#menu">
                            <b>Menu</b>
                        </a>
                        {createPortal(<u>Dialog</u>, document.body)}
                    </DataCell>
                </DataTableRow>
            </DataTable>,
        ),
    );
    const press = (selector: string) =>
        act(() => document.querySelector<HTMLElement>(selector)!.click());

    press('i');
    expect(opened).toHaveBeenCalledTimes(1);
    press('tbody button');
    expect(opened).toHaveBeenCalledTimes(2);
    press('b');
    press('u');
    expect(opened).toHaveBeenCalledTimes(2);
});
