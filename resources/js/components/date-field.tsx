import { CalendarIcon, X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { enUS, it } from 'react-day-picker/locale';
import type { DayPickerLocale } from 'react-day-picker/locale';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { dateOf } from '@/lib/amounts';
import { own } from '@/lib/own';
import { language, t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** By the language of the panel, else English. */
const locales: Record<string, DayPickerLocale> = { it };

type DateFieldProps = {
    id?: string;
    /** With it, a form of the page sends the value. */
    name?: string;
    /** "2027-06-19", or empty. */
    value?: string;
    defaultValue?: string;
    onChange?: (value: string) => void;
    required?: boolean;
    disabled?: boolean;
    /** The first and the last day that can be chosen, as "2027-06-19". */
    min?: string;
    max?: string;
    className?: string;
    'aria-label'?: string;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
};

/** Midnight where the person is: "2027-06-19" alone would be midnight in UTC, the day before in America. */
function dayOf(value: string | undefined) {
    const day = new Date(`${value}T00:00`);

    return Number.isNaN(day.getTime()) ? undefined : day;
}

/** Sweden writes "2027-06-19", in the time zone of the person. */
const written = (day: Date) => day.toLocaleDateString('sv');

/** A day chosen from a calendar. Every date field of the panel is this one. */
export function DateField({
    id,
    name,
    value: given,
    defaultValue = '',
    onChange,
    required = false,
    disabled = false,
    min,
    max,
    className,
    'aria-label': label,
    'aria-invalid': invalid,
    'aria-describedby': described,
}: DateFieldProps) {
    const fieldId = useId();
    const [open, setOpen] = useState(false);
    const [kept, setKept] = useState(defaultValue);
    const [asked, setAsked] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const value = given ?? kept;
    const day = dayOf(value);
    const first = dayOf(min);
    const last = dayOf(max);
    const isMissing = asked && value === '';
    const canClear = !required && !disabled && value !== '';
    const thisYear = new Date().getFullYear();

    // As if it was typed in the input: the form around it hears of the change, and its errors go away.
    const write = (next: string) => {
        Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!.call(input.current, next);
        input.current!.dispatchEvent(new Event('input', { bubbles: true }));
    };

    return (
        <div className={cn('relative min-w-0', className)}>
            {/* Not type="hidden": the browser would not stop a form for an empty one. */}
            <input
                ref={input}
                name={name}
                value={value}
                required={required}
                disabled={disabled}
                tabIndex={-1}
                aria-hidden="true"
                autoComplete="off"
                className="sr-only"
                // The panel leads to the first control of a field, which is this one.
                onFocus={() => trigger.current?.focus()}
                onChange={({ target }) => {
                    setKept(target.value);
                    onChange?.(target.value);
                }}
                onInvalid={(event) => {
                    // The browser would lead to this input, which nobody sees.
                    event.preventDefault();
                    setAsked(true);

                    if (
                        event.currentTarget.form?.querySelector(
                            ':is(input, select, textarea):invalid',
                        ) === event.currentTarget
                    ) {
                        trigger.current?.focus();
                    }
                }}
            />
            {/* Modal, so that it keeps the focus also inside a dialog. */}
            <Popover modal open={open} onOpenChange={setOpen}>
                <PopoverTrigger
                    ref={trigger}
                    type="button"
                    // A plain button cannot say its value beside its label, nor that it is required.
                    role="combobox"
                    id={id}
                    disabled={disabled}
                    aria-label={label}
                    aria-invalid={invalid || isMissing || undefined}
                    aria-required={required || undefined}
                    aria-describedby={
                        [described, isMissing && `${fieldId}-missing`]
                            .filter(Boolean)
                            .join(' ') || undefined
                    }
                    className={cn(
                        'flex h-10 w-full min-w-0 items-center gap-2 rounded-md border border-input bg-card px-3 py-1 text-left text-base transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-danger aria-invalid:ring-danger/30 md:h-9 md:text-sm',
                        canClear && 'pr-10',
                    )}
                >
                    <CalendarIcon
                        aria-hidden="true"
                        className="size-4 shrink-0 text-muted-foreground"
                    />
                    <span
                        id={`${fieldId}-day`}
                        className={cn(
                            'truncate',
                            !day && 'text-muted-foreground',
                        )}
                    >
                        {day ? dateOf(`${value}T00:00`) : t('Choose a day')}
                    </span>
                </PopoverTrigger>
                <PopoverContent
                    align="start"
                    aria-label={t('Choose a day')}
                    className="w-auto p-0"
                    // A dialog around it takes the focus back while it opens, and then it would go to an arrow.
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        (event.currentTarget as HTMLElement)
                            .querySelector<HTMLElement>(
                                '[role=gridcell] button[tabindex="0"]',
                            )
                            ?.focus();
                    }}
                    // Another month is no change of the form around it, which React would tell also from here.
                    onChange={(event) => event.stopPropagation()}
                >
                    <Calendar
                        mode="single"
                        // A second click on the chosen day keeps it.
                        required
                        locale={own(locales, language()) ?? enUS}
                        captionLayout="dropdown"
                        // shortcut: no day before 1800 or more than 20 years from now, unless min or max says so. Widen it when somebody needs one.
                        startMonth={first ?? new Date(1800, 0)}
                        endMonth={
                            last ??
                            new Date(
                                Math.max(
                                    thisYear + 20,
                                    day?.getFullYear() ?? 0,
                                    first?.getFullYear() ?? 0,
                                ),
                                11,
                            )
                        }
                        defaultMonth={day}
                        disabled={[
                            ...(first ? [{ before: first }] : []),
                            ...(last ? [{ after: last }] : []),
                        ]}
                        selected={day}
                        onSelect={(chosen) => {
                            write(written(chosen));
                            setOpen(false);
                        }}
                    />
                </PopoverContent>
            </Popover>
            {canClear && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    id={`${fieldId}-clear`}
                    aria-label={t('Clear the day')}
                    aria-labelledby={`${fieldId}-clear ${fieldId}-day`}
                    className="absolute top-0 right-0 h-10 min-h-0 text-muted-foreground md:h-9"
                    onClick={() => {
                        write('');
                        trigger.current?.focus();
                    }}
                >
                    <X aria-hidden="true" />
                </Button>
            )}
            {isMissing && (
                <InputError
                    id={`${fieldId}-missing`}
                    message={t('This cannot be empty.')}
                    className="mt-2"
                />
            )}
        </div>
    );
}

