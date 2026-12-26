import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Confirm your email address" />

            {status === 'verification-link-sent' && (
                <p
                    role="status"
                    className="mb-6 text-center text-sm/6 font-medium text-success"
                >
                    A new link was sent to the email address of your account.
                </p>
            )}

            <Form {...send.form()}>
                {({ processing }) => (
                    <Button size="lg" className="w-full" disabled={processing}>
                        {processing && <Spinner />}
                        Send the link again
                    </Button>
                )}
            </Form>

            <p className="mt-6 text-center text-sm">
                <TextLink href={logout()}>Log out</TextLink>
            </p>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Confirm your email address',
    description: 'Open the link in the message we sent you.',
};
