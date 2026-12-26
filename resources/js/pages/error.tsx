import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import AuthCardLayout from '@/layouts/auth/auth-card-layout';
import { httpError } from '@/lib/http-errors';
import { t } from '@/lib/t';
import { dashboard } from '@/routes';

/** An error of the panel in production. It stands alone: what failed may be what the menu needs. */
export default function ErrorPage({ status }: { status: number }) {
    const { title, text } = httpError(status);
    // Asking again gives the same answer.
    const isFinal = [403, 404, 410].includes(status);

    return (
        <AuthCardLayout title={title} description={text}>
            <Head title={title} />
            <div className="grid gap-3">
                {!isFinal && (
                    <Button
                        size="lg"
                        className="w-full"
                        onClick={() => window.location.reload()}
                    >
                        {t('Try again')}
                    </Button>
                )}
                <Button
                    size="lg"
                    variant={isFinal ? 'default' : 'outline'}
                    className="w-full"
                    asChild
                >
                    <a href={dashboard.url()}>{t('Go to the dashboard')}</a>
                </Button>
            </div>
            <p className="mt-6 text-center text-xs/5 text-muted-foreground tabular-nums">
                {t('Error :status', { status })}
            </p>
        </AuthCardLayout>
    );
}
