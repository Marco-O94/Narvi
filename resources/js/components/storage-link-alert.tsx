import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { t, tx } from '@/lib/t';

export function StorageLinkAlert() {
    return (
        <Alert variant="warning">
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>{t('Images cannot be shown')}</AlertTitle>
            <AlertDescription>
                <p>
                    {tx(
                        'The link from public/storage to the uploaded files is missing or wrong. Run <code>php artisan storage:link --force</code> on the server.',
                        {
                            code: (words) => (
                                <code className="font-mono text-[0.8125rem]/5">
                                    {words}
                                </code>
                            ),
                        },
                    )}
                </p>
            </AlertDescription>
        </Alert>
    );
}
