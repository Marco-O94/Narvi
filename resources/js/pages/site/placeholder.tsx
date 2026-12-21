import { Head } from '@inertiajs/react';
import { index } from '@/routes/admin/pages';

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
            <main className="mx-auto flex min-h-svh max-w-2xl flex-col items-start justify-center gap-4 p-6 wrap-anywhere">
                <h1 className="text-3xl font-semibold tracking-tight">
                    {title}
                </h1>
                <p>This site has no home page yet.</p>
                {canOpenPanel && (
                    // Not <Link>: the panel is in another language, and only a full load changes <html lang>.
                    <a
                        href={index.url()}
                        className="underline underline-offset-4 hover:no-underline"
                    >
                        Open the admin panel
                    </a>
                )}
            </main>
        </>
    );
}
