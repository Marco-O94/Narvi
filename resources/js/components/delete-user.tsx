import { Trash2, UserX } from 'lucide-react';
import { useId, useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import PasswordInput from '@/components/password-input';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';

export default function DeleteUser() {
    const id = useId();
    const password = useRef<HTMLInputElement>(null);

    return (
        <SectionCard
            icon={UserX}
            title="Delete account"
            tone="danger"
            description="Removes your account, your access tokens and your passkeys for good. The pages and the images you made stay on the site."
        >
            <ConfirmDialog
                trigger={
                    <Button
                        variant="outline"
                        className="text-danger hover:bg-danger-soft hover:text-danger"
                        data-test="delete-user-button"
                    >
                        <Trash2 aria-hidden="true" />
                        Delete account
                    </Button>
                }
                title="Delete your account?"
                description="You are logged out at once, and nobody can bring the account back. Type your password to confirm."
                confirmLabel="Delete account"
                form={{
                    ...ProfileController.destroy.form(),
                    onError: () => password.current?.focus(),
                }}
            >
                {(errors) => (
                    <FieldRow
                        id={id}
                        label="Password"
                        error={errors.password}
                        required
                    >
                        {(control) => (
                            <PasswordInput
                                {...control}
                                name="password"
                                ref={password}
                                autoComplete="current-password"
                            />
                        )}
                    </FieldRow>
                )}
            </ConfirmDialog>
        </SectionCard>
    );
}
