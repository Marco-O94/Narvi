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

// The same for every answer: none may look like the right one.
const answer =
    'h-auto min-h-11 w-full px-5 py-2 text-base font-semibold whitespace-normal @lg:w-auto @lg:flex-1';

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

function Question({
    words,
    purposes,
    choose,
}: ConsentQuestion & { words: Words }) {
    const id = useId();
    const [chosen, setChosen] = useState(
        purposes.filter(({ agreed }) => agreed).map(({ purpose }) => purpose),
    );

    return (
        <div className="space-y-4 p-5 text-sm/6 wrap-break-word @lg:p-6">
            <div className="space-y-1">
                <p className="text-base/6 font-semibold">{words.title}</p>
                <p>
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
            <ul role="list" className="space-y-3">
                {purposes.map(({ purpose, tools }) => {
                    const isMarketing = purpose === 'marketing';
                    const name = isMarketing
                        ? words.marketing
                        : words.statistics;
                    const about = `${id}-${purpose}`;

                    return (
                        <li key={purpose} className="flex items-start gap-3">
                            {purposes.length > 1 && (
                                <Checkbox
                                    id={about}
                                    className="mt-1"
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
                                {purposes.length > 1 ? (
                                    <Label
                                        htmlFor={about}
                                        className="text-sm/6 font-semibold"
                                    >
                                        {name}
                                    </Label>
                                ) : (
                                    <p className="font-semibold">{name}</p>
                                )}
                                <p id={`${about}-text`}>
                                    {isMarketing
                                        ? words.marketingText
                                        : words.statisticsText}
                                    {tools.length > 0 && ` ${tools.join(', ')}`}
                                </p>
                            </div>
                        </li>
                    );
                })}
            </ul>
            <div className="flex flex-col gap-3 @lg:flex-row">
                <Button
                    type="button"
                    className={answer}
                    onClick={() => choose([])}
                >
                    {words.refuse}
                </Button>
                {purposes.length > 1 && (
                    <Button
                        type="button"
                        className={answer}
                        onClick={() => choose(chosen)}
                    >
                        {words.selected}
                    </Button>
                )}
                <Button
                    type="button"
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
