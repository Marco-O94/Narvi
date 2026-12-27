import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { KeyRound } from 'lucide-react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { passkeyError } from '@/lib/passkey-error';
import { t } from '@/lib/t';
import { dashboard } from '@/routes';

/** The ways in without the password, under the form with it. Shows nothing when there are none. */
export default function PasskeyVerify({
    routes,
    label,
    children,
}: {
    routes?: {
        options: UrlMethodPair;
        submit: UrlMethodPair;
    };
    label: string;
    /** The other ways, as buttons of the same look. */
    children?: ReactNode;
}) {
    const { verify, isLoading, error, isSupported } = usePasskeyVerify({
        ...(routes && {
            routes: {
                options: routes.options.url,
                submit: routes.submit.url,
            },
        }),
        onSuccess: (response) => {
            router.visit(response.redirect ?? dashboard.url());
        },
    });

    if (!isSupported && !children) {
        return null;
    }

    return (
        <>
            <div className="my-6 flex items-center gap-4 text-sm text-muted-foreground">
                <span className="h-px flex-1 bg-border" />
                {t('or')}
                <span className="h-px flex-1 bg-border" />
            </div>

            <div className="grid gap-3">
                {isSupported && (
                    <Button
                        type="button"
                        variant="outline"
                        size="lg"
                        className="w-full"
                        onClick={verify}
                        disabled={isLoading}
                    >
                        {isLoading ? <Spinner /> : <KeyRound />}
                        {label}
                    </Button>
                )}
                {error && (
                    <InputError
                        message={passkeyError(error)}
                        className="text-center"
                    />
                )}
                {children}
            </div>
        </>
    );
}
