import { Head, Link, router, usePage } from '@inertiajs/react';
import { KeyRound, SearchX, UserPlus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import UsersController from '@/actions/App/Http/Controllers/Settings/UsersController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import TokenList from '@/components/token-list';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { index } from '@/routes/users';
import type { Paginated, Token } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    isAdmin: boolean;
    approved: boolean;
    needsApproval: boolean;
    verified: boolean;
};

type OwnedToken = Token & { owner: string };

export default function Users({
    registrationOpen,
    users,
    tokens,
}: {
    /** Null when a module decides who may register. */
    registrationOpen: boolean | null;
    users: Paginated<UserRow>;
    tokens: Paginated<OwnedToken>;
}) {
    const { url } = usePage();
    // The address holds the search of only one of the two lists.
    const [section, setSection] = useState(
        /[?&]tokens_/.test(url) ? 'tokens' : 'accounts',
    );
    const [firstSection] = useState(section);

    return (
        <>
            <Head title="Users" />

            <Page>
                <PageHeader
                    title="Users"
                    description="Who can open this panel, and with which tokens."
                />

                <div className="space-y-8">
                    <SectionCard
                        icon={UserPlus}
                        title="New registrations"
                        action={
                            registrationOpen !== null && (
                                <Switch
                                    checked={registrationOpen}
                                    aria-label="Allow new registrations"
                                    className="mt-0.5"
                                    onCheckedChange={(open) =>
                                        router.visit(
                                            UsersController.registration(),
                                            {
                                                data: { open },
                                                preserveScroll: true,
                                                preserveState: true,
                                            },
                                        )
                                    }
                                />
                            )
                        }
                    >
                        <p className="max-w-prose text-sm/6 text-muted-foreground">
                            {registrationOpen === null
                                ? 'A module decides who can create an account.'
                                : 'While this is on, anyone can create an account.'}{' '}
                            A new account cannot open the panel until you
                            approve it.
                        </p>
                    </SectionCard>

                    <SectionNav
                        label="Users"
                        value={section}
                        onSelect={setSection}
                        items={[
                            {
                                id: 'accounts',
                                title: 'Accounts',
                                count: users.total,
                            },
                            {
                                id: 'tokens',
                                title: 'Access tokens',
                                count: tokens.total,
                            },
                        ]}
                    />

                    <Appear
                        key={section}
                        {...(section === firstSection && { initial: false })}
                        className="space-y-4"
                    >
                        {section === 'accounts' ? (
                            <Accounts users={users} />
                        ) : (
                            <Tokens tokens={tokens} />
                        )}
                    </Appear>
                </div>
            </Page>
        </>
    );
}

function Accounts({ users }: { users: Paginated<UserRow> }) {
    return (
        <>
            <Toolbar>
                <ListSearch list={users} label="Search by name or email" />
            </Toolbar>

            {users.data.length > 0 ? (
                <DataList>
                    {users.data.map((user) => (
                        <DataRow
                            key={user.id}
                            title={
                                <span className="flex items-center gap-x-2 gap-y-1 max-sm:flex-wrap">
                                    <span className="truncate">
                                        {user.name}
                                    </span>
                                    <AccountStatus user={user} />
                                </span>
                            }
                            meta={
                                <>
                                    <span className="block truncate">
                                        {user.email}
                                    </span>
                                    {unconfirmed(user) && (
                                        // At the right it would leave no room for the name.
                                        <span className="block sm:hidden">
                                            Waiting for email confirmation
                                        </span>
                                    )}
                                </>
                            }
                            actions={<AccountAction user={user} />}
                        />
                    ))}
                </DataList>
            ) : (
                <EmptyState
                    icon={SearchX}
                    title="No account matches the search"
                    action={
                        <Button variant="outline" asChild>
                            <Link href={index()}>Clear search</Link>
                        </Button>
                    }
                />
            )}

            <Pagination list={users} label="Accounts" />
        </>
    );
}

/** Nobody can approve it yet. */
const unconfirmed = (user: UserRow) =>
    !user.isAdmin && !user.approved && !user.verified;

function AccountStatus({ user }: { user: UserRow }) {
    if (user.isAdmin) {
        return <Badge variant="secondary">Admin</Badge>;
    }

    if (user.approved) {
        return null;
    }

    return user.needsApproval ? (
        <StatusBadge state="waits">Pending</StatusBadge>
    ) : (
        <StatusBadge state="off">Not for the panel</StatusBadge>
    );
}

/** One button takes the place of the other, so the focus has to move with it. */
function AccountAction({ user }: { user: UserRow }) {
    const action = useRef<HTMLDivElement>(null);
    const wasApproved = useRef(user.approved);

    useEffect(() => {
        if (wasApproved.current !== user.approved) {
            wasApproved.current = user.approved;
            action.current?.querySelector('button')?.focus();
        }
    }, [user.approved]);

    return (
        <div ref={action}>
            <AccountButton user={user} />
        </div>
    );
}

function AccountButton({ user }: { user: UserRow }) {
    if (user.isAdmin) {
        return null;
    }

    if (user.approved) {
        return (
            <ConfirmDialog
                trigger={
                    <Button
                        size="sm"
                        variant="outline"
                        aria-label={`Remove access of ${user.name}`}
                    >
                        Remove access
                    </Button>
                }
                title={`Remove the access of ${user.name}?`}
                description="The account stays, but it cannot open the panel and its access tokens stop working. You can approve it again."
                confirmLabel="Remove access"
                form={UsersController.revoke.form(user.id)}
            />
        );
    }

    if (unconfirmed(user)) {
        return (
            <span className="text-xs/5 text-muted-foreground max-sm:hidden">
                Waiting for email confirmation
            </span>
        );
    }

    return (
        <Form
            {...UsersController.approve.form(user.id)}
            options={{ preserveScroll: true }}
        >
            {({ processing }) => (
                <Button
                    disabled={processing}
                    size="sm"
                    variant="outline"
                    aria-label={`Approve ${user.name}`}
                >
                    Approve
                </Button>
            )}
        </Form>
    );
}

function Tokens({ tokens }: { tokens: Paginated<OwnedToken> }) {
    return (
        <>
            <p className="max-w-prose text-sm/6 text-muted-foreground">
                The tokens of every account, newest first. Revoke one that
                nobody uses, or that someone else may have seen.
            </p>
            <Toolbar>
                <ListSearch
                    list={tokens}
                    label="Search by token or owner"
                    name="tokens_search"
                    shortcut={false}
                />
            </Toolbar>

            {tokens.data.length > 0 ? (
                <TokenList
                    tokens={tokens.data}
                    revoke={UsersController.revokeToken}
                />
            ) : tokens.search ? (
                <EmptyState
                    icon={SearchX}
                    title="No token matches the search"
                    action={
                        <Button variant="outline" asChild>
                            <Link href={index()} preserveState>
                                Clear search
                            </Link>
                        </Button>
                    }
                />
            ) : (
                <EmptyState icon={KeyRound} title="Nobody has a token" />
            )}

            <Pagination
                list={tokens}
                label="Access tokens"
                // A link would go back to the list of the accounts.
                onSelect={(url) => router.visit(url, { preserveState: true })}
            />
        </>
    );
}

Users.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: index(),
        },
    ],
};
