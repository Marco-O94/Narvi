import { Clock, Plus, X } from 'lucide-react';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { typed } from '@/lib/amounts';
import { t } from '@/lib/t';
import {
    grid,
    keyed,
    Line,
    Tick,
    Weekdays,
    withoutKey,
    thenFocus,
} from '@/pages/modules/booking/parts';

export type StoredHours = {
    kind: 'hours' | 'start';
    is_exception: boolean;
    from_date: string | null;
    until_date: string | null;
    weekdays: number[] | null;
    opens: string | null;
    closes: string | null;
    every_minutes: number | null;
    note: string | null;
};

export const hoursOf = (row: Partial<StoredHours>) =>
    keyed({
        kind: row.kind ?? ('hours' as const),
        is_exception: row.is_exception ?? false,
        from_date: row.from_date ?? '',
        until_date: row.until_date ?? '',
        weekdays: row.weekdays ?? [],
        opens: row.opens ?? '',
        closes: row.closes ?? '',
        every_minutes: String(row.every_minutes ?? ''),
        note: row.note ?? '',
    });

export type HoursRow = ReturnType<typeof hoursOf>;

export const sentHours = (rows: HoursRow[]) =>
    rows.map((row) => ({
        ...withoutKey(row),
        every_minutes: typed(row.every_minutes, 0),
    }));

/** When an offer or a resource can be booked. Closing days are a screen of their own. */
export function Hours({
    of,
    zone,
    rows,
    errors,
    onChange,
}: {
    /** Nights have no times, and only an offer by the hour has fixed starts. */
    of: 'night' | 'slot' | 'resource';
    /** The time zone by which the times count. */
    zone: string;
    rows: HoursRow[];
    errors: Record<string, string>;
    onChange: (rows: HoursRow[]) => void;
}) {
    const isByNight = of === 'night';

    return (
        <SectionCard
            id="hours"
            icon={Clock}
            title={isByNight ? t('Nights') : t('Hours')}
            description={
                !isByNight && rows.length > 0
                    ? t('Times in :zone.', { zone })
                    : undefined
            }
            action={
                <div className="flex flex-wrap gap-2">
                    {of === 'slot' && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                onChange([...rows, hoursOf({ kind: 'start' })])
                            }
                        >
                            <Plus aria-hidden="true" />
                            {t('Add a fixed start')}
                        </Button>
                    )}
                    <Button
                        id="add-hours"
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => onChange([...rows, hoursOf({})])}
                    >
                        <Plus aria-hidden="true" />
                        {isByNight ? t('Add nights') : t('Add hours')}
                    </Button>
                </div>
            }
        >
            {rows.length === 0 ? (
                <p className="text-sm/6 text-muted-foreground">
                    {isByNight
                        ? t('No nights set. Every night can be booked.')
                        : of === 'resource'
                          ? t(
                                'No hours set. It is there whenever the offer is.',
                            )
                          : t(
                                'No hours set. It follows the hours of its resources, and without those it can be booked day and night.',
                            )}
                </p>
            ) : (
                <AnimatedList className="divide-y">
                    {rows.map((row, index) => {
                        const change = (changed: Partial<HoursRow>) =>
                            onChange(
                                rows.map((other) =>
                                    other === row
                                        ? { ...row, ...changed }
                                        : other,
                                ),
                            );
                        const field = (
                            name:
                                | 'opens'
                                | 'closes'
                                | 'every_minutes'
                                | 'from_date'
                                | 'until_date',
                            label: string,
                            type: string,
                        ) => (
                            <Line
                                id={`schedule-${index}-${name}`}
                                label={label}
                                type={type}
                                inputMode={
                                    type === 'text' ? 'numeric' : undefined
                                }
                                error={errors[`schedule.${index}.${name}`]}
                                value={row[name]}
                                onChange={(value) => change({ [name]: value })}
                            />
                        );

                        return (
                            <AnimatedItem
                                key={row.key}
                                className="space-y-4 py-5 first:pt-0 last:pb-0"
                            >
                                <div className="flex items-start justify-between gap-4">
                                    <Weekdays
                                        value={row.weekdays}
                                        onChange={(weekdays) =>
                                            change({ weekdays })
                                        }
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label={t('Remove row :number', {
                                            number: index + 1,
                                        })}
                                        onClick={() =>
                                            thenFocus(
                                                () =>
                                                    onChange(
                                                        rows.filter(
                                                            (other) =>
                                                                other !== row,
                                                        ),
                                                    ),
                                                'add-hours',
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                </div>
                                <div className={grid.four}>
                                    {!isByNight &&
                                        field(
                                            'opens',
                                            row.kind === 'start'
                                                ? t('Starts at')
                                                : t('From', {}, 'time'),
                                            'time',
                                        )}
                                    {!isByNight &&
                                        row.kind === 'hours' &&
                                        field(
                                            'closes',
                                            t('Until', {}, 'time'),
                                            'time',
                                        )}
                                    {of === 'slot' &&
                                        row.kind === 'hours' &&
                                        field(
                                            'every_minutes',
                                            t('A start every, minutes'),
                                            'text',
                                        )}
                                    {field('from_date', t('First day'), 'date')}
                                    {field('until_date', t('Last day'), 'date')}
                                </div>
                                <Tick
                                    checked={row.is_exception}
                                    onChange={(is_exception) =>
                                        change({ is_exception })
                                    }
                                >
                                    {t(
                                        'An exception: on its days the other rows do not count',
                                    )}
                                </Tick>
                            </AnimatedItem>
                        );
                    })}
                </AnimatedList>
            )}
        </SectionCard>
    );
}
