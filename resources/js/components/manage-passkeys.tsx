import { router } from '@inertiajs/react';
import { Fingerprint, KeyRound } from 'lucide-react';
import { DataList } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import PasskeyItem from '@/components/passkey-item';
import PasskeyRegistration from '@/components/passkey-register';
import { SectionCard } from '@/components/section-card';
import { t } from '@/lib/t';
import type { Passkey } from '@/types/auth';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

export default function ManagePasskeys(props: Props) {
    const passkeys = props.passkeys ?? [];

    if (!(props.canManagePasskeys ?? false)) {
        return null;
    }

    return (
        <SectionCard
            icon={Fingerprint}
            title={t('Passkeys')}
            description={t(
                'Log in with your fingerprint or your face, without a password.',
            )}
            action={<PasskeyRegistration onSuccess={() => router.reload()} />}
            flush
        >
            {passkeys.length > 0 ? (
                <DataList>
                    {passkeys.map((passkey) => (
                        <PasskeyItem key={passkey.id} passkey={passkey} />
                    ))}
                </DataList>
            ) : (
                <EmptyState icon={KeyRound} title={t('No passkeys yet')} />
            )}
        </SectionCard>
    );
}
