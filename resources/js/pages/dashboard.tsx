import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { DashboardComponent } from '@/components/dashboard/components';
import type {
    DashboardData,
    ModuleListData,
} from '@/components/dashboard/components';
import { Customise } from '@/components/dashboard/customise';
import type { Customisable } from '@/components/dashboard/customise';
import type { Section } from '@/components/dashboard/layout';
import { Page, PageHeader } from '@/components/page';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { close } from '@/routes/admin/dashboard';
import { create } from '@/routes/admin/pages';

type Props = DashboardData & {
    sections: Section[];
    /** What the lists of the modules show, by the name of the component. */
    lists: Record<string, ModuleListData>;
    /** Only for administrators. */
    customise: Customisable | null;
};

export default function Dashboard({
    sections,
    lists,
    customise,
    ...data
}: Props) {
    const [isCustomising, setIsCustomising] = useState(false);
    const opener = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title={t('Dashboard')} />

            {isCustomising && customise ? (
                <Customise
                    sections={sections}
                    options={customise}
                    onClose={() => {
                        flushSync(() => setIsCustomising(false));
                        opener.current?.focus();
                    }}
                />
            ) : (
                <Page>
                    <PageHeader
                        title={t('Dashboard')}
                        actions={
                            <>
                                {customise && (
                                    <Button
                                        ref={opener}
                                        variant="outline"
                                        onClick={() => setIsCustomising(true)}
                                    >
                                        {t('Customise')}
                                    </Button>
                                )}
                                <Button asChild>
                                    <Link href={create()}>{t('New page')}</Link>
                                </Button>
                            </>
                        }
                    />

                    {sections.map(({ columns, wide }, index) => (
                        <div
                            // Neither sections nor columns have an identity of their own, and they never change here.
                            // eslint-disable-next-line react/no-array-index-key
                            key={index}
                            // A component can have nothing to show. The others then take the room of its column, or of its section.
                            className="flex flex-col gap-6 not-has-[>*>*]:hidden xl:flex-row xl:items-start"
                        >
                            {columns.map((names, column) => (
                                <div
                                    // eslint-disable-next-line react/no-array-index-key
                                    key={column}
                                    className={cn(
                                        'min-w-0 space-y-6 empty:hidden xl:flex-1',
                                        wide && column === 0 && 'xl:flex-2',
                                    )}
                                >
                                    {names.map((name) => (
                                        <DashboardComponent
                                            key={name}
                                            name={name}
                                            data={data}
                                            lists={lists}
                                            onClose={() =>
                                                router.visit(close(name), {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                    // The button is gone with the component. This one, which brings it back, stays with the state.
                                                    onSuccess: () =>
                                                        opener.current?.focus(),
                                                })
                                            }
                                        />
                                    ))}
                                </div>
                            ))}
                        </div>
                    ))}
                </Page>
            )}
        </>
    );
}

Dashboard.layout = () => ({
    breadcrumbs: [
        {
            title: t('Dashboard'),
            href: dashboard(),
        },
    ],
});
