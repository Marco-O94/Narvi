import { Head } from '@inertiajs/react';
import { Builder } from '@/components/builder/builder';
import type { BuilderProps } from '@/components/builder/builder';
import { t } from '@/lib/t';

export default function Edit(props: BuilderProps) {
    return (
        <>
            <Head title={props.page?.title ?? t('New page')} />
            <Builder {...props} />
        </>
    );
}
