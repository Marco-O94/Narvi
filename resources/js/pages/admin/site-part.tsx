import { Head } from '@inertiajs/react';
import { humanise } from '@/components/blocks/schema';
import { Builder } from '@/components/builder/builder';
import type { BuilderProps } from '@/components/builder/builder';
import type { SitePart } from '@/components/builder/save';

/** The builder on the header or the footer of the site, or on a template of pages. */
export default function Part(
    props: Pick<BuilderProps, 'history' | 'catalogue' | 'frame'> & {
        part: SitePart;
    },
) {
    return (
        <>
            <Head
                title={props.part.template?.title ?? humanise(props.part.name)}
            />
            <Builder {...props} page={null} canEditSite />
        </>
    );
}
