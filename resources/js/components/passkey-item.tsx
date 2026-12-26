import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataRow } from '@/components/data-list';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/t';
import type { Passkey } from '@/types/auth';

export default function PasskeyItem({ passkey }: { passkey: Passkey }) {
    const { name, authenticator, created_at_diff, last_used_at_diff } = passkey;
    const added = authenticator
        ? t(':authenticator, added :when', {
              authenticator,
              when: created_at_diff,
          })
        : t('Added :when', { when: created_at_diff });
    const used = last_used_at_diff
        ? t('last used :when', { when: last_used_at_diff })
        : t('never used');

    return (
        <DataRow
            title={name}
            meta={`${added}, ${used}`}
            actions={
                <ConfirmDialog
                    trigger={
                        <Button variant="outline" size="sm">
                            {/* In one element: the space between two would be the gap of the button. */}
                            <span>
                                {t('Remove')}
                                <span className="sr-only"> {name}</span>
                            </span>
                        </Button>
                    }
                    title={t('Remove “:name”?', { name })}
                    description={t(
                        'You can no longer log in with this passkey.',
                    )}
                    confirmLabel={t('Remove passkey')}
                    form={destroy.form(passkey.id)}
                />
            }
        />
    );
}
