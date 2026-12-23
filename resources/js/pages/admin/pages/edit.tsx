import { Head } from '@inertiajs/react';
import { Builder } from '@/components/builder/builder';
import type { BuilderProps } from '@/components/builder/builder';

export default function Edit(props: BuilderProps) {
    return (
        <>
            <Head title={props.page?.title ?? 'New page'} />
            <Builder {...props} />
        </>
    );
}
