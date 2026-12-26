import { router } from '@inertiajs/react';
import { Bot, Check, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import { Segments, SegmentButton } from '@/components/builder/segments';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import { AnimatedItem, AnimatedList, Leave } from '@/components/motion';
import { Change, keepFocus, ProposalBand } from '@/components/proposal-band';
import { Refusal } from '@/components/refusal';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Violations } from '@/components/violations';
import { useLastResult } from '@/hooks/use-last-result';
import { dateOf } from '@/pages/modules/shop/amounts';
import { textLink } from '@/pages/modules/shop/product-parts';
import { msg, t, tn, tx } from '@/lib/t';

type Choice = 'in' | 'out' | 'category';

type Decided = {
    id: number;
    choice: Choice;
    reason: string;
    /** The rule of the channel that somebody read. */
    policy: string | null;
    by_agent: boolean;
    /** Who chose or confirmed it. Null for a person whose account is gone, while it waits, and when Narvi kept what was there. */
    by: string | null;
    at: string;
};

/** What was chosen for a category or a product in one channel. */
export type Chosen = {
    /** Null while nobody chose. */
    choice: Choice | null;
    /** What an agent asks for. */
    waiting: Decided | null;
    /** The newest first. */
    history: Decided[];
};

export type Problem = {
    sku: string | null;
    field: string;
    rule: string;
    severity: 'error' | 'warning';
    message: string;
};

export const channelsAddress = '/admin/shop/channels';

const words: Record<Choice, string> = {
    in: msg('In'),
    out: msg('Out'),
    category: msg('As its category'),
};

const actions: Record<Choice, string> = {
    in: msg('Put in'),
    out: msg('Take out'),
    category: msg('Follow its category'),
};

/** In or out, and for a product as its category. Another choice opens a dialog that asks why. */
export function ChoiceSegments({
    channel,
    of,
    name,
    choice,
    mayChange,
    label = name,
}: {
    channel: { name: string; title: string };
    /** What is sent: the slug of a category or the id of a product. */
    of: { category: string } | { product: number };
    name: string;
    choice: Choice | null;
    mayChange: boolean;
    /** What the row is about. */
    label?: string;
}) {
    // The last one that was asked for stays while the dialog closes.
    const [{ asked, isOpen }, setAsk] = useState<{
        asked: Choice;
        isOpen: boolean;
    }>({ asked: 'in', isOpen: false });
    const offered: Choice[] =
        'product' in of ? ['in', 'out', 'category'] : ['in', 'out'];
    // A product that nobody chose for follows its category, and such a category is neither.
    const held = choice ?? ('product' in of ? 'category' : null);

    if (!mayChange) {
        return t(words[held ?? 'out']);
    }

    return (
        <>
            <div className="flex w-fit [&_button]:flex-none">
                <Segments label={t(':label: in or out', { label })}>
                    {offered.map((one) => (
                        <SegmentButton
                            key={one}
                            active={one === held}
                            onClick={() =>
                                one !== held &&
                                setAsk({ asked: one, isOpen: true })
                            }
                        >
                            <span className="flex items-center gap-1.5 px-3 whitespace-nowrap">
                                {one === held && <Check aria-hidden="true" />}
                                {t(words[one])}
                            </span>
                        </SegmentButton>
                    ))}
                </Segments>
            </div>
            <ConfirmDialog
                open={isOpen}
                onOpenChange={(isOpen) => setAsk({ asked, isOpen })}
                title={
                    asked === 'category'
                        ? t('Let :name follow its category?', { name })
                        : asked === 'in'
                          ? t('Put :name in :title?', {
                                name,
                                title: channel.title,
                            })
                          : t('Take :name out of :title?', {
                                name,
                                title: channel.title,
                            })
                }
                description={t(
                    asked === 'in'
                        ? 'A channel refuses some kinds of goods, and one refused product can put the whole account at risk. Read its policy first: Narvi does not know whether these goods are allowed.'
                        : asked === 'out'
                          ? 'It leaves the file at once, also when little is left in it, and the channel stops showing it when it reads the file the next time. For something that is only sold out, set the stock to 0 instead.'
                          : 'It is in the channel when its category is.',
                )}
                confirmLabel={t(actions[asked])}
                tone="default"
                data={{ ...of, choice: asked }}
                form={{
                    action: `${channelsAddress}/${channel.name}/choices`,
                    method: 'post',
                }}
            >
                {({
                    'choices.0.reason': reason,
                    'choices.0.policy': policy,
                    ...others
                }) => (
                    <>
                        <FieldRow
                            id="reason"
                            label={t('Why')}
                            hint={t('It stays in the history.')}
                            required
                            error={reason}
                        >
                            {(control) => (
                                <Textarea
                                    {...control}
                                    name="reason"
                                    rows={2}
                                    maxLength={500}
                                />
                            )}
                        </FieldRow>
                        <FieldRow
                            id="policy"
                            label={t('Policy that you read')}
                            hint={t('Its address, if there is one.')}
                            error={policy}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="policy"
                                    type="url"
                                    placeholder="https://"
                                    maxLength={2000}
                                />
                            )}
                        </FieldRow>
                        <Violations errors={others} />
                    </>
                )}
            </ConfirmDialog>
        </>
    );
}

