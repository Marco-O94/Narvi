import { Head } from '@inertiajs/react';
import {
    ChevronRight,
    CircleCheck,
    Plus,
    Power,
    PowerOff,
    Store,
} from 'lucide-react';
import { useRef, useState } from 'react';
import MarketplaceController from '@/actions/App/Http/Controllers/Admin/MarketplaceController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import {
    DataCell,
    DataTable,
    DataTableRow,
    ListCard,
    NameCell,
} from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { moduleIcon } from '@/components/module-icon';
import { Page, PageHeader } from '@/components/page';
import { TitleIcon } from '@/components/section-card';
import TextLink from '@/components/text-link';
import { Switch } from '@/components/ui/switch';
import { languageName } from '@/lib/language';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/marketplace';

export type Module = {
    name: string;
    title: string;
    icon: string | null;
    description: string;
    adds: string[];
    on: boolean;
    /** False for a module that the code of the site turns on. */
    switchable: boolean;
    /** What shows its blocks, as the server names it: "page /about", "proposed version of page /about", "header", "footer in it" or "site/hero/block.json". */
    usages: string[];
    /** Its entries in the menu. None for a module that is off. */
    screens: { title: string; href: string }[];
    /** What is deleted when it is turned off, and what stays. */
    turning_off: string | null;
};

