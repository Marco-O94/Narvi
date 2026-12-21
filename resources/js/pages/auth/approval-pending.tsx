import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { logout } from '@/routes';

export default function ApprovalPending() {
    return (
        <>
            <Head title="Not authorized" />

            <p className="text-center text-sm text-muted-foreground">
                You are signed in, but an administrator has to approve your
                account before you can open the admin panel.
            </p>

            <TextLink
                href={logout()}
                className="mx-auto mt-6 block w-fit text-sm"
            >
                Log out
            </TextLink>
        </>
    );
}

ApprovalPending.layout = {
    title: '401',
    description: 'This account has no access to the admin panel',
};
