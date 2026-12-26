import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function Breadcrumbs({
    place = null,
    breadcrumbs,
}: {
    /** The module, or the part of the menu, that the screen is in. It has no screen of its own to go to. */
    place?: string | null;
    breadcrumbs: BreadcrumbItemType[];
}) {
    // On a phone there is room for the last two.
    const outer = (index: number) =>
        cn('shrink-0', index < breadcrumbs.length - 2 && 'max-sm:hidden');

    return (
        <Breadcrumb className="min-w-0">
            <BreadcrumbList>
                {/* The first screen of a module can have its name. */}
                {place && place !== breadcrumbs[0]?.title && (
                    <>
                        <BreadcrumbItem className={outer(-1)}>
                            {place}
                        </BreadcrumbItem>
                        <BreadcrumbSeparator className={outer(-1)} />
                    </>
                )}
                {breadcrumbs.map((item, index) => {
                    const isLast = index === breadcrumbs.length - 1;

                    return (
                        <Fragment key={index}>
                            <BreadcrumbItem
                                className={isLast ? undefined : outer(index)}
                            >
                                {isLast ? (
                                    <BreadcrumbPage>
                                        {item.title}
                                    </BreadcrumbPage>
                                ) : (
                                    <BreadcrumbLink asChild>
                                        <Link
                                            href={item.href}
                                            className="truncate max-sm:max-w-32"
                                        >
                                            {item.title}
                                        </Link>
                                    </BreadcrumbLink>
                                )}
                            </BreadcrumbItem>
                            {!isLast && (
                                <BreadcrumbSeparator className={outer(index)} />
                            )}
                        </Fragment>
                    );
                })}
            </BreadcrumbList>
        </Breadcrumb>
    );
}
