import { Head, usePage } from '@inertiajs/react';
import { Bot, KeyRound } from 'lucide-react';
import { useState } from 'react';
import TokensController from '@/actions/App/Http/Controllers/Settings/TokensController';
import { CopyField } from '@/components/copy-field';
import { DateField } from '@/components/date-field';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
import { SectionCard } from '@/components/section-card';
import TextLink from '@/components/text-link';
import TokenList from '@/components/token-list';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { msg, t, tx } from '@/lib/t';
import { ai } from '@/routes/admin';
import { edit } from '@/routes/profile';
import type { Paginated, Token } from '@/types';

type Props = {
    tokens: Paginated<Token>;
    endpoint: string;
    /** The first day that a token can end on, as the server counts the days. */
    today: string;
};

const scopes = [
    {
        value: 'read',
        title: msg('Read', 'scope'),
        text: msg(
            'See pages, drafts, media, blocks and the data of modules, such as messages from visitors.',
        ),
    },
    {
        value: 'write',
        title: msg('Write', 'scope'),
        text: msg(
            'Also change, publish and delete pages, and describe images.',
        ),
    },
    {
        value: 'admin',
        title: msg('Admin', 'scope'),
        text: msg('Also change the site and its blocks.'),
    },
];

export default function Tokens({ tokens, endpoint, today }: Props) {
    return (
        <>
            <Head title={t('Access tokens')} />

            <SectionCard
                icon={Bot}
                title={t('Connect an agent')}
                description={tx(
                    'An agent needs this address and a token. The page <a>AI</a> has the commands to copy.',
                    {
                        a: (words) => <TextLink href={ai()}>{words}</TextLink>,
                    },
                )}
            >
                <CopyField label={t('Address')} value={endpoint} />
            </SectionCard>

            <div className="min-w-0 space-y-6">
                <SectionCard
                    icon={KeyRound}
                    title={t('Access tokens')}
                    action={<NewToken today={today} />}
                    flush
                >
                    {tokens.data.length > 0 ? (
                        <TokenList
                            tokens={tokens.data}
                            revoke={TokensController.destroy}
                        />
                    ) : (
                        <EmptyState icon={KeyRound} title={t('No tokens yet')}>
                            {t(
                                'With a token an agent can work on this site in your name.',
                            )}
                        </EmptyState>
                    )}
                </SectionCard>

                <Pagination list={tokens} label={t('Access tokens')} />
            </div>
        </>
    );
}

/** The dialog that makes a token shows its secret too, and only then: nothing but its own button closes it. */
function NewToken({ today }: { today: string }) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const [secret, setSecret] = useState<string | null>(null);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (secret === null) {
                    setOpen(next);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>{t('New token')}</Button>
            </DialogTrigger>
            {/* The cross of the dialog is its only direct button. */}
            <DialogContent
                className={secret ? '[&>button]:hidden' : 'sm:max-w-2xl'}
            >
                <DialogTitle>
                    {secret ? t('Copy your token now') : t('New token')}
                </DialogTitle>
                <DialogDescription>
                    {secret
                        ? t('It is not shown again. Keep it like a password.')
                        : t(
                              'One for each agent, so that you can revoke them one by one.',
                          )}
                </DialogDescription>

                {secret ? (
                    <>
                        <CopyField label={t('Token')} value={secret} />
                        <DialogFooter>
                            <Button
                                onClick={() => {
                                    setOpen(false);
                                    setSecret(null);
                                }}
                            >
                                {t('Done')}
                            </Button>
                        </DialogFooter>
                    </>
                ) : (
                    <Form
                        {...TokensController.store.form()}
                        options={{ preserveScroll: true, preserveState: true }}
                        onSuccess={({ flash }) =>
                            setSecret((flash.secret as string) ?? null)
                        }
                        className="space-y-5"
                    >
                        {({ errors, processing }) => (
                            <>
                                <FieldRow
                                    id="name"
                                    label={t('Name of the agent')}
                                    required
                                    error={errors.name}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            name="name"
                                            maxLength={255}
                                            autoComplete="off"
                                        />
                                    )}
                                </FieldRow>

                                <fieldset className="space-y-2">
                                    <legend className="mb-2 text-sm/5 font-medium">
                                        {t('What it can do')}
                                    </legend>
                                    {scopes
                                        .filter(
                                            ({ value }) =>
                                                value !== 'admin' ||
                                                auth.user.is_admin,
                                        )
                                        .map(({ value, title, text }) => (
                                            <label
                                                key={value}
                                                className="flex cursor-pointer items-start gap-3 rounded-md border px-3 py-2 transition-colors hover:border-foreground/25 has-checked:border-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                                            >
                                                <input
                                                    type="radio"
                                                    name="scope"
                                                    value={value}
                                                    defaultChecked={
                                                        value === 'read'
                                                    }
                                                    className="mt-0.5 size-4 shrink-0 accent-foreground outline-none"
                                                />
                                                <span className="text-sm/5">
                                                    <span className="block font-medium">
                                                        {t(title, {}, 'scope')}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {t(text)}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    <InputError message={errors.scope} />
                                </fieldset>

                                <FieldRow
                                    id="expires_on"
                                    label={t('Last day it works')}
                                    hint={t(
                                        'Leave it empty for a token that never expires.',
                                    )}
                                    error={errors.expires_on}
                                >
                                    {(control) => (
                                        <DateField
                                            {...control}
                                            name="expires_on"
                                            min={today}
                                        />
                                    )}
                                </FieldRow>

                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            {t('Cancel')}
                                        </Button>
                                    </DialogClose>
                                    <Button disabled={processing}>
                                        {t('Create token')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

Tokens.layout = () => ({
    breadcrumbs: [
        {
            title: t('Your account'),
            href: edit(),
        },
    ],
});
