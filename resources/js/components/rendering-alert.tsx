import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { t } from '@/lib/t';

/** The check "rendering" of narvi:doctor when it did not pass. */
export type Rendering = { fix: string };

export function RenderingAlert({
    fix,
    action,
}: Rendering & {
    /** An icon button at the end of the title. */
    action?: ReactNode;
}) {
    return (
        <Alert variant="warning" className={action ? 'pr-14' : undefined}>
            <TriangleAlert aria-hidden="true" />
            <AlertTitle>
                {t(
                    'Some AI services and search engines see your pages without text',
                )}
            </AlertTitle>
            <AlertDescription>
                <p>
                    {t('Server-side rendering is not running.')} {fix}
                </p>
            </AlertDescription>
            {action && <div className="absolute top-1 right-1.5">{action}</div>}
        </Alert>
    );
}
