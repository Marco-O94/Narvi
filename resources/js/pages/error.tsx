import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { httpError } from '@/lib/http-errors';
import { dashboard } from '@/routes';

/** An error of the panel in production. It stands alone: what failed may be what the menu needs. */
export default function ErrorPage({ status }: { status: number }) {
    const { title, text } = httpError(status);

    return (
        <main className="mx-auto flex min-h-svh max-w-lg flex-col items-start justify-center gap-4 p-6">
            <Head title={title} />
            <p className="text-sm text-muted-foreground tabular-nums">
                Error {status}
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
            <p>{text}</p>
            <div className="flex flex-wrap gap-2">
                {status !== 403 && status !== 404 && (
                    <Button
                        variant="outline"
                        onClick={() => window.location.reload()}
                    >
                        Try again
                    </Button>
                )}
                <Button asChild>
                    <a href={dashboard.url()}>Go to the dashboard</a>
                </Button>
            </div>
        </main>
    );
}
