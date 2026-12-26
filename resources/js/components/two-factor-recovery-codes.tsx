import { Form } from '@/components/form';
import { Refusal } from '@/components/refusal';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { t } from '@/lib/t';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorRecoveryCodes({
    recoveryCodesList,
    fetchRecoveryCodes,
    errors,
}: Props) {
    return (
        <Dialog
            onOpenChange={(open) => {
                // Again each time: one that was used since is gone.
                if (open) {
                    void fetchRecoveryCodes();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">{t('View recovery codes')}</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Recovery codes')}</DialogTitle>
                <DialogDescription>
                    {t(
                        'Each code logs you in once, in place of the one from your phone. Keep them in a password manager.',
                    )}
                </DialogDescription>

                {errors.length > 0 ? (
                    <Refusal
                        title={t('Something went wrong')}
                        errors={errors}
                    />
                ) : (
                    <ul
                        aria-label={t('Recovery codes')}
                        aria-busy={recoveryCodesList.length === 0}
                        className="grid gap-x-6 gap-y-1 rounded-lg bg-muted p-4 font-mono text-[0.8125rem]/5 sm:grid-cols-2"
                    >
                        {recoveryCodesList.length > 0
                            ? recoveryCodesList.map((code) => (
                                  <li key={code} className="wrap-anywhere">
                                      {code}
                                  </li>
                              ))
                            : Array.from({ length: 8 }, (_, index) => (
                                  <li key={index} aria-hidden="true">
                                      <Skeleton className="h-5" />
                                  </li>
                              ))}
                    </ul>
                )}

                <p
                    id="regenerate-warning"
                    className="text-xs/5 text-muted-foreground"
                >
                    {t('With new codes the old ones stop working.')}
                </p>
                <DialogFooter>
                    <Form
                        {...regenerateRecoveryCodes.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={fetchRecoveryCodes}
                    >
                        {({ processing }) => (
                            <Button
                                variant="outline"
                                disabled={processing}
                                aria-describedby="regenerate-warning"
                            >
                                {t('Make new codes')}
                            </Button>
                        )}
                    </Form>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
