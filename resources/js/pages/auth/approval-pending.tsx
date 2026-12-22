import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';

export default function ApprovalPending() {
    return (
        <>
            <Head title="Waiting for approval" />

            <Button
                size="lg"
                className="w-full"
                onClick={() => window.location.reload()}
            >
                Check again
            </Button>

            <p className="mt-6 text-center text-sm">
                <TextLink href={logout()}>Log out</TextLink>
            </p>
        </>
    );
}

ApprovalPending.layout = {
    title: 'Waiting for approval',
    description:
        'An administrator has to approve your account before you can open the panel. You can close this page.',
};
