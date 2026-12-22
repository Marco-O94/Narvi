import { Breadcrumbs } from '@/components/breadcrumbs';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header
            data-bar=""
            className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b bg-background px-4 md:rounded-t-lg md:px-6"
        >
            <SidebarTrigger className="-ml-2" />
            {/* A single one would repeat the title of the page. */}
            {breadcrumbs.length > 1 && (
                <>
                    <Separator orientation="vertical" className="mr-2 h-4!" />
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </>
            )}
        </header>
    );
}
