import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { priced } from '@/lib/amounts';
import { t, tn } from '@/lib/t';
import {
    Choice,
    dayText,
    grid,
    Line,
    textLink,
} from '@/pages/modules/booking/parts';

/** What a form that tries a date knows of an offer. */
export type TrialOffer = {
    id: number;
    title: string;
    unit: 'night' | 'slot';
    unit_minutes: number | null;
    min_units: number;
    max_units: number;
    min_people: number;
    max_people: number;
    timezone: string;
    /** The children that are counted apart from the adults. */
    bands: { id: number; name: string; counts: boolean }[];
    resources: { id: number; name: string }[];
};

export type Tried = {
    /** What a form sends to choose it. */
    key: string;
    time: string;
    ends: string;
    refusal: string | null;
    says: string | null;
    /** Whether a person may take it all the same. */
    beyond: boolean;
    left: number;
    resource: string | null;
    resource_id: number | null;
    price: {
        currency: string;
        total: number;
        due: number;
        lines: {
            per: string;
            amount: number;
            people: number;
            units: number;
            dates: string[];
            total: number;
            adults?: true;
            /** The kind of children that it is for. */
            band?: string;
            /** Of the price list, from 1. */
            row: number;
        }[];
    } | null;
};

export type Answer = {
    starts: Tried[];
    says: string | null;
    near: { date: string; time: string }[];
};

export type Asked = {
    date: string;
    /** Empty for all the starts of the day. */
    time: string;
    /** The adults, when children are counted apart. */
    people: string;
    /** How many, by the id of the band. */
    children: Record<string, string>;
    units: string;
    resource: string;
};

/** What a form sends of it. */
export const childrenOf = ({ children }: Asked) =>
    Object.fromEntries(
        Object.entries(children)
            .filter(([, count]) => Number(count) > 0)
            .map(([id, count]) => [id, Number(count)]),
    );

export const askedOf = (
    offer: TrialOffer,
    preset: Partial<Asked> = {},
): Asked => ({
    date: '',
    time: '',
    people: String(Math.max(offer.min_people, Math.min(2, offer.max_people))),
    children: {},
    units: String(offer.min_units),
    resource: '',
    ...preset,
});

const times = (
    {
        amount,
        people,
        units,
        adults,
        band,
    }: {
        amount: number;
        people: number;
        units: number;
        adults?: true;
        band?: string;
    },
    currency: string,
) =>
    [
        priced(amount, currency),
        band
            ? `× ${people}, ${band}`
            : people > 1 &&
              `× ${adults ? tn(':count adult|:count adults', people) : tn(':count person|:count people', people)}`,
        units > 1 && `× ${units}`,
    ]
        .filter(Boolean)
        .join(' ');

/**
 * Asks what visitors would be offered on a day. With onChoose a person takes one of the starts.
 */
