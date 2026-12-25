import { usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { useEffect } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { BlockImage } from '@/lib/block-image';
import { measureView } from '@/lib/measure-once';
import { safeUrl } from '@/lib/safe-url';
import {
    Field,
    link,
    main,
    other,
    Part,
    select,
    Sheet,
    Status,
} from '@/lib/site-parts';
import { cn } from '@/lib/utils';
import { Rules } from './parts';

type Free = {
    /** The month, and the links to the ones around it. */
    title: string;
    previous: string | null;
    next: string | null;
    weekdays: { short: string; long: string }[];
    /** The empty places before the first day. */
    before: number;
    days: {
        number: number;
        name: string;
        /** Null when nothing is free. The page never says why. */
        href: string | null;
        isChosen: boolean;
    }[];
    /** Null until somebody chose a day of this month. */
    chosen: {
        day: string;
        starts: {
            key: string;
            time: string;
            until: string;
            /** For nights, in whole sentences. */
            when: string[];
            price: string | null;
            left: string | null;
            href: string;
        }[];
    } | null;
};

type Words = Record<
    | 'length'
    | 'choose'
    | 'people'
    | 'adults'
    | 'nights'
    | 'long'
    | 'resource'
    | 'any'
    | 'update'
    | 'previous'
    | 'next'
    | 'free'
    | 'taken'
    | 'legend'
    | 'legend_nights'
    | 'times'
    | 'stay'
    | 'none'
    | 'book'
    | 'closed'
    | 'questions'
    | 'all'
    | 'cancel',
    string
>;

/** One offer, its free days and the times of the chosen one. Each choice is an address, so it works without JavaScript. */
export default function Offer({
    offer,
    isByNight,
    question,
    limits,
    bands,
    problem,
    lengths,
    resources,
    free,
    zone,
    address,
    all,
    event,
    words,
}: {
    offer: {
        title: string;
        summary: string | null;
        description: string | null;
        pictures: { src: string; alt?: string | null }[];
        price: string | null;
        length: string | null;
        /** That a person answers first, or null. */
        answer: string | null;
        /** What each kind of children pays. */
        children: string[];
        rules: string[];
    };
    isByNight: boolean;
    question: {
        people: number;
        units: number;
        resource: number | null;
        date: string | null;
    };
    limits: Record<
        'min_people' | 'max_people' | 'min_units' | 'max_units',
        number
    >;
    /** The children that are counted apart from the adults, and how many come. */
    bands: { id: number; name: string; count: number }[];
    /** Why nothing is free for so many, or null. */
    problem: string | null;
    lengths: { value: number; text: string }[] | null;
    resources: { id: number; name: string }[];
    /** Null while nobody can book. */
    free: Free | null;
    zone: string;
    address: string;
    all: string;
    event: { sku: string; value: number; currency: string } | null;
    words: Words;
}) {
    const { errors } = usePage().props;
    const [first, ...rest] = offer.pictures;

    useEffect(() => {
        if (event) {
            measureView(event);
        }
    }, [event]);

    const hasForm =
        bands.length > 0 ||
        limits.max_people > limits.min_people ||
        (isByNight && limits.max_units > limits.min_units) ||
        lengths !== null ||
        resources.length > 1;

    return (
        <Sheet title={offer.title}>
            {errors.form && <Status sign="failed">{errors.form}</Status>}
            <div className="mt-6 grid items-start gap-x-14 gap-y-10 @4xl:grid-cols-[minmax(0,1fr)_26rem]">
                <div className="min-w-0">
                    {first && (
                        <BlockImage
                            src={first.src}
                            alt={first.alt ?? ''}
                            frame={3 / 2}
                            className="aspect-3/2 w-full rounded-lg object-cover"
                        />
                    )}
                    {rest.length > 0 && (
                        <ul role="list" className="mt-3 grid grid-cols-3 gap-3">
                            {rest.map(({ src, alt }) => (
                                <li key={src}>
                                    <BlockImage
                                        src={src}
                                        alt={alt ?? ''}
                                        frame={1}
                                        className="aspect-square w-full rounded-md object-cover"
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                    <div
                        className={cn(
                            'max-w-prose text-base/7',
                            first && 'mt-6',
                        )}
                    >
                        {free && (
                            // The month is below all of this on a phone.
                            <p className="mb-4 @4xl:hidden">
                                <a href="#days" className={link}>
                                    {words.choose}
                                </a>
                            </p>
                        )}
                        {offer.price && (
                            <p className="text-xl/8 font-semibold tabular-nums">
                                {offer.price}
                            </p>
                        )}
                        {offer.summary && (
                            <p className="mt-2 text-lg/8">{offer.summary}</p>
                        )}
                        {offer.length && (
                            <p className="mt-2">
                                {words.length}: {offer.length}
                            </p>
                        )}
                        {offer.description && (
                            <p className="mt-4 whitespace-pre-line">
                                {offer.description}
                            </p>
                        )}
                        {offer.children.length > 0 && (
                            <ul className="mt-4 space-y-1">
                                {offer.children.map((line) => (
                                    <li key={line}>{line}</li>
                                ))}
                            </ul>
                        )}
                        {offer.answer && (
                            <p className="mt-4 font-medium">{offer.answer}</p>
                        )}
                        <Rules title={words.cancel} lines={offer.rules} />
                    </div>
                </div>

                <div id="days" className="min-w-0 scroll-mt-6">
                    {free === null ? (
                        <Status sign="look">
                            {words.closed} {words.questions}
                        </Status>
                    ) : (
                        <>
                            <Part title={words.choose} className="mt-0">
                                {hasForm && (
                                    <form
                                        action={`${address}#days`}
                                        method="get"
                                        className="mt-5 grid items-end gap-4 @lg:grid-cols-2"
                                    >
                                        {limits.max_people >
                                            limits.min_people && (
                                            <Field
                                                id="people"
                                                name="people"
                                                type="number"
                                                label={
                                                    bands.length > 0
                                                        ? words.adults
                                                        : words.people
                                                }
                                                defaultValue={question.people}
                                                min={limits.min_people}
                                                max={limits.max_people}
                                                required
                                            />
                                        )}
                                        {bands.map(({ id, name, count }) => (
                                            <Field
                                                key={id}
                                                id={`children-${id}`}
                                                name={`children[${id}]`}
                                                type="number"
                                                label={name}
                                                defaultValue={count}
                                                min={0}
                                                max={limits.max_people}
                                            />
                                        ))}
                                        {isByNight &&
                                            limits.max_units >
                                                limits.min_units && (
                                                <Field
                                                    id="units"
                                                    name="units"
                                                    type="number"
                                                    label={words.nights}
                                                    defaultValue={
                                                        question.units
                                                    }
                                                    min={limits.min_units}
                                                    max={limits.max_units}
                                                    required
                                                />
                                            )}
                                        {lengths && (
                                            <Choice
                                                id="units"
                                                label={words.long}
                                                value={question.units}
                                            >
                                                {lengths.map(
                                                    ({ value, text }) => (
                                                        <option
                                                            key={value}
                                                            value={value}
                                                        >
                                                            {text}
                                                        </option>
                                                    ),
                                                )}
                                            </Choice>
                                        )}
                                        {resources.length > 1 && (
                                            <Choice
                                                id="resource"
                                                label={words.resource}
                                                value={question.resource ?? ''}
                                            >
                                                <option value="">
                                                    {words.any}
                                                </option>
                                                {resources.map(
                                                    ({ id, name }) => (
                                                        <option
                                                            key={id}
                                                            value={id}
                                                        >
                                                            {name}
                                                        </option>
                                                    ),
                                                )}
                                            </Choice>
                                        )}
                                        {question.date && (
                                            <input
                                                type="hidden"
                                                name="date"
                                                value={question.date}
                                            />
                                        )}
                                        <Button
                                            variant="outline"
                                            className={other}
                                        >
                                            {words.update}
                                        </Button>
                                    </form>
                                )}
                                {problem && (
                                    <Status sign="look">{problem}</Status>
                                )}
                                <Month
                                    free={free}
                                    words={words}
                                    legend={
                                        isByNight
                                            ? words.legend_nights
                                            : words.legend
                                    }
                                />
                            </Part>
                            {free.chosen && (
                                <section
                                    id="times"
                                    aria-labelledby="times-title"
                                    className="mt-8 scroll-mt-6"
                                >
                                    <h2
                                        id="times-title"
                                        className="text-lg/7 font-semibold tracking-tight"
                                    >
                                        {isByNight ? words.stay : words.times}
                                        <span className="block text-base/7 font-normal">
                                            {free.chosen.day}
                                        </span>
                                    </h2>
                                    {free.chosen.starts.length === 0 && (
                                        <p className="mt-3 text-base/7 font-medium">
                                            {words.none}
                                        </p>
                                    )}
                                    {isByNight ? (
                                        free.chosen.starts.map((start) => (
                                            <Stay
                                                key={start.key}
                                                start={start}
                                                book={words.book}
                                            />
                                        ))
                                    ) : (
                                        <Times
                                            starts={free.chosen.starts}
                                            zone={zone}
                                        />
                                    )}
                                </section>
                            )}
                        </>
                    )}
                </div>
            </div>
            <p className="mt-12">
                <a href={safeUrl(all)} className={link}>
                    {words.all}
                </a>
            </p>
        </Sheet>
    );
}

const Choice = ({
    id,
    label,
    value,
    children,
}: {
    id: string;
    label: string;
    value: string | number;
    children: ReactNode;
}) => (
    <Field id={id} label={label}>
        {(control) => (
            <select
                {...control}
                name={id}
                defaultValue={value}
                className={select}
            >
                {children}
            </select>
        )}
    </Field>
);

/** A free day is a link in a box, and another one only a number that is struck through: nobody needs to tell colours apart. */
function Month({
    free,
    words,
    legend,
}: {
    free: Free;
    words: Words;
    legend: string;
}) {
    const cells = [
        ...Array.from({ length: free.before }, () => null),
        ...free.days,
    ];
    const weeks = Array.from(
        { length: Math.ceil(cells.length / 7) },
        (_, week) => cells.slice(week * 7, week * 7 + 7),
    );
    const step = (href: string | null, label: string, Icon: typeof ArrowLeft) =>
        href ? (
            <a
                href={safeUrl(href)}
                aria-label={label}
                className="grid size-11 place-items-center rounded-md border border-input bg-card text-card-foreground hover:border-foreground"
            >
                <Icon aria-hidden="true" className="size-5" />
            </a>
        ) : (
            <span className="size-11" />
        );

    return (
        <>
            <div className="mt-6 flex items-center justify-between gap-4">
                {step(free.previous, words.previous, ArrowLeft)}
                <h3
                    id="month"
                    className="text-base/6 font-semibold first-letter:uppercase"
                >
                    {free.title}
                </h3>
                {step(free.next, words.next, ArrowRight)}
            </div>
            <table
                aria-labelledby="month"
                className="mt-3 w-full table-fixed border-separate border-spacing-1 text-center text-base tabular-nums"
            >
                <thead>
                    <tr>
                        {free.weekdays.map(({ short, long }) => (
                            <th
                                key={long}
                                scope="col"
                                abbr={long}
                                className="pb-1 text-sm/6 font-medium"
                            >
                                {short}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {weeks.map((week, index) => (
                        <tr key={index}>
                            {week.map((day, column) => (
                                <td key={column} className="p-0">
                                    {day?.href ? (
                                        <a
                                            href={safeUrl(day.href)}
                                            aria-label={`${day.name}, ${words.free}`}
                                            aria-current={
                                                day.isChosen
                                                    ? 'date'
                                                    : undefined
                                            }
                                            className="grid h-11 place-items-center rounded-md border border-input bg-card font-semibold text-card-foreground hover:border-foreground aria-[current]:border-foreground aria-[current]:bg-foreground aria-[current]:text-background"
                                        >
                                            {day.number}
                                        </a>
                                    ) : (
                                        day && (
                                            <span
                                                className={cn(
                                                    'grid h-11 place-items-center rounded-md text-current/70',
                                                    day.isChosen &&
                                                        'outline-2 outline-foreground',
                                                )}
                                            >
                                                <s aria-hidden="true">
                                                    {day.number}
                                                </s>
                                                <span className="sr-only">
                                                    {day.name}, {words.taken}
                                                </span>
                                            </span>
                                        )
                                    )}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
            <p className="mt-2 text-sm/6 text-current/80">{legend}</p>
        </>
    );
}

type Start = NonNullable<Free['chosen']>['starts'][number];

const Stay = ({ start, book }: { start: Start; book: string }) => (
    <div className="mt-3 rounded-lg border bg-card p-5 text-base/7 text-card-foreground">
        {start.when.map((line) => (
            <p key={line}>{line}</p>
        ))}
        {start.price && (
            <p className="mt-2 text-xl/8 font-semibold tabular-nums">
                {start.price}
            </p>
        )}
        {start.left && <p className="text-sm/6">{start.left}</p>}
        <Button asChild className={`${main} mt-4`}>
            <a href={safeUrl(start.href)}>{book}</a>
        </Button>
    </div>
);

const Times = ({ starts, zone }: { starts: Start[]; zone: string }) =>
    starts.length > 0 && (
        <>
            <ul role="list" className="mt-3 grid gap-2 @lg:grid-cols-2">
                {starts.map((start) => (
                    <li key={start.key}>
                        <a
                            href={safeUrl(start.href)}
                            className="flex min-h-12 flex-wrap items-baseline justify-between gap-x-4 rounded-md border border-input bg-card px-4 py-2.5 text-base/6 text-card-foreground hover:border-foreground"
                        >
                            <span className="font-semibold tabular-nums">
                                {start.time}
                                <span className="font-normal">
                                    {' '}
                                    – {start.until}
                                </span>
                            </span>
                            {start.price && (
                                <span className="tabular-nums">
                                    {start.price}
                                </span>
                            )}
                            {start.left && (
                                <span className="basis-full text-sm/6 text-current/80">
                                    {start.left}
                                </span>
                            )}
                        </a>
                    </li>
                ))}
            </ul>
            <p className="mt-2 text-sm/6 text-current/80">{zone}</p>
        </>
    );