/** A day and a time, as "2027-06-19T09:30", or empty. A day alone begins at midnight. */
export function MomentField({
    name,
    value: given,
    defaultValue = '',
    onChange,
    ...field
}: DateFieldProps) {
    const [kept, setKept] = useState(defaultValue);
    const [isEmptied, setIsEmptied] = useState(false);
    const value = given ?? kept;
    const [day, time = ''] = value.split('T');

    const change = (next: string) => {
        setKept(next);
        onChange?.(next);
    };

    return (
        <div
            role="group"
            aria-labelledby={field.id && `${field.id}-label`}
            className="flex flex-wrap gap-2"
        >
            {name && <input type="hidden" name={name} value={value} />}
            <DateField
                {...field}
                className="min-w-40 flex-1"
                value={day}
                onChange={(next) =>
                    change(next && `${next}T${time || '00:00'}`)
                }
            />
            <Input
                type="time"
                id={field.id && `${field.id}-time`}
                aria-label={t('Time')}
                aria-invalid={field['aria-invalid']}
                aria-describedby={field['aria-describedby']}
                className="w-auto min-w-28 flex-1 tabular-nums"
                disabled={field.disabled || day === ''}
                // The browser says "" while the hours are typed again: "00:00" would take the minutes away.
                value={isEmptied ? '' : time}
                onChange={({ target }) => {
                    setIsEmptied(target.value === '');
                    change(`${day}T${target.value || '00:00'}`);
                }}
                onBlur={() => setIsEmptied(false)}
            />
        </div>
    );
}
