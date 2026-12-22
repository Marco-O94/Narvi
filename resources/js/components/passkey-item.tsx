import { KeyRound } from 'lucide-react';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataRow } from '@/components/data-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Passkey } from '@/types/auth';

export default function PasskeyItem({ passkey }: { passkey: Passkey }) {
    return (
        <DataRow
            leading={
                <KeyRound
                    aria-hidden="true"
                    className="size-5 shrink-0 text-muted-foreground"
                />
            }
            title={
                <span className="flex items-center gap-2">
                    <span className="truncate">{passkey.name}</span>
                    {passkey.authenticator && (
                        <Badge variant="secondary">
                            {passkey.authenticator}
                        </Badge>
                    )}
                </span>
            }
            meta={`Added ${passkey.created_at_diff}, ${passkey.last_used_at_diff ? `last used ${passkey.last_used_at_diff}` : 'never used'}`}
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
