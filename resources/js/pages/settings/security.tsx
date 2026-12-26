import { Head } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { useRef, useState } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import PasswordInput from '@/components/password-input';
import { SectionCard } from '@/components/section-card';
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
import { t } from '@/lib/t';
import { edit } from '@/routes/profile';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

export default function Security(props: Props) {
    return (
        <>
            <Head title={t('Security')} />

            {/* Two short cards in one column, beside the list of passkeys. */}
            <div className="grid gap-6">
                <SectionCard
                    icon={LockKeyhole}
                    title={t('Password')}
                    action={
                        <ChangePassword passwordRules={props.passwordRules} />
                    }
                />

                <ManageTwoFactor
                    canManageTwoFactor={props.canManageTwoFactor}
                    requiresConfirmation={props.requiresConfirmation}
                    twoFactorEnabled={props.twoFactorEnabled}
                />
            </div>

            <ManagePasskeys
                canManagePasskeys={props.canManagePasskeys}
                passkeys={props.passkeys}
            />
        </>
    );
}

function ChangePassword({ passwordRules }: { passwordRules: string }) {
    const [open, setOpen] = useState(false);
    const current = useRef<HTMLInputElement>(null);
    const password = useRef<HTMLInputElement>(null);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">{t('Change password')}</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Change password')}</DialogTitle>
                <DialogDescription>
                    {t('Use a long one that you use nowhere else.')}
                </DialogDescription>
                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    onSuccess={() => setOpen(false)}
                    onError={(errors) =>
                        (errors.current_password
                            ? current
                            : password
                        ).current?.focus()
                    }
                    className="space-y-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <FieldRow
                                id="current_password"
                                label={t('Current password')}
                                required
                                error={errors.current_password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        ref={current}
                                        name="current_password"
                                        autoComplete="current-password"
                                    />
                                )}
                            </FieldRow>

                            <FieldRow
                                id="password"
                                label={t('New password')}
                                required
                                error={errors.password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        ref={password}
                                        name="password"
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                    />
                                )}
                            </FieldRow>

                            <FieldRow
                                id="password_confirmation"
                                label={t('New password, again')}
                                required
                                error={errors.password_confirmation}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                    />
                                )}
                            </FieldRow>

                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    {t('Change password')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Security.layout = () => ({
    breadcrumbs: [
        {
            title: t('Your account'),
            href: edit(),
        },
    ],
});
