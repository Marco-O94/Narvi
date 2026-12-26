import { Head, usePage } from '@inertiajs/react';
import { Bot, KeyRound } from 'lucide-react';
import { useState } from 'react';
import TokensController from '@/actions/App/Http/Controllers/Settings/TokensController';
import { CopyField } from '@/components/copy-field';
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
import { ai } from '@/routes/admin';
import { edit } from '@/routes/profile';
import type { Paginated, Token } from '@/types';

type Props = {
    tokens: Paginated<Token>;
    endpoint: string;
};

const scopes = [
    {
        value: 'read',
        title: 'Read',
        text: 'See pages, drafts, media, blocks and the data of modules, such as messages from visitors.',
    },
    {
        value: 'write',
        title: 'Write',
        text: 'Also change, publish and delete pages, and describe images.',
    },
    {
        value: 'admin',
        title: 'Admin',
        text: 'Also change the site and its blocks.',
    },
];

export default function Tokens({ tokens, endpoint }: Props) {
    return (
        <>
            <Head title="Access tokens" />

            <SectionCard
                icon={Bot}
                title="Connect an agent"
                description={
                    <>
                        An AI agent works on this site in your name with a
                        token, and without your password. Give it this address,
                        and let it send the token in the header “Authorization:
                        Bearer”. The page <TextLink href={ai()}>AI</TextLink>{' '}
                        has the commands to copy.
                    </>
                }
            >
                <CopyField label="Address" value={endpoint} />
            </SectionCard>

            <div className="min-w-0 space-y-6">
                <SectionCard
                    icon={KeyRound}
                    title="Access tokens"
                    description="Revoke one that you no longer use, or that someone else may have seen."
                    action={<NewToken />}
                    flush={tokens.data.length > 0}
                >
                    {tokens.data.length > 0 ? (
                        <TokenList
                            tokens={tokens.data}
                            revoke={TokensController.destroy}
                        />
                    ) : (
                        <EmptyState
                            icon={KeyRound}
                            title="You have no tokens"
                        />
                    )}
                </SectionCard>

                <Pagination list={tokens} label="Access tokens" />
            </div>
        </>
    );
}

/** The dialog that makes a token shows its secret too, and only then: nothing but its own button closes it. */
function NewToken() {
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
                <Button>New token</Button>
            </DialogTrigger>
            {/* The cross of the dialog is its only direct button. */}
            <DialogContent className={secret ? '[&>button]:hidden' : ''}>
                <DialogTitle>
                    {secret ? 'Copy your token now' : 'New token'}
                </DialogTitle>
                <DialogDescription>
                    {secret
                        ? 'It is not shown again. Keep it like a password.'
                        : 'One for each agent, so that you can revoke them one by one.'}
                </DialogDescription>

                {secret ? (
                    <>
                        <CopyField label="Token" value={secret} />
                        <DialogFooter>
                            <Button
                                onClick={() => {
                                    setOpen(false);
                                    setSecret(null);
                                }}
                            >
                                Done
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
                                    label="Name"
                                    required
                                    hint="The agent that will use it."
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
                                        What it can do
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
                                                className="flex cursor-pointer items-start gap-3 rounded-md border p-3 transition-colors hover:border-foreground/25 has-checked:border-foreground has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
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
                                                        {title}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {text}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    <InputError message={errors.scope} />
                                </fieldset>

                                <FieldRow
                                    id="expires_on"
                                    label="Last day it works"
                                    hint="Leave it empty for a token that never expires."
                                    error={errors.expires_on}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            name="expires_on"
                                            type="date"
                                        />
                                    )}
                                </FieldRow>

                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button disabled={processing}>
                                        Create token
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

Tokens.layout = {
    breadcrumbs: [
        {
            title: 'Your account',
            href: edit(),
        },
    ],
};
