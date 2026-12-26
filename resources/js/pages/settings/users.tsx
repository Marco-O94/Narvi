import { Head, Link, router, usePage } from '@inertiajs/react';
import { KeyRound, SearchX } from 'lucide-react';
import { useEffect, useRef } from 'react';
import UsersController from '@/actions/App/Http/Controllers/Settings/UsersController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { ListCard } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import TokenList from '@/components/token-list';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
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

type Props = {
    /** Null when a module decides who may register. */
    registrationOpen: boolean | null;
    users: Paginated<UserRow>;
    tokens: Paginated<OwnedToken>;
};

/** What the address says while the tokens are shown. */
const tokensView = { view: 'tokens' };

export default function Users({ registrationOpen, users, tokens }: Props) {
    const { url } = usePage();
    const isTokens =
        new URLSearchParams(url.split('?')[1]).get('view') === 'tokens';

    return (
        <>
            <Head title="Users" />

            <Page>
                <PageHeader title="Users" />

                <div className="space-y-4">
                    <ListCard
                        label={isTokens ? 'Access tokens' : 'Accounts'}
                        views={
                            <SectionNav
                                label="Users"
                                value={isTokens ? 'tokens' : 'accounts'}
                                onSelect={(view) =>
                                    router.get(
                                        index(),
                                        view === 'tokens' ? tokensView : {},
                                        {
                                            preserveScroll: true,
                                            preserveState: true,
                                        },
                                    )
                                }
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
                        }
                        search={
                            isTokens ? (
                                <ListSearch
                                    key="tokens"
                                    list={tokens}
                                    label="Search by token or owner"
                                    name="tokens_search"
                                    filters={tokensView}
                                />
                            ) : (
                                <ListSearch
                                    key="accounts"
                                    list={users}
                                    label="Search by name or email"
                                />
                            )
                        }
                    >
                        {isTokens ? (
                            <Tokens tokens={tokens} />
                        ) : (
                            <>
                                <Registration isOpen={registrationOpen} />
                                <Accounts users={users} />
                            </>
                        )}
                    </ListCard>

                    {isTokens ? (
                        <Pagination list={tokens} label="Access tokens" />
                    ) : (
                        <Pagination list={users} label="Accounts" />
                    )}
                </div>
            </Page>
        </>
    );
}

function Registration({ isOpen }: { isOpen: Props['registrationOpen'] }) {
    if (isOpen === null) {
        return (
            <p className="border-b px-4 py-3 text-sm/6 text-muted-foreground">
                A module decides who can create an account.
            </p>
        );
    }

    return (
        <div className="flex items-start justify-between gap-6 border-b px-4 py-3">
            <div>
                <Label htmlFor="registration">Allow new registrations</Label>
                <p
                    id="registration-hint"
                    className="text-sm/6 text-muted-foreground"
                >
                    A new account cannot open the panel until you approve it.
                </p>
            </div>
            <Switch
                id="registration"
                aria-describedby="registration-hint"
                checked={isOpen}
                onCheckedChange={(open) =>
                    router.visit(UsersController.registration(), {
                        data: { open },
                        preserveScroll: true,
                        preserveState: true,
                    })
                }
            />
        </div>
    );
}

function Accounts({ users }: Pick<Props, 'users'>) {
    return users.data.length > 0 ? (
        <DataList>
            {users.data.map((user) => (
                <DataRow
                    key={user.id}
                    title={
                        <span className="flex items-center gap-x-2 gap-y-1 max-sm:flex-wrap">
                            <span className="truncate">{user.name}</span>
                            <AccountStatus user={user} />
                        </span>
                    }
                    meta={user.email}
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
    );
}

function AccountStatus({ user }: { user: UserRow }) {
    if (user.isAdmin) {
        return <Badge variant="secondary">Admin</Badge>;
    }

    if (user.approved) {
        return null;
    }

    return user.needsApproval ? (
        <StatusBadge state="waits">
            {user.verified ? 'Pending' : 'Email not confirmed'}
        </StatusBadge>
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
    // Nobody can approve an account whose address is not confirmed.
    if (user.isAdmin || (!user.approved && !user.verified)) {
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

function Tokens({ tokens }: Pick<Props, 'tokens'>) {
    if (tokens.data.length > 0) {
        return (
            <TokenList
                tokens={tokens.data}
                revoke={UsersController.revokeToken}
            />
        );
    }

    return tokens.search ? (
        <EmptyState
            icon={SearchX}
            title="No token matches the search"
            action={
                <Button variant="outline" asChild>
                    <Link href={index({ query: tokensView })}>
                        Clear search
                    </Link>
                </Button>
            }
        />
    ) : (
        <EmptyState icon={KeyRound} title="Nobody has a token" />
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
