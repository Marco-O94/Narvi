import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { ConsentBanner } from '@/lib/consent';
import type { ConsentQuestion } from '@/lib/consent';
import { safeUrl } from '@/lib/safe-url';

type Words = {
    title: string;
    text: string;
    statistics: string;
    statisticsText: string;
    marketing: string;
    marketingText: string;
    refuse: string;
    selected: string;
    accept: string;
    saved: string;
    policy?: { label: string; href: string };
};

type Props = { data: Words };

// The same for every answer, and none in the colour of the site: none may look like the right one.
const answer =
    'h-auto min-h-11 flex-1 border-input px-5 py-2 text-base/6 font-semibold whitespace-normal';

export default function Consent({ data }: Props) {
    return (
        <ConsentBanner
            label={data.title}
            saved={data.saved}
            className="bg-card text-card-foreground"
        >
            {(question) => <Question words={data} {...question} />}
        </ConsentBanner>
    );
}

/** Also what the panel shows while the words are written. */
export function Question({
    words,
    purposes,
    choose,
}: ConsentQuestion & { words: Words }) {
    const id = useId();
    const [chosen, setChosen] = useState(
        purposes.filter(({ agreed }) => agreed).map(({ purpose }) => purpose),
    );

    const hasChoice = purposes.length > 1;

    return (
        <div className="flex flex-col gap-x-8 gap-y-4 p-5 text-sm/6 wrap-break-word @lg:px-6 @3xl:flex-row @3xl:items-center">
            <div
                className={`flex min-w-0 flex-1 flex-col gap-x-8 gap-y-3 ${hasChoice ? '' : '@3xl:flex-row @3xl:items-center'}`}
            >
                <div className="min-w-0 flex-2">
                    <p className="text-base/6 font-semibold">{words.title}</p>
                    <p className="mt-1 max-w-[72ch]">
                        {words.text}
                        {words.policy && (
                            <>
                                {' '}
                                <a
                                    href={safeUrl(words.policy.href)}
                                    className="underline underline-offset-4"
                                >
                                    {words.policy.label}
                                </a>
                            </>
                        )}
                    </p>
                </div>
                <ul
                    role="list"
                    className="flex min-w-0 flex-1 flex-col gap-x-8 gap-y-3 @lg:flex-row"
                >
                    {purposes.map(({ purpose, tools }) => {
                        const isMarketing = purpose === 'marketing';
                        const name = isMarketing
                            ? words.marketing
                            : words.statistics;
                        const about = `${id}-${purpose}`;

                        return (
                            <li
                                key={purpose}
                                className="flex min-w-0 flex-1 items-start gap-2.5"
                            >
                                {hasChoice && (
                                    <Checkbox
                                        id={about}
                                        className="mt-0.75 size-4.5"
                                        aria-describedby={`${about}-text`}
                                        checked={chosen.includes(purpose)}
                                        onCheckedChange={(on) =>
                                            setChosen(
                                                on === true
                                                    ? [...chosen, purpose]
                                                    : chosen.filter(
                                                          (other) =>
                                                              other !== purpose,
                                                      ),
                                            )
                                        }
                                    />
                                )}
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-x-2">
                                        {hasChoice ? (
                                            <Label
                                                htmlFor={about}
                                                className="text-sm/6 font-semibold"
                                            >
                                                {name}
                                            </Label>
                                        ) : (
                                            <p className="font-semibold">
                                                {name}
                                            </p>
                                        )}
                                        {tools.map((tool) => (
                                            <span
                                                key={tool}
                                                className="inline-flex min-h-6 items-center rounded-sm bg-muted px-2 text-xs/4 font-medium text-foreground"
                                            >
                                                {tool}
                                            </span>
                                        ))}
                                    </div>
                                    <p
                                        id={`${about}-text`}
                                        className="text-muted-foreground"
                                    >
                                        {isMarketing
                                            ? words.marketingText
                                            : words.statisticsText}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </div>
            <div
                className={`shrink-0 gap-2 ${hasChoice ? 'flex flex-col @3xl:w-50' : 'grid grid-cols-2 @3xl:w-70'}`}
            >
                <Button
                    type="button"
                    variant="outline"
                    className={answer}
                    onClick={() => choose([])}
                >
                    {words.refuse}
                </Button>
                {hasChoice && (
                    <Button
                        type="button"
                        variant="outline"
                        className={answer}
                        onClick={() => choose(chosen)}
                    >
                        {words.selected}
                    </Button>
                )}
                <Button
                    type="button"
                    variant="outline"
                    className={answer}
                    onClick={() =>
                        choose(purposes.map(({ purpose }) => purpose))
                    }
                >
                    {words.accept}
                </Button>
            </div>
        </div>
    );
}
