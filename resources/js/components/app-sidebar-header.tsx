import { ExternalLink } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useNavigation } from '@/hooks/use-navigation';
import { t } from '@/lib/t';
import { home } from '@/routes';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { place } = useNavigation();

    return (
        <header
            data-bar=""
            className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b bg-background px-4 md:rounded-t-lg md:px-6"
        >
            <SidebarTrigger className="-ml-2" />
            {breadcrumbs.length > 0 && (
                <>
                    <Separator orientation="vertical" className="mr-2 h-4!" />
                    <Breadcrumbs place={place} breadcrumbs={breadcrumbs} />
                </>
            )}
            <Button variant="ghost" className="-mr-3 ml-auto" asChild>
                {/* Not <Link>: only a full load changes <html lang> to the language of the site. */}
                <a href={home.url()}>
                    {t('View site')}
                    <ExternalLink aria-hidden="true" />
                </a>
            </Button>
        </header>
    );
}
