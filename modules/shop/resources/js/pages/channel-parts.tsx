import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import { RelativeTime } from '@/components/relative-time';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Violations } from '@/components/violations';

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
    in: 'In',
    out: 'Out',
    category: 'As its category',
};

const actions: Record<Choice, string> = {
    in: 'Put in',
    out: 'Take out',
    category: 'Follow its category',
};

/** The two or three buttons that choose, each with a dialog that asks why. */
export function ChoiceButtons({
    channel,
    of,
    name,
    choice,
}: {
    channel: { name: string; title: string };
    /** What is sent: the slug of a category or the id of a product. */
    of: { category: string } | { product: number };
    name: string;
    choice: Choice | null;
}) {
    const offered: Choice[] =
        'product' in of ? ['in', 'out', 'category'] : ['in', 'out'];

    return offered
        .filter(
            (one) => one !== choice && !(choice === null && one === 'category'),
        )
        .map((one) => (
            <ConfirmDialog
                key={one}
                trigger={
                    <Button
                        size="sm"
                        variant="outline"
                        aria-label={`${actions[one]}: ${name}`}
                    >
                        {actions[one]}
                    </Button>
                }
                title={
                    one === 'category'
                        ? `Let ${name} follow its category?`
                        : one === 'in'
                          ? `Put ${name} in ${channel.title}?`
                          : `Take ${name} out of ${channel.title}?`
                }
                description={
                    one === 'in'
                        ? 'A channel refuses some kinds of goods, and one refused product can put the whole account at risk. Read its policy first: Narvi does not know whether these goods are allowed.'
                        : one === 'out'
                          ? 'It leaves the file at once, also when little is left in it, and the channel stops showing it when it reads the file the next time. For something that is only sold out, set the stock to 0 instead.'
                          : 'It is in the channel when its category is.'
                }
                confirmLabel={actions[one]}
                tone="default"
                data={{ ...of, choice: one }}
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
                            label="Why"
                            hint="It stays in the history."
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
                            label="Policy that you read"
                            hint="Its address, if there is one."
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
        ));
}

export function ChoiceBadge({ choice }: { choice: Choice | null }) {
    return (
        <StatusBadge tone={choice === 'in' ? 'positive' : 'neutral'}>
            {choice === null ? 'Out, not chosen yet' : words[choice]}
        </StatusBadge>
    );
}

const Why = ({ reason, policy }: Decided) => (
    <>
        {reason}{' '}
        {policy && (
            <a
                href={policy}
                target="_blank"
                rel="noreferrer"
                className="underline underline-offset-4"
            >
                Policy
            </a>
        )}
    </>
);

/** What an agent asks for, with the two answers for an administrator. */
export function Waiting({
    waiting,
    name,
    title,
    mayChange,
}: {
    waiting: Decided;
    name: string;
    /** Of the channel. */
    title: string;
    mayChange: boolean;
}) {
    const answer = (
        label: string,
        question: string,
        description: ReactNode,
        method: 'post' | 'delete',
    ) => (
        <ConfirmDialog
            trigger={
                <Button
                    size="sm"
                    variant={method === 'post' ? 'default' : 'outline'}
                    aria-label={`${label}: ${name} in ${title}`}
                >
                    {label}
                </Button>
            }
            title={question}
            description={description}
            confirmLabel={label}
            tone="default"
            form={{ action: `/admin/shop/choices/${waiting.id}`, method }}
        />
    );

    return (
        <Alert>
            <AlertTitle>
                An AI agent asks for “{words[waiting.choice]}” for {name}
            </AlertTitle>
            <AlertDescription>
                <p className="wrap-anywhere">
                    <Why {...waiting} />
                </p>
                <p>
                    Nothing changes until an administrator confirms it. Read the
                    policy yourself: an agent can be wrong about it.
                </p>
                {mayChange && (
                    <div className="mt-1 flex gap-2">
                        {answer(
                            'Confirm',
                            `${actions[waiting.choice]} ${name}?`,
                            `What is taken out leaves the file for ${title} at once, and what is put in comes with the next one.`,
                            'post',
                        )}
                        {answer(
                            'Refuse',
                            'Refuse what the agent asks for?',
                            'Nothing changes.',
                            'delete',
                        )}
                    </div>
                )}
            </AlertDescription>
        </Alert>
    );
}

export function ChoiceHistory({ entries }: { entries: Decided[] }) {
    if (entries.length === 0) {
        return null;
    }

    return (
        <Collapsible>
            <CollapsibleTrigger asChild>
                <Button variant="ghost" size="sm" className="group -ml-3">
                    <ChevronDown
                        aria-hidden="true"
                        className="group-data-[state=open]:rotate-180"
                    />
                    History
                </Button>
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul className="mt-2 divide-y rounded-lg border">
                    {entries.map((entry) => (
                        <li key={entry.id} className="px-4 py-2 text-sm/6">
                            <p className="font-medium">{words[entry.choice]}</p>
                            <p className="wrap-anywhere">
                                <Why {...entry} />
                            </p>
                            <p className="text-muted-foreground">
                                {entry.by_agent
                                    ? `Asked by an AI agent, confirmed by ${entry.by ?? 'somebody'}`
                                    : (entry.by ?? 'Nobody who is still here')}
                                , <RelativeTime date={entry.at} />
                            </p>
                        </li>
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}

export function Problems({ problems }: { problems: Problem[] }) {
    return (
        <ul className="space-y-2 text-sm/6">
            {problems.map((problem, index) => (
                <li
                    key={`${index}-${problem.message}`}
                    className="flex items-start gap-3"
                >
                    <StatusBadge
                        tone={
                            problem.severity === 'error' ? 'danger' : 'warning'
                        }
                    >
                        {problem.severity === 'error' ? 'Error' : 'Warning'}
                    </StatusBadge>
                    <span className="min-w-0 wrap-anywhere">
                        {problem.message}
                    </span>
                </li>
            ))}
        </ul>
    );
}
