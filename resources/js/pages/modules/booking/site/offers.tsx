import { usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { BlockImage } from '@/lib/block-image';
import { safeUrl } from '@/lib/safe-url';
import { Field, FieldError, link, other, Sheet } from '@/lib/site-parts';

/** Everything that can be booked, or what of it is free on some days. */
export default function Offers({
    offers,
    question,
    earliest,
    mostPeople,
    isSearch,
    problem,
    address,
    words,
}: {
    offers: {
        title: string;
        summary: string | null;
        image: string | null;
        price: string | null;
        href: string;
    }[];
    question: { from: string | null; until: string | null; people: number };
    /** Today, where the site is. */
    earliest: string;
    mostPeople: number;
    isSearch: boolean;
    /** Why the days that were asked for make no sense. */
    problem: string | null;
    address: string;
    words: Record<
        | 'title'
        | 'search'
        | 'from'
        | 'until'
        | 'people'
        | 'find'
        | 'all'
        | 'free'
        | 'none'
        | 'empty'
        | 'see',
        string
    >;
}) {
    const { errors } = usePage().props;

    return (
        <Sheet title={words.title}>
            <FieldError id="form-error" message={errors.form} />
            <form
                action={address}
                method="get"
                aria-label={words.search}
                className="mt-6 grid max-w-3xl items-end gap-4 rounded-lg border bg-card p-5 text-card-foreground @lg:grid-cols-2 @3xl:grid-cols-[1fr_1fr_7rem_auto]"
            >
                <Field
                    id="from"
                    name="from"
                    type="date"
                    label={words.from}
                    defaultValue={question.from ?? ''}
                    min={earliest}
                    required
                />
                <Field
                    id="until"
                    name="until"
                    type="date"
                    label={words.until}
                    defaultValue={question.until ?? ''}
                    min={earliest}
                />
                <Field
                    id="people"
                    name="people"
                    type="number"
                    label={words.people}
                    defaultValue={question.people}
                    min={1}
                    max={mostPeople}
                    required
                />
                <Button variant="outline" className={other}>
                    {words.find}
                </Button>
            </form>
            <div className="mt-3 max-w-3xl">
                <FieldError id="problem" message={problem ?? undefined} />
            </div>

            {isSearch && (
                <div className="mt-8 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
                    <h2 className="text-xl/7 font-semibold">{words.free}</h2>
                    <a href={safeUrl(address)} className={link}>
                        {words.all}
                    </a>
                </div>
            )}
            {offers.length === 0 && (
                <p role="status" className="mt-4 text-base/7">
                    {isSearch ? words.none : words.empty}
                </p>
            )}
            <ul
                role="list"
                className="mt-6 grid gap-x-8 gap-y-10 @2xl:grid-cols-2 @5xl:grid-cols-3"
            >
                {offers.map((offer) => (
                    <li key={offer.href} className="flex min-w-0 flex-col">
                        {offer.image && (
                            <BlockImage
                                src={offer.image}
                                alt=""
                                frame={3 / 2}
                                className="mb-4 aspect-3/2 w-full rounded-lg object-cover"
                            />
                        )}
                        {isSearch ? (
                            <h3 className="text-lg/7 font-semibold">
                                {offer.title}
                            </h3>
                        ) : (
                            <h2 className="text-lg/7 font-semibold">
                                {offer.title}
                            </h2>
                        )}
                        {offer.summary && (
                            <p className="mt-1 text-base/7">{offer.summary}</p>
                        )}
                        {offer.price && (
                            <p className="mt-2 font-semibold tabular-nums">
                                {offer.price}
                            </p>
                        )}
                        <p className="mt-3">
                            <a href={safeUrl(offer.href)} className={link}>
                                {words.see}
                                <span className="sr-only">: {offer.title}</span>
                            </a>
                        </p>
                    </li>
                ))}
            </ul>
        </Sheet>
    );
}
