import { usePage } from '@inertiajs/react';
import { Component } from 'react';
import type { MouseEvent, ReactElement, ReactNode } from 'react';
import { ActionScope } from '@/blocks/actions';
import { LanguageHint } from '@/blocks/language-hint';
import type { AlsoIn } from '@/blocks/language-hint';
import { MovementScope } from '@/blocks/movement';
import { publicComponents } from '@/blocks/public-components';
import { RenderBlock } from '@/blocks/render';
import type { BlockNode } from '@/blocks/render';
import { ButtonIconContext } from '@/components/ui/button';
import { CurrentPageContext } from '@/components/ui/page-link';
import { BlockImagesContext, LeadImageContext } from '@/lib/block-image';
import type { BlockImages } from '@/lib/block-image';
import { FormResultContext } from '@/lib/block-form';
import { MeasurementContext } from '@/lib/consent';
import type { Measurement } from '@/lib/measure';

export type FrameProps = {
    header: BlockNode[];
    footer: BlockNode[];
    images: BlockImages;
    /** The address of the image that is loaded at once, when the page starts with one. */
    lead?: string | null;
    /** The first link of the page, over the header. The panel gives none. */
    skip?: SkipWords | null;
    /** Null when the page is in no other language. The panel gives none. */
    alsoIn?: AlsoIn | null;
    /** What measures the page, or null when nothing does. The panel gives none. */
    measurement?: Measurement | null;
    /** Whether a block of the page is its <main>: see holdsMain(). */
    hasMain?: boolean;
};

/** The language of the words, when it is not that of the site. */
type SkipWords = { words: string; lang: string | null };

// The anchor of a block has only lowercase letters, digits and hyphens: none can be the same.
const contentId = '_content';

/** In milliseconds. The browser asks once, when it starts to move, and does it at once. */
const GLIDE = 500;

/** Lets the page glide to its part that a pressed link leads to: see "data-gliding" in resources/css/app.css. */
function glide({ target }: MouseEvent) {
    const link = (target as Element).closest<HTMLAnchorElement>('a[href*="#"]');

    if (link?.href.split('#')[0] === location.href.split('#')[0]) {
        const { documentElement } = document;
        documentElement.dataset.gliding = '';
        setTimeout(() => delete documentElement.dataset.gliding, GLIDE);
    }
}

/** The header and the footer of the site around the content of a page. */
export function Frame({
    header,
    footer,
    images,
    lead = null,
    skip = null,
    alsoIn = null,
    measurement,
    hasMain = false,
    isStill = false,
    children,
}: {
    /** The builder draws by itself the one that it changes. */
    header: BlockNode[] | ReactElement;
    footer: BlockNode[] | ReactElement;
    images: BlockImages;
    lead?: string | null;
    skip?: SkipWords | null;
    alsoIn?: AlsoIn | null;
    measurement?: Measurement | null;
    hasMain?: boolean;
    /** The builder, while it changes the page: no block moves by itself. */
    isStill?: boolean;
    children: ReactNode;
}) {
    const draw = (part: BlockNode[] | ReactElement) =>
        Array.isArray(part) ? <Blocks blocks={part} /> : part;
    const isEmpty = (part: BlockNode[] | ReactElement) =>
        Array.isArray(part) && part.length === 0;
    const { url, props, flash } = usePage();
    const path = url.replace(/[?#].*$/, '');
    const hasSkip = skip !== null && !isEmpty(header);
    const Main = hasMain ? 'div' : 'main';

    return (
        <CurrentPageContext value={path}>
            <BlockImagesContext value={images}>
                <FormResultContext
                    value={{
                        sent: flash.sent as string | undefined,
                        errors: props.errors,
                    }}
                >
                    <MeasurementContext value={measurement}>
                        <LeadImageContext value={lead}>
                            <ButtonIconContext value={null}>
                                <MovementScope isStill={isStill}>
                                    {/* The blocks follow the width of this element, not of the window: a preview of the panel gives them another. */}
                                    <div
                                        data-site=""
                                        onClickCapture={
                                            isStill ? undefined : glide
                                        }
                                        className="@container relative flex min-h-svh flex-col"
                                    >
                                        {hasSkip && (
                                            <a
                                                href={`#${contentId}`}
                                                lang={skip.lang ?? undefined}
                                                className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:inline-flex focus:min-h-11 focus:items-center focus:rounded-md focus:bg-primary focus:px-5 focus:font-semibold focus:text-primary-foreground focus:outline-2 focus:-outline-offset-4 focus:outline-current"
                                            >
                                                {skip.words}
                                            </a>
                                        )}
                                        {alsoIn && <LanguageHint {...alsoIn} />}
                                        {!isEmpty(header) && (
                                            <header className="outline-none">
                                                {draw(header)}
                                            </header>
                                        )}
                                        <Main
                                            className="flex-1 outline-none"
                                            {...(hasSkip && {
                                                id: contentId,
                                                tabIndex: -1,
                                            })}
                                        >
                                            {children}
                                        </Main>
                                        {!isEmpty(footer) && (
                                            <footer className="border-t">
                                                {draw(footer)}
                                            </footer>
                                        )}
                                    </div>
                                </MovementScope>
                            </ButtonIconContext>
                        </LeadImageContext>
                    </MeasurementContext>
                </FormResultContext>
            </BlockImagesContext>
        </CurrentPageContext>
    );
}

export function Blocks({ blocks }: { blocks: BlockNode[] }) {
    return (
        <ActionScope>
            {blocks.map((block, index) => (
                // The blocks come from the server and never reorder here.
                // eslint-disable-next-line react/no-array-index-key
                <BlockBoundary key={index}>
                    <RenderBlock node={block} components={publicComponents} />
                </BlockBoundary>
            ))}
        </ActionScope>
    );
}

/** Leaves out a block that fails to render, instead of the whole page. React logs the error to the console. */
class BlockBoundary extends Component<
    { children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        return this.state.failed ? null : this.props.children;
    }
}
