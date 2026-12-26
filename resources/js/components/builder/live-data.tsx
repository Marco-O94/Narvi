import { useHttp } from '@inertiajs/react';
import { useContext, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import BlockDataController from '@/actions/App/Http/Controllers/Admin/BlockDataController';
import type { Props } from '@/components/blocks/schema';
import { LanguageContext, PageContext } from '@/components/builder/root';
import { t } from '@/lib/t';

/** Asks the server what a block with a source shows for these props, as the public page does on each view. */
export function LiveData({
    type,
    title,
    props,
    children,
}: {
    type: string;
    title: string;
    props: Props;
    children: (data: Props) => ReactNode;
}) {
    const { submit, transform, cancel } = useHttp<
        Record<string, never>,
        { data: Props | null }
    >({});
    // Undefined until the first answer. Null when there is none.
    const [data, setData] = useState<Props | null>();
    const language = useContext(LanguageContext);
    const { id: page, parts } = useContext(PageContext);
    // The props are a new object on each render, and the same question.
    const question = JSON.stringify({ type, props, language, page });

    useEffect(() => {
        const timer = setTimeout(() => {
            transform(() => JSON.parse(question));
            submit(BlockDataController(), {
                onSuccess: ({ data }) => setData(data),
                onHttpException: () => setData(null),
                onNetworkError: () => setData(null),
            }).catch(() => {
                // Handled above, or cancelled by a newer change.
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            cancel();
        };
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [question, parts]);

    if (data) {
        return children(data);
    }

    return (
        <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
            {data === undefined
                ? t('Loading :title…', { title })
                : t(
                      ':title has nothing to show with these values. Visitors do not see it.',
                      { title },
                  )}
        </p>
    );
}
