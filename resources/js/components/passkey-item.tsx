import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataRow } from '@/components/data-list';
import { Button } from '@/components/ui/button';
import type { Passkey } from '@/types/auth';

export default function PasskeyItem({ passkey }: { passkey: Passkey }) {
    return (
        <DataRow
            title={passkey.name}
            meta={`${passkey.authenticator ? `${passkey.authenticator}, added` : 'Added'} ${passkey.created_at_diff}, ${passkey.last_used_at_diff ? `last used ${passkey.last_used_at_diff}` : 'never used'}`}
            actions={
                <ConfirmDialog
                    trigger={
                        <Button variant="outline" size="sm">
                            {/* In one element: the space between two would be the gap of the button. */}
                            <span>
                                Remove
                                <span className="sr-only"> {passkey.name}</span>
                            </span>
                        </Button>
                    }
                    title={`Remove “${passkey.name}”?`}
                    description="You can no longer log in with this passkey."
                    confirmLabel="Remove passkey"
                    form={destroy.form(passkey.id)}
                />
            }
        />
    );
}
