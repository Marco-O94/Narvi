import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { AnimatedRow, AnimatedRows } from '@/components/motion';
import { TitleIcon } from '@/components/section-card';
import { cn } from '@/lib/utils';

/** A list on its own surface: its views and its search in a bar, then a DataTable, a DataList or an EmptyState. The Pagination goes under it. */
export function ListCard({
    label,
    icon,
    heading = false,
    description,
    views,
    search,
    wideSearch = false,
    children,
}: {
    /** What the list holds, such as "Products". */
    label: string;
    /** Beside the label where it is a visible heading. */
    icon?: LucideIcon;
    /** The label is a visible heading: for a screen with more than one list. It is one with "description" too. */
    heading?: boolean;
    /** One line under the label. */
    description?: ReactNode;
    /** A SectionNav, with a count for each. */
    views?: ReactNode;
    /** A ListSearch. */
    search?: ReactNode;
    /** For a label that does not fit in the usual width. */
    wideSearch?: boolean;
    children: ReactNode;
}) {
    return (
        <section
            aria-label={label}
            className="overflow-hidden rounded-lg border bg-card text-card-foreground shadow-card [&>:is(ul,ol,[data-empty])]:rounded-none [&>:is(ul,ol,[data-empty])]:border-0"
        >
            {(heading || description) && (
                <div className="border-b px-4 py-3">
                    <h2 className="flex items-start gap-2 text-base/6 font-semibold">
                        {icon && <TitleIcon icon={icon} />}
                        {label}
                    </h2>
                    {description && (
                        <p className="max-w-[72ch] text-sm/5 text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
            )}
            {(views || search) && (
                <div className="flex flex-wrap items-center gap-x-4 border-b pr-4 pl-1 [&_nav]:border-0 [&_nav_ul]:mx-0 [&_nav_ul>li>*]:h-12">
                    {views && (
                        <div className="min-w-0 flex-1 basis-100 max-sm:basis-full">
                            {views}
                        </div>
                    )}
                    {search && (
                        <div
                            className={cn(
                                'my-1.5 ml-3 flex max-w-full min-w-0 empty:hidden max-sm:w-full',
                                wideSearch ? 'sm:min-w-80' : 'w-70',
                                !views && 'sm:ml-auto',
                            )}
                        >
                            {search}
                        </div>
                    )}
                </div>
            )}
            {children}
        </section>
    );
}

/**
 * As the className of a DataTable whose buttons must stay in view: without room for its columns each row is a small block, with its facts under the name.
 * Only the first title is still seen, so a fact that needs its title says it itself, with "lg:hidden".
 */
export const stacked =
    'max-lg:block max-lg:[&_:is(thead,tbody,thead_tr,th)]:block max-lg:[&_thead_th]:w-full! max-lg:[&_thead_th+th]:sr-only max-lg:[&_tbody_tr]:flex max-lg:[&_tbody_tr]:flex-wrap max-lg:[&_tbody_tr]:items-center max-lg:[&_tbody_tr]:gap-x-4 max-lg:[&_tbody_tr]:gap-y-2 max-lg:[&_tbody_tr]:px-4 max-lg:[&_tbody_tr]:py-3 max-lg:[&_tbody_:is(th,td)]:p-0 max-lg:[&_tbody_th]:basis-full';

export type Column = {
    /** With the unit, such as "Price, EUR". */
    title: string;
    /** In percent of the table, such as "18%". */
    width?: string;
    /** Numbers stand at the right, under each other. Give the cells of the column the same. */
    numeric?: boolean;
    /** For a column without a visible title, such as the one of the menus. */
    hidden?: boolean;
    /** Such as "max-sm:hidden", when its facts are under the name on a phone. Give the cells of the column the same. */
    className?: string;
};

/** Facts in columns. Its children are DataTableRow. On a phone it scrolls sideways inside its card. */
export function DataTable({
    columns,
    className = 'min-w-190',
    children,
}: {
    columns: Column[];
    /** The width under which it scrolls. */
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className="relative overflow-x-auto">
            <table className={cn('w-full text-sm/5', className)}>
                <thead>
                    <tr>
                        {columns.map(
                            ({ title, width, numeric, hidden, className }) => (
                                <th
                                    key={title}
                                    scope="col"
                                    style={{ width }}
                                    className={cn(
                                        'border-b bg-muted px-4 py-2 text-xs/4 font-medium whitespace-nowrap text-muted-foreground',
                                        numeric ? 'text-right' : 'text-left',
                                        className,
                                    )}
                                >
                                    {hidden ? (
                                        <span className="sr-only">{title}</span>
                                    ) : (
                                        title
                                    )}
                                </th>
                            ),
                        )}
                    </tr>
                </thead>
                <AnimatedRows>{children}</AnimatedRows>
            </table>
        </div>
    );
}

/**
 * Its children are one NameCell, then a DataCell for each other column. Give it a key. When the title in the NameCell is a link or
 * a button, a click anywhere in the row presses it, but for one on something else that can be pressed.
 */
export function DataTableRow({ children }: { children: ReactNode }) {
    return (
        <AnimatedRow
            className="border-b transition-colors last:border-0 has-[[data-title]>:is(a,button)]:cursor-pointer has-[[data-title]>:is(a,button)]:hover:bg-muted/50 has-[[data-title]>[aria-pressed=true]]:bg-foreground/5"
            // Not a link stretched over the row, as in a DataRow: Safari before 2026 stretches it over the whole table.
            onClick={({ target, currentTarget }) => {
                const pressed = target as Element;

                if (
                    // A click in a menu or in a dialog of the row comes here too.
                    currentTarget.contains(pressed) &&
                    !pressed.closest('a, button, input, label') &&
                    // Who selects a text to copy it stays here.
                    !getSelection()?.toString()
                ) {
                    currentTarget
                        .querySelector<HTMLElement>(
                            '[data-title] > :is(a, button)',
                        )
                        ?.click();
                }
            }}
        >
            {children}
        </AnimatedRow>
    );
}

/** The cell that names the row. */
export function NameCell({
    picture,
    title,
    meta,
}: {
    /** 40 px, or an icon. */
    picture?: ReactNode;
    /** Mostly a Link. */
    title: ReactNode;
    /** Only what helps to know the thing, such as its path. */
    meta?: ReactNode;
}) {
    return (
        <th scope="row" className="px-4 py-2 text-left font-normal">
            <div className="flex min-h-7 items-center gap-3">
                {picture}
                <div className="min-w-0">
                    <div
                        data-title=""
                        className="font-medium wrap-anywhere [&>:is(a,button)]:rounded-sm [&>:is(a,button)]:decoration-border [&>:is(a,button)]:underline-offset-4 [&>:is(a,button)]:outline-none [&>:is(a,button)]:hover:decoration-current [&>:is(a,button)]:focus-visible:ring-[3px] [&>:is(a,button)]:focus-visible:ring-ring/50 [&>:is(a,button):not(:has(svg))]:underline"
                    >
                        {title}
                    </div>
                    {meta && (
                        <div className="text-xs/4 text-muted-foreground">
                            {meta}
                        </div>
                    )}
                </div>
            </div>
        </th>
    );
}

export function DataCell({
    numeric = false,
    alert = false,
    quiet = false,
    className,
    children,
}: {
    numeric?: boolean;
    /** Zero, or late: it stands out. */
    alert?: boolean;
    /** Second text. */
    quiet?: boolean;
    className?: string;
    children?: ReactNode;
}) {
    return (
        <td
            className={cn(
                'px-4 py-2',
                numeric && 'text-right whitespace-nowrap tabular-nums',
                quiet && 'text-muted-foreground',
                alert && 'font-semibold text-warning',
                className,
            )}
        >
            {children}
        </td>
    );
}
