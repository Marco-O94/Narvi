import { Form, Head, router } from '@inertiajs/react';
import UsersController from '@/actions/App/Http/Controllers/Settings/UsersController';
import Heading from '@/components/heading';
import { ListSearch, Pagination } from '@/components/pagination';
import TokenList from '@/components/token-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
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

export default function Users({
    registrationOpen,
    users,
    tokens,
}: {
    /** Null when a module decides who may register. */
    registrationOpen: boolean | null;
    users: Paginated<UserRow>;
    tokens: Paginated<Token & { owner: string }>;
}) {
    return (
        <>
            <Head title="Users" />

            <h1 className="sr-only">Users</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Registration"
                    description={
                        registrationOpen === null
                            ? 'A module decides who can create an account. A new account cannot open the admin panel until you approve it.'
                            : 'Anyone can create an account while registration is open. A new account cannot open the admin panel until you approve it.'
                    }
                />

                {registrationOpen !== null && (
                    <Form
                        {...UsersController.registration.form()}
                        options={{ preserveScroll: true }}
                        className="flex flex-wrap items-center gap-4"
                    >
                        {({ processing }) => (
                            <>
                                <div className="flex items-center gap-3">
                                    <Checkbox
                                        id="registration-open"
                                        name="open"
                                        defaultChecked={registrationOpen}
                                    />
                                    <Label htmlFor="registration-open">
                                        Allow new registrations
                                    </Label>
                                </div>
                                <Button disabled={processing} variant="outline">
                                    Save
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Accounts"
                    description="Approve an account to let it into the admin panel. While an account is not approved, its access tokens do not work."
                />

                <ListSearch list={users} label="Search by name or email" />

                {users.data.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No account matches the search.
                    </p>
                )}

                <ul className="divide-y rounded-lg border empty:hidden">
                    {users.data.map((user) => (
                        <li
                            key={user.id}
                            className="flex flex-wrap items-center justify-between gap-3 p-4"
                        >
                            <div className="min-w-0">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    <span className="truncate">
                                        {user.name}
                                    </span>
                                    {user.isAdmin && <Badge>Admin</Badge>}
                                    {!user.approved && (
                                        <Badge variant="secondary">
                                            {user.needsApproval
                                                ? 'Pending'
                                                : 'Not for the panel'}
                                        </Badge>
                                    )}
                                    {!user.verified && (
                                        <Badge variant="outline">
                                            Email not verified
                                        </Badge>
                                    )}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {user.email}
                                </p>
                            </div>

                            {!user.isAdmin &&
                                (user.approved || user.verified) && (
                                    <Form
                                        {...(user.approved
                                            ? UsersController.revoke.form(
                                                  user.id,
                                              )
                                            : UsersController.approve.form(
                                                  user.id,
                                              ))}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                disabled={processing}
                                                size="sm"
                                                variant={
                                                    user.approved
                                                        ? 'outline'
                                                        : 'default'
                                                }
                                                aria-label={`${user.approved ? 'Revoke' : 'Approve'} ${user.name}`}
                                            >
                                                {user.approved
                                                    ? 'Revoke'
                                                    : 'Approve'}
                                            </Button>
                                        )}
                                    </Form>
                                )}
                        </li>
                    ))}
                </ul>

                <Pagination list={users} label="Accounts" />
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Access tokens"
                    description="The tokens of every account, newest first. Revoke one that nobody uses, or that someone else may have seen."
                />

                <ListSearch
                    list={tokens}
                    label="Search by token, or by name or email of the owner"
                    name="tokens_search"
                />

                {tokens.data.length > 0 ? (
                    <TokenList
                        tokens={tokens.data}
                        revoke={UsersController.revokeToken}
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {tokens.search
                            ? 'No token matches the search.'
                            : 'Nobody has a token.'}
                    </p>
                )}

                <Pagination
                    list={tokens}
                    label="Access tokens"
                    // It is the second list of the screen: a link would go back to the top.
                    onSelect={(url) =>
                        router.visit(url, { preserveScroll: true })
                    }
                />
            </div>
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