export default function Marketplace({ modules }: { modules: Module[] }) {
    const on = modules.filter((module) => module.on);
    const off = modules.filter((module) => !module.on);
    const [name, setName] = useState((on[0] ?? off[0])?.name);
    const chosen = modules.find((module) => module.name === name);
    const card = useRef<HTMLElement>(null);
    // What the dialog asks for. The answer changes the module before the dialog has faded out.
    const [asked, setAsked] = useState<Module | null>(null);
    const [open, setOpen] = useState(false);

    const table = {
        chosen: name,
        onChoose: (module: Module) => {
            setName(module.name);

            // On a phone it is under the lists.
            if (card.current!.getBoundingClientRect().top > innerHeight - 100) {
                card.current!.scrollIntoView();
            }
        },
        onSwitch: (module: Module) => {
            setName(module.name);
            setAsked(module);
            setOpen(true);
        },
    };

    return (
        <>
            <Head title="Marketplace" />

            <Page>
                <PageHeader
                    title="Marketplace"
                    description="What this site can do besides its pages. Everything here comes with Narvi: turning something on downloads nothing."
                />

                {!chosen ? (
                    <EmptyState icon={Store} title="No modules">
                        This site has none to turn on.
                    </EmptyState>
                ) : (
                    <div className="flex flex-wrap items-start gap-6">
                        <div className="min-w-0 flex-[999_1_35rem] space-y-6">
                            <ListCard icon={Power} label="On" count={on.length}>
                                {on.length > 0 ? (
                                    <Modules modules={on} {...table} />
                                ) : (
                                    <EmptyState
                                        icon={Store}
                                        title="Nothing is on"
                                    >
                                        The site has its pages and nothing else.
                                    </EmptyState>
                                )}
                            </ListCard>
                            <ListCard
                                icon={PowerOff}
                                label="Off"
                                count={off.length}
                            >
                                {off.length > 0 ? (
                                    <Modules modules={off} {...table} />
                                ) : (
                                    <EmptyState
                                        icon={CircleCheck}
                                        title="Nothing is off"
                                    >
                                        All that comes with Narvi is on this
                                        site.
                                    </EmptyState>
                                )}
                            </ListCard>
                        </div>
                        <section
                            ref={card}
                            aria-label="The chosen module"
                            className="min-w-0 flex-[1_1_22rem] scroll-mt-20 rounded-lg border bg-card text-sm/5 shadow-card"
                        >
                            <Details key={chosen.name} module={chosen} />
                        </section>
                    </div>
                )}
            </Page>

            {asked && (
                <ConfirmDialog
                    open={open}
                    onOpenChange={setOpen}
                    title={
                        asked.on
                            ? `Turn off “${asked.title}”?`
                            : `Turn on “${asked.title}”?`
                    }
                    description={
                        asked.on
                            ? `What it adds is gone from the site and from the panel at once. ${asked.turning_off ?? 'Its data stays, and is there again when you turn it back on.'}`
                            : 'What it adds is on the site and in the panel at once. You can turn it off again.'
                    }
                    confirmLabel={asked.on ? 'Turn off' : 'Turn on'}
                    tone={asked.on ? 'danger' : 'default'}
                    form={MarketplaceController.update.form(asked.name)}
                    data={{ on: !asked.on }}
                >
                    {asked.usages.length > 0 && (
                        <div className="space-y-2 text-sm/6">
                            <p>
                                Visitors no longer see its blocks here, drafts
                                included. A public page can then be changed only
                                without them.
                            </p>
                            <ul className="flex max-h-60 flex-wrap gap-x-4 gap-y-1 overflow-y-auto">
                                {asked.usages.map((usage) => (
                                    <li key={usage} className="wrap-anywhere">
                                        {place(usage)}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </ConfirmDialog>
            )}
        </>
    );
}

function Modules({
    modules,
    chosen,
    onChoose,
    onSwitch,
}: {
    modules: Module[];
    chosen: string | undefined;
    onChoose: (module: Module) => void;
    onSwitch: (module: Module) => void;
}) {
    const screens = modules.some((module) => module.screens.length > 0);

    return (
        <DataTable
            className="[&_tbody_:is(td,th)]:py-3 [&_tbody_:is(td,th)]:align-top [&_th>div]:items-start"
            columns={[
                { title: 'Module', width: screens ? '60%' : undefined },
                ...(screens
                    ? [
                          {
                              title: 'Go to',
                              width: '29%',
                              className: 'max-sm:hidden',
                          },
                      ]
                    : []),
                { title: 'On', width: '11%', numeric: true },
            ]}
        >
            {modules.map((module) => {
                const { name, title, description } = module;
                const Icon = moduleIcon(module.icon);

                return (
                    <DataTableRow key={name}>
                        <NameCell
                            picture={
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                    <Icon
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                            }
                            title={
                                <button
                                    type="button"
                                    aria-pressed={name === chosen}
                                    onClick={() => onChoose(module)}
                                    className="group inline-flex items-center gap-2 text-left font-semibold"
                                >
                                    <span className="border-b-2 border-transparent group-aria-pressed:border-primary">
                                        {title}
                                    </span>
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="size-4 shrink-0 text-muted-foreground group-aria-pressed:text-highlight"
                                    />
                                </button>
                            }
                            meta={
                                <>
                                    <p className="max-w-[64ch] text-pretty">
                                        {description}
                                    </p>
                                    {!module.switchable && (
                                        <p className="mt-1">
                                            The code of this site turns it on.
                                        </p>
                                    )}
                                    {module.screens.length > 0 && (
                                        <Screens
                                            module={module}
                                            className="mt-2 text-sm/5 sm:hidden"
                                        />
                                    )}
                                </>
                            }
                        />
                        {screens && (
                            <DataCell className="max-sm:hidden">
                                <Screens module={module} />
                            </DataCell>
                        )}
                        <DataCell numeric>
                            {module.switchable && (
                                <Switch
                                    checked={module.on}
                                    aria-label={title}
                                    onCheckedChange={() => onSwitch(module)}
                                />
                            )}
                        </DataCell>
                    </DataTableRow>
                );
            })}
        </DataTable>
    );
}

const Screens = ({
    module: { screens },
    className,
}: {
    module: Module;
    className?: string;
}) => (
    <ul className={cn('flex flex-wrap gap-x-4 gap-y-1', className)}>
        {screens.map(({ title, href }) => (
            <li key={href}>
                <TextLink href={href}>{title}</TextLink>
            </li>
        ))}
    </ul>
);

/** How many of the places that use a module are there at once. */
const SHOWN = 6;

function Details({ module }: { module: Module }) {
    const [all, setAll] = useState(false);
    const more = module.usages.length - SHOWN;

    return (
        <>
            <h2 className="flex items-start gap-2 border-b px-6 py-3 text-base/6 font-semibold">
                <TitleIcon icon={moduleIcon(module.icon)} />
                {module.title}
            </h2>
            {module.adds.length > 0 && (
                <div className="space-y-3 px-6 pt-4 pb-5">
                    <h3 className="text-xs/4 font-medium text-muted-foreground">
                        What it adds
                    </h3>
                    <ul className="space-y-3">
                        {module.adds.map((item) => (
                            <li key={item} className="flex gap-2.5">
                                <Plus
                                    aria-hidden="true"
                                    className="mt-0.5 size-3.5 shrink-0 text-muted-foreground"
                                />
                                <span className="text-pretty">{item}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {/* The server looks only for those of a module that can be turned off now. */}
            {module.on && module.switchable && (
                <div className="space-y-3 border-t px-6 pt-4 pb-5">
                    <h3 className="text-xs/4 font-medium text-muted-foreground">
                        Where the site uses it
                    </h3>
                    {module.usages.length > 0 ? (
                        <ul className="flex flex-wrap gap-x-4 gap-y-1">
                            {module.usages
                                .slice(0, all ? undefined : SHOWN)
                                .map((usage) => (
                                    <li key={usage} className="wrap-anywhere">
                                        {place(usage)}
                                    </li>
                                ))}
                            {more > 0 && !all && (
                                <li>
                                    <button
                                        type="button"
                                        onClick={() => setAll(true)}
                                        className="rounded-sm text-muted-foreground underline underline-offset-4 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    >
                                        and {more} more
                                    </button>
                                </li>
                            )}
                        </ul>
                    ) : (
                        <p className="text-pretty text-muted-foreground">
                            No page holds a block of it. Turning it off changes
                            nothing that visitors see on a page.
                        </p>
                    )}
                </div>
            )}
        </>
    );
}

const proposed = 'proposed version of page ';

const place = (owner: string) => {
    if (owner.startsWith('page ')) {
        return owner.slice('page '.length);
    }

    if (owner.startsWith(proposed)) {
        return `${owner.slice(proposed.length)}, the proposed version`;
    }

    if (owner.endsWith('/block.json')) {
        return `Block ${owner.slice(0, -'/block.json'.length)}`;
    }

    const [part, language] = owner.split(' in ');
    const title = part === 'header' ? 'Header' : 'Footer';

    return language ? `${title} in ${languageName(language)}` : title;
};

Marketplace.layout = {
    breadcrumbs: [
        {
            title: 'Marketplace',
            href: index(),
        },
    ],
};