export function Trial({
    offer,
    asked,
    onAsk,
    isFixed = false,
    without,
    chosen,
    onChoose,
}: {
    offer: TrialOffer;
    asked: Asked;
    onAsk: (asked: Asked) => void;
    /** The party and the length stay, for a booking that is moved. */
    isFixed?: boolean;
    /** The id of the booking that is moved: its own place counts as free. */
    without?: number;
    chosen?: Tried | null;
    onChoose?: (start: Tried | null) => void;
}) {
    const { submit } = useHttp<Record<string, never>, Answer>({});
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [state, setState] = useState<'still' | 'loading' | 'failed'>('still');
    const last = useRef('');
    const isByNight = offer.unit === 'night';
    const isComplete =
        /^\d{4}-\d\d-\d\d$/.test(asked.date) &&
        Number(asked.people) > 0 &&
        Number(asked.units) > 0;
    const url = isComplete
        ? `/admin/booking/offers/${offer.id}/try?${new URLSearchParams(
              Object.entries({
                  date: asked.date,
                  time: asked.time,
                  people: asked.people,
                  units: asked.units,
                  resource: asked.resource,
                  without: String(without ?? ''),
                  ...Object.fromEntries(
                      Object.entries(childrenOf(asked)).map(([id, count]) => [
                          `children[${id}]`,
                          String(count),
                      ]),
                  ),
              }).filter(([, value]) => value !== ''),
          )}`
        : '';

    const load = () => {
        last.current = url;
        onChoose?.(null);

        if (url === '') {
            setAnswer(null);
            setState('still');

            return;
        }

        setState('loading');
        submit({ url, method: 'get' })
            .then((answer) => {
                // A slow answer to an earlier question.
                if (last.current === url) {
                    setAnswer(answer);
                    setState('still');

                    const [only, ...others] = answer.starts;

                    if (only && !only.refusal && others.length === 0) {
                        onChoose?.(only);
                    }
                }
            })
            .catch(() => {
                if (last.current === url) {
                    setAnswer(null);
                    setState('failed');
                }
            });
    };

    useEffect(() => {
        load();
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    const field = (
        name: 'date' | 'time' | 'people' | 'units',
        label: string,
        type: string,
        hint?: string,
    ) => (
        <Line
            id={`try-${name}`}
            label={label}
            type={type}
            min={type === 'number' ? 1 : undefined}
            hint={hint}
            value={asked[name]}
            onChange={(value) => onAsk({ ...asked, [name]: value })}
        />
    );

    return (
        <div className="space-y-4">
            <div className={grid.four}>
                {field('date', isByNight ? t('Arrival') : t('Day'), 'date')}
                {!isFixed &&
                    field(
                        'people',
                        offer.bands.length > 0 ? t('Adults') : t('People'),
                        'number',
                    )}
                {!isFixed &&
                    offer.bands.map(({ id, name, counts }) => (
                        <Line
                            key={id}
                            id={`try-children-${id}`}
                            label={name}
                            type="number"
                            min={0}
                            hint={counts ? undefined : t('They take no place.')}
                            value={asked.children[id] ?? ''}
                            onChange={(count) =>
                                onAsk({
                                    ...asked,
                                    children: {
                                        ...asked.children,
                                        [id]: count,
                                    },
                                })
                            }
                        />
                    ))}
                {!isFixed &&
                    (isByNight || offer.max_units > 1) &&
                    field(
                        'units',
                        isByNight ? t('Nights') : t('Length'),
                        'number',
                        isByNight
                            ? undefined
                            : t('Times :count minutes.', {
                                  count: offer.unit_minutes ?? '',
                              }),
                    )}
                {offer.resources.length > 1 && (
                    <Choice
                        id="try-resource"
                        label={t('Resource')}
                        none={isFixed ? t('As now, or any') : t('Any')}
                        value={asked.resource}
                        options={offer.resources.map(({ id, name }) => [
                            String(id),
                            name,
                        ])}
                        onChange={(resource) => onAsk({ ...asked, resource })}
                    />
                )}
                {!isByNight &&
                    field(
                        'time',
                        t('Time'),
                        'time',
                        t('Empty shows the whole day.'),
                    )}
            </div>

            <div aria-live="polite" aria-busy={state === 'loading'}>
                {state === 'loading' && answer === null && (
                    <p className="flex items-center gap-2 text-sm/6 text-muted-foreground">
                        <Spinner />
                        {t('Looking')}
                    </p>
                )}
                {state === 'failed' && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            <p>{t('The site did not answer.')}</p>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="text-foreground"
                                onClick={load}
                            >
                                {t('Try again')}
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}
                {answer && (
                    <div
                        className={
                            state === 'loading'
                                ? 'space-y-3 opacity-60'
                                : 'space-y-3'
                        }
                    >
                        {answer.says && (
                            <p className="text-sm/6">{answer.says}</p>
                        )}
                        {answer.starts.length > 0 && (
                            <ul className="-mx-3 divide-y">
                                {answer.starts.map((start) => (
                                    <Start
                                        key={start.key}
                                        start={start}
                                        isByNight={isByNight}
                                        isAlone={answer.starts.length === 1}
                                        isChosen={chosen?.key === start.key}
                                        onChoose={
                                            onChoose && (() => onChoose(start))
                                        }
                                    />
                                ))}
                            </ul>
                        )}
                        {answer.near.length > 0 && (
                            <p className="text-sm/6">
                                {t(
                                    isByNight
                                        ? 'Free on days near it:'
                                        : 'Free near it:',
                                )}{' '}
                                {answer.near.map(({ date, time }, index) => (
                                    <span key={`${date} ${time}`}>
                                        {index > 0 && ', '}
                                        <button
                                            type="button"
                                            className={textLink}
                                            onClick={() =>
                                                onAsk({
                                                    ...asked,
                                                    date,
                                                    time: '',
                                                })
                                            }
                                        >
                                            {dayText(date)}
                                            {!isByNight && `, ${time}`}
                                        </button>
                                    </span>
                                ))}
                            </p>
                        )}
                        <p className="text-xs/5 text-muted-foreground">
                            {t('Times in :zone.', { zone: offer.timezone })}
                        </p>
                    </div>
                )}
            </div>
        </div>
    );
}

function Start({
    start,
    isByNight,
    isAlone,
    isChosen,
    onChoose,
}: {
    start: Tried;
    isByNight: boolean;
    isAlone: boolean;
    isChosen: boolean;
    onChoose?: () => void;
}) {
    const isOpen = start.refusal === null;
    const content = (
        <span className="grid min-w-0 flex-1 gap-1">
            <span className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <span className="font-medium tabular-nums">
                    {isByNight
                        ? t('Arrival from :from, departure until :until', {
                              from: start.time,
                              until: start.ends,
                          })
                        : t(':from to :until', {
                              from: start.time,
                              until: start.ends,
                          })}
                </span>
                {isOpen ? (
                    <span className="tabular-nums">
                        {start.price
                            ? priced(start.price.total, start.price.currency)
                            : t('Free', {}, 'price')}
                    </span>
                ) : (
                    <StatusBadge state="off">
                        {start.refusal === 'full'
                            ? t('Full', {}, 'place')
                            : t('Not offered')}
                    </StatusBadge>
                )}
            </span>
            {start.says && <span className="text-xs/5">{start.says}</span>}
            {start.resource && (
                <span className="text-xs/5 text-muted-foreground">
                    {isOpen && start.left > 1
                        ? tn(
                              ':name, :count place left|:name, :count places left',
                              start.left,
                              { name: start.resource },
                          )
                        : start.resource}
                </span>
            )}
            {isAlone &&
                start.price &&
                // One line that is the whole price says it twice at the desk.
                !(
                    onChoose &&
                    start.price.lines.length === 1 &&
                    start.price.lines[0].total === start.price.lines[0].amount
                ) && (
                    <span className="grid text-xs/5 text-muted-foreground tabular-nums">
                        {start.price.lines.map((line, index) => (
                            <span
                                key={index}
                                className="flex flex-wrap justify-between gap-x-4"
                            >
                                <span>
                                    {/* The desk looks for the price, and not for the row. */}
                                    {onChoose
                                        ? times(line, start.price!.currency)
                                        : t(
                                              'Row :row of the price list: :sum',
                                              {
                                                  row: line.row,
                                                  sum: times(
                                                      line,
                                                      start.price!.currency,
                                                  ),
                                              },
                                          )}
                                </span>
                                <span>
                                    {priced(line.total, start.price!.currency)}
                                </span>
                            </span>
                        ))}
                        {!onChoose && start.price.total > 0 && (
                            <span className="flex justify-between gap-x-4">
                                <span>{t('Paid online when booking')}</span>
                                <span>
                                    {priced(
                                        start.price.due,
                                        start.price.currency,
                                    )}
                                </span>
                            </span>
                        )}
                    </span>
                )}
        </span>
    );
    const className = 'flex items-start gap-3 px-3 py-2.5 text-sm/5';

    return (
        <li>
            {onChoose ? (
                <label
                    className={`${className} ${isOpen || start.beyond ? 'cursor-pointer has-checked:bg-muted' : 'opacity-70'}`}
                >
                    <input
                        type="radio"
                        name="start"
                        className="mt-0.5 accent-foreground"
                        disabled={!isOpen && !start.beyond}
                        checked={isChosen}
                        onChange={onChoose}
                    />
                    {content}
                </label>
            ) : (
                <div className={className}>{content}</div>
            )}
        </li>
    );
}

/** Said before a person takes what no visitor could. */
export const Beyond = ({ start }: { start: Tried | null | undefined }) =>
    start?.beyond ? (
        <Alert variant="warning">
            <AlertDescription>
                <p>
                    {t(
                        'No visitor could book this: :why You can do it all the same, because there is room.',
                        { why: start.says ?? '' },
                    )}
                </p>
            </AlertDescription>
        </Alert>
    ) : null;
