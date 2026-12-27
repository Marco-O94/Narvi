import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Frame } from '@/blocks/frame';
import type { FrameProps } from '@/blocks/frame';

/** What a public page has around its content, from the props that App\PublicPage sends. */
export default function SiteLayout({
    title,
    description,
    header,
    footer,
    images,
    lead,
    skip,
    alsoIn,
    measurement = null,
    hasMain,
    children,
}: FrameProps & {
    title: string;
    description: string | null;
    children: ReactNode;
}) {
    return (
        <Frame
            {...{
                header,
                footer,
                images,
                lead,
                skip,
                alsoIn,
                measurement,
                hasMain,
            }}
        >
            <Head title={title}>
                {description && (
                    <meta
                        head-key="description"
                        name="description"
                        content={description}
                    />
                )}
            </Head>
            {children}
        </Frame>
    );
}
