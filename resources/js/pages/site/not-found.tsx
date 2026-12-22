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
            <div lang="en" className="px-5 py-20 @2xl:px-8 @2xl:py-28">
                <div className="mx-auto flex max-w-6xl flex-col items-start gap-5">
                    <h1 className="text-4xl/[1.1] font-semibold tracking-[-0.03em] @2xl:text-5xl/[1.08] @5xl:text-6xl/[1.05]">
                        Page not found
                    </h1>
                    <p className="text-lg/8 text-muted-foreground">
                        No page has this address. It may have moved.
                    </p>
                    <a
                        href={home.url()}
                        className="mt-2 inline-flex min-h-11 items-center rounded-md bg-primary px-5 font-semibold text-primary-foreground transition-colors hover:bg-primary-hover focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current"
                    >
                        Go to the home page
                    </a>
                </div>
            </div>
        </Frame>
    );
}
