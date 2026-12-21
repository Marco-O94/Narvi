import { Form, Head } from '@inertiajs/react';
import UsersController from '@/actions/App/Http/Controllers/Settings/UsersController';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/users';

type UserRow = {
    id: number;
    name: string;
    email: string;
    isAdmin: boolean;
    approved: boolean;
    verified: boolean;
};

export default function Users({
    registrationOpen,
    users,
}: {
    registrationOpen: boolean;
    users: UserRow[];
}) {
    return (
        <>
            <Head title="Users" />

            <h1 className="sr-only">Users</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Registration"
                    description="Anyone can create an account while registration is open. A new account cannot open the admin panel until you approve it."
                />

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
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Accounts"
                    description="Approve an account to let it into the admin panel."
                />

                <ul className="divide-y rounded-lg border">
                    {users.map((user) => (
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
                                            Pending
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
