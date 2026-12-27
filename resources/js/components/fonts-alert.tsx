import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { t } from '@/lib/t';

/** The check "fonts" of narvi:doctor when it did not pass. */
export type Fonts = { message: string; fix: string };

export function FontsAlert({ message, fix }: Fonts) {
    return (
        <Alert variant="warning">
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>{t('The fonts of your site do not load')}</AlertTitle>
            <AlertDescription>
                <p>
                    {message} {fix}
                </p>
            </AlertDescription>
        </Alert>
    );
}
