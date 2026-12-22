import { Head } from '@inertiajs/react';
import { dashboard } from '@/routes';

/** What "/" shows until a home page is published. */
export default function Placeholder({
    title,
    canOpenPanel,
}: {
    title: string;
    canOpenPanel: boolean;
}) {
    return (
        <>
            <Head title={title} />
            <main className="mx-auto flex min-h-svh max-w-2xl flex-col items-start justify-center gap-5 px-5 py-20 wrap-anywhere">
                <h1 className="text-4xl/[1.1] font-semibold tracking-[-0.03em] md:text-5xl/[1.08]">
                    {title}
                </h1>
                <p className="text-lg/8 text-muted-foreground">
                    This site has no home page yet.
                </p>
                {canOpenPanel && (
                    // Not <Link>: the panel is in another language, and only a full load changes <html lang>.
                    <a
                        href={dashboard.url()}
                        className="mt-2 inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-semibold text-primary-foreground transition-colors hover:bg-primary-hover focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current"
                    >
                        Open the admin panel
                    </a>
                )}
            </main>
        </>
    );
}
