import { Head, Link, usePage } from '@inertiajs/react';
import { MailWarning, UserRound } from 'lucide-react';
import { useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import PasswordInput from '@/components/password-input';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/t';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { auth } = usePage<PageProps>().props;
    const [email, setEmail] = useState(auth.user.email);

    return (
        <>
            <Head title={t('Profile')} />

            {mustVerifyEmail && auth.user.email_verified_at === null && (
                <Alert variant="warning">
                    <MailWarning aria-hidden="true" />
                    <AlertTitle>
                        {t('Your email address is not confirmed')}
                    </AlertTitle>
                    <AlertDescription>
                        <p role="status">
                            {status === 'verification-link-sent'
                                ? t(
                                      'A new link was sent to your email address.',
                                  )
                                : t(
                                      'Open the link in the message we sent you.',
                                  )}
                        </p>
                        <Button
                            size="sm"
                            variant="outline"
                            className="mt-1"
                            asChild
                        >
                            <Link href={send()} as="button">
                                {t('Send the link again')}
                            </Link>
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <Form
                {...ProfileController.update.form()}
                options={{
                    preserveScroll: true,
                }}
            >
                {({ processing, errors }) => (
                    <SectionCard
                        icon={UserRound}
                        title={t('Your details')}
                        footer={
                            <Button
                                disabled={processing}
                                data-test="update-profile-button"
                            >
                                {t('Save')}
                            </Button>
                        }
                    >
                        <div className="space-y-5">
                            <FieldRow
                                id="name"
                                label={t('Name')}
                                required
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="name"
                                        defaultValue={auth.user.name}
                                        autoComplete="name"
                                    />
                                )}
                            </FieldRow>

                            <FieldRow
                                id="email"
                                label={t('Email address')}
                                required
                                error={errors.email}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="email"
                                        name="email"
                                        value={email}
                                        onChange={(event) =>
                                            setEmail(event.target.value)
                                        }
                                        autoComplete="username"
                                    />
                                )}
                            </FieldRow>

                            {(email !== auth.user.email ||
                                errors.current_password) && (
                                <FieldRow
                                    id="current_password"
                                    label={t('Current password')}
                                    required
                                    hint={t(
                                        'Needed to change your email address.',
                                    )}
                                    error={errors.current_password}
                                >
                                    {(control) => (
                                        <PasswordInput
                                            {...control}
                                            name="current_password"
                                            autoComplete="current-password"
                                        />
                                    )}
                                </FieldRow>
                            )}
                        </div>
                    </SectionCard>
                )}
            </Form>

            <DeleteUser />
        </>
    );
}

Profile.layout = () => ({
    breadcrumbs: [
        {
            title: t('Your account'),
            href: edit(),
        },
    ],
});
