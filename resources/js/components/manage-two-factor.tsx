import { ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Form } from '@/components/form';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

export default function ManageTwoFactor(props: Props) {
    const requiresConfirmation = props.requiresConfirmation ?? false;
    const twoFactorEnabled = props.twoFactorEnabled ?? false;

    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        clearTwoFactorAuthData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);
    const actions = useRef<HTMLDivElement>(null);
    const prevTwoFactorEnabled = useRef(twoFactorEnabled);

    useEffect(() => {
        if (prevTwoFactorEnabled.current && !twoFactorEnabled) {
            clearTwoFactorAuthData();
            // "Turn off" is gone, and the focus with it. The next frame has the button that stays.
            requestAnimationFrame(() =>
                actions.current?.querySelector('button')?.focus(),
            );
        }

        prevTwoFactorEnabled.current = twoFactorEnabled;
    }, [twoFactorEnabled, clearTwoFactorAuthData]);

    if (!(props.canManageTwoFactor ?? false)) {
        return null;
    }

    return (
        <SectionCard
            icon={ShieldCheck}
            title="Two-factor authentication"
            action={
                <StatusBadge state={twoFactorEnabled ? 'done' : 'off'}>
                    {twoFactorEnabled ? 'On' : 'Off'}
                </StatusBadge>
            }
        >
            <p className="mb-4 max-w-prose text-sm/6 text-muted-foreground">
                Logging in also asks for a code from an app on your phone, so a
                stolen password is not enough.
            </p>
            <div ref={actions}>
                {twoFactorEnabled ? (
                    <div className="flex flex-wrap gap-2">
                        <TwoFactorRecoveryCodes
                            recoveryCodesList={recoveryCodesList}
                            fetchRecoveryCodes={fetchRecoveryCodes}
                            errors={errors}
                        />
                        <ConfirmDialog
                            trigger={
                                <Button
                                    variant="ghost"
                                    className="text-danger hover:bg-danger-soft hover:text-danger"
                                >
                                    Turn off
                                </Button>
                            }
                            title="Turn off two-factor authentication?"
                            description="Your password alone is then enough to log in. The recovery codes stop working."
                            confirmLabel="Turn off"
                            form={disable.form()}
                        />
                    </div>
                ) : hasSetupData ? (
                    <Button
                        variant="outline"
                        onClick={() => setShowSetupModal(true)}
                    >
                        Continue setup
                    </Button>
                ) : (
                    <Form
                        {...enable.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setShowSetupModal(true)}
                    >
                        {({ processing }) => (
                            <Button variant="outline" disabled={processing}>
                                Turn on
                            </Button>
                        )}
                    </Form>
                )}
            </div>

            <TwoFactorSetupModal
                isOpen={showSetupModal}
                onClose={() => setShowSetupModal(false)}
                // The button that opened it is replaced by another one.
                onClosed={() =>
                    actions.current?.querySelector('button')?.focus()
                }
                requiresConfirmation={requiresConfirmation}
                twoFactorEnabled={twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
            />
        </SectionCard>
    );
}
