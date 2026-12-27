import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useState } from 'react';
import { FieldRow } from '@/components/field-row';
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
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { passkeyError } from '@/lib/passkey-error';
import { t } from '@/lib/t';

type Props = {
    onSuccess: () => void;
};

export default function PasskeyRegistration({ onSuccess }: Props) {
    const [name, setName] = useState(() => {
        const ua = navigator.userAgent;

        const browser = [
            { pattern: /Edg|Edge/, name: 'Edge' },
            { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
            { pattern: /Firefox|FxiOS/, name: 'Firefox' },
            { pattern: /Chrome|CriOS/, name: 'Chrome' },
            { pattern: /Safari/, name: 'Safari' },
        ].find(({ pattern }) => pattern.test(ua))?.name;

        const os = [
            { pattern: /iPhone/, name: 'iPhone' },
            { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
            { pattern: /Android/, name: 'Android' },
            { pattern: /Mac/, name: 'Mac' },
            { pattern: /Windows/, name: 'Windows' },
        ].find(({ pattern }) => pattern.test(ua))?.name;

        return browser && os
            ? t(':browser on :system', { browser, system: os })
            : (browser ?? os ?? '');
    });

    const [open, setOpen] = useState(false);
    const { register, isLoading, error, isSupported } = usePasskeyRegister({
        onSuccess: () => {
            setOpen(false);
            onSuccess();
        },
    });

    if (!isSupported) {
        return (
            <p className="text-sm/6 text-muted-foreground">
                {t('This browser has no passkeys.')}
            </p>
        );
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">{t('Add passkey')}</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Add a passkey')}</DialogTitle>
                <DialogDescription>
                    {t(
                        'Your browser asks for your fingerprint, your face or the lock of this device.',
                    )}
                </DialogDescription>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (name.trim() && !isLoading) {
                            void register(name);
                        }
                    }}
                    className="space-y-5"
                >
                    <FieldRow
                        id="passkey-name"
                        label={t('Name')}
                        required
                        error={error ? passkeyError(error) : undefined}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                value={name}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                            />
                        )}
                    </FieldRow>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {t('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button disabled={isLoading || !name.trim()}>
                            {isLoading && <Spinner />}
                            {t('Add passkey')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
