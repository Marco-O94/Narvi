import { Head } from '@inertiajs/react';
import { Frame } from '@/blocks/frame';
import type { FrameProps } from '@/blocks/frame';
import { home } from '@/routes';

/** What visitors get at a path without a public page. */
export default function NotFound({
    title,
    ...frame
}: FrameProps & { title: string }) {
    return (
        <Frame {...frame}>
            <Head title={title} />
            {/* The site can be in another language. */}
            <div lang="en" className="px-4 py-24 sm:px-6">
                <div className="mx-auto flex max-w-6xl flex-col items-start gap-4">
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Page not found
                    </h1>
                    <p>No page has this address. It may have moved.</p>
                    <a
                        href={home.url()}
                        className="underline underline-offset-4 hover:no-underline"
                    >
                        Go to the home page
                    </a>
                </div>
            </div>
        </Frame>
    );
}
