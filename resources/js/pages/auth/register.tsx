import { Head } from '@inertiajs/react';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
};

export default function Register({ passwordRules }: Props) {
    return (
        <>
            <Head title="Create an account" />
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="space-y-5"
            >
                {({ processing, errors }) => (
                    <>
                        <FieldRow id="name" label="Name" error={errors.name}>
                            {(control) => (
                                <Input
                                    {...control}
                                    name="name"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <FieldRow
                            id="email"
                            label="Email address"
                            error={errors.email}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="email"
                                    name="email"
                                    required
                                    autoComplete="email"
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <FieldRow
                            id="password"
                            label="Password"
                            error={errors.password}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    name="password"
                                    required
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <FieldRow
                            id="password_confirmation"
                            label="Password, again"
                            error={errors.password_confirmation}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
                                    className="md:h-10"
                                />
                            )}
                        </FieldRow>

                        <Button
                            size="lg"
                            className="w-full"
                            data-test="register-user-button"
                        >
                            {processing && <Spinner />}
                            Create account
                        </Button>

                        <p className="text-center text-sm text-muted-foreground">
                            Already have an account?{' '}
                            <TextLink href={login()}>Log in</TextLink>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Create an account',
    description:
        'An administrator has to approve it before you can open the panel.',
};