const Policy = ({ policy }: { policy: string | null }) =>
    policy && (
        <>
            {' '}
            <a
                href={policy}
                target="_blank"
                rel="noreferrer"
                className={textLink}
            >
                {t('Policy')}
            </a>
        </>
    );

const whoOf = ({ by_agent, by, at }: Decided) =>
    `${
        by_agent
            ? by
                ? t('Asked by an AI agent, confirmed by :name', { name: by })
                : t('Asked by an AI agent, confirmed by somebody')
            : (by ?? t('Nobody who is still here'))
    }, ${dateOf(at)}`;

/** The reason of the choice, who made it, and the ones before. */
export function Why({
    chosen: { history, waiting },
    unchosen,
}: {
    chosen: Chosen;
    /** Why it is as it is when nobody chose. */
    unchosen: string;
}) {
    const [last, ...before] = history;

    return (
        <div className="space-y-1 wrap-anywhere">
            {last ? (
                <div>
                    <p>
                        {last.reason}
                        <Policy {...last} />
                    </p>
                    <p className="text-xs/4 text-muted-foreground">
                        {whoOf(last)}
                    </p>
                </div>
            ) : (
                <p className="text-muted-foreground">{unchosen}</p>
            )}
            {waiting && (
                <StatusBadge state="waits">
                    {t('An AI agent asks for :choice', {
                        choice: t(words[waiting.choice]),
                    })}
                </StatusBadge>
            )}
            {before.length > 0 && (
                <Collapsible>
                    <CollapsibleTrigger className="group inline-flex items-center gap-1 rounded-sm text-xs/4 text-muted-foreground outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 max-md:min-h-10">
                        <ChevronRight
                            aria-hidden="true"
                            className="size-3.5 transition-transform group-data-[state=open]:rotate-90"
                        />
                        {t('History')}
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                        <ul className="mt-1 space-y-2 border-l pl-3">
                            {before.map((entry) => (
                                <li key={entry.id}>
                                    <p>
                                        <strong className="font-medium">
                                            {t(words[entry.choice])}:
                                        </strong>{' '}
                                        {entry.reason}
                                        <Policy {...entry} />
                                    </p>
                                    <p className="text-xs/4 text-muted-foreground">
                                        {whoOf(entry)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </div>
    );
}

export type AskedChoice = {
    waiting: Decided;
    /** What is chosen now. */
    now: Choice | null;
    /** Of the category or the product. */
    name: string;
    /** Of the channel. */
    title: string;
};

/** What an agent wants in or out, with the two answers for an administrator. */
export function AskedChoices({
    choices,
    total = choices.length,
    mayChange,
}: {
    choices: AskedChoice[];
    /** When these are only the first ones. */
    total?: number;
    mayChange: boolean;
}) {
    const band = useRef<HTMLDivElement>(null);
    const [sending, setSending] = useState(false);
    const [refused, setRefused] = useLastResult<{
        title: string;
        errors: Record<string, string>;
    }>();
    const [first] = choices;

    const answer = (choice: AskedChoice, method: 'post' | 'delete') =>
        router.visit(`/admin/shop/choices/${choice.waiting.id}`, {
            method,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
            onSuccess: () => {
                keepFocus(band);
            },
            onError: (errors) =>
                setRefused({
                    title: t('The answer for :name was not saved', {
                        name: choice.name,
                    }),
                    errors,
                }),
        });
    const change = ({ now, waiting }: AskedChoice) => (
        <Change from={t(words[now ?? 'out'])} to={t(words[waiting.choice])} />
    );
    const buttons = (choice: AskedChoice) =>
        mayChange && (
            <>
                <Button
                    variant="outline"
                    disabled={sending}
                    aria-label={t('Refuse: :name in :title', {
                        name: choice.name,
                        title: choice.title,
                    })}
                    onClick={() => answer(choice, 'delete')}
                >
                    {t('Refuse')}
                </Button>
                <Button
                    variant="secondary"
                    disabled={sending}
                    aria-label={t('Confirm: :name in :title', {
                        name: choice.name,
                        title: choice.title,
                    })}
                    onClick={() => answer(choice, 'post')}
                >
                    {t('Confirm')}
                </Button>
            </>
        );
    const why = ({ waiting }: AskedChoice) =>
        tx(
            '“:reason” Read the <policy>policy</policy> yourself: an agent can be wrong about it.',
            {
                reason: waiting.reason,
                policy: (words) =>
                    waiting.policy ? (
                        <a
                            href={waiting.policy}
                            target="_blank"
                            rel="noreferrer"
                            className={`${textLink} text-foreground`}
                        >
                            {words}
                        </a>
                    ) : (
                        words
                    ),
            },
        );
    const note = t(
        mayChange
            ? 'Nothing changes until you confirm it.'
            : 'Nothing changes until an administrator confirms it.',
    );

    return (
        <Leave>
            {choices.length > 0 && (
                <div
                    ref={band}
                    tabIndex={-1}
                    className="space-y-4 outline-none"
                >
                    {total === 1 ? (
                        <ProposalBand
                            title={t(
                                first.waiting.choice === 'in'
                                    ? 'An AI agent asks to put :name in :title'
                                    : first.waiting.choice === 'out'
                                      ? 'An AI agent asks to take :name out of :title'
                                      : 'An AI agent asks to let :name follow its category in :title',
                                { name: first.name, title: first.title },
                            )}
                            media={<Agent />}
                            change={change(first)}
                            actions={buttons(first)}
                        >
                            {why(first)} {note}
                        </ProposalBand>
                    ) : (
                        <ProposalBand
                            title={t('An AI agent asks for :total changes', {
                                total,
                            })}
                            media={<Agent />}
                            list={
                                <AnimatedList className="divide-y border-t">
                                    {choices.map((choice) => (
                                        <AnimatedItem
                                            key={choice.waiting.id}
                                            className="flex flex-wrap items-center gap-x-6 gap-y-2 py-3 last:pb-0"
                                        >
                                            <div className="min-w-0 flex-1 basis-80 text-sm/6 wrap-anywhere max-sm:basis-full">
                                                <p className="font-medium first-letter:uppercase">
                                                    {asks(choice)}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    “{choice.waiting.reason}”
                                                    <Policy
                                                        {...choice.waiting}
                                                    />
                                                </p>
                                            </div>
                                            {change(choice)}
                                            {mayChange && (
                                                <div className="flex gap-2">
                                                    {buttons(choice)}
                                                </div>
                                            )}
                                        </AnimatedItem>
                                    ))}
                                </AnimatedList>
                            }
                        >
                            {t(
                                'Read the policy of the channel yourself: an agent can be wrong about it.',
                            )}{' '}
                            {note}
                            {total > choices.length &&
                                ` ${t('The others come up as you answer these.')}`}
                        </ProposalBand>
                    )}
                    {refused && <Refusal {...refused} />}
                </div>
            )}
        </Leave>
    );
}

const asks = ({ waiting: { choice }, name, title }: AskedChoice) =>
    choice === 'in'
        ? t('put :name in :title', { name, title })
        : choice === 'out'
          ? t('take :name out of :title', { name, title })
          : t('let :name follow its category in :title', { name, title });

const Agent = () => (
    <span className="flex size-12 shrink-0 items-center justify-center rounded-md bg-muted">
        <Bot aria-hidden="true" className="size-6" />
    </span>
);

export const problemsBadge = (problems: Problem[]) => {
    const errors = problems.filter(({ severity }) => severity === 'error');
    const count = errors.length || problems.length;

    return (
        <StatusBadge state={errors.length > 0 ? 'error' : 'improve'}>
            {tn(
                errors.length > 0
                    ? ':count error|:count errors'
                    : ':count warning|:count warnings',
                count,
            )}
        </StatusBadge>
    );
};
