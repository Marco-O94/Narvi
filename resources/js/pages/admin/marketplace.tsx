import { Head } from '@inertiajs/react';
import { ChevronRight, Power, PowerOff, Store } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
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
import { inSentence } from '@/components/site/languages';
import TextLink from '@/components/text-link';
import { Switch } from '@/components/ui/switch';

import { t } from '@/lib/t';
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
    /** What shows its blocks, as the server names it: "page /about", "proposed version of page /about", "header", "footer in it", "template articles/article" or "site/hero/block.json". */
    usages: string[];
    /** Its entries in the menu. None for a module that is off. */
    screens: { title: string; href: string }[];
    /** What is deleted when it is turned off, what stays, and what to know meanwhile. Null when all its data stays. */
    turning_off: {
        deleted: string[];
        stays: string[];
        notes: string[];
    } | null;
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
            <Head title={t('Marketplace')} />

            <Page>
                <PageHeader
                    title={t('Marketplace')}
                    description={t(
                        'Modules that add to what this site can do.',
                    )}
                />

                {!chosen ? (
                    <EmptyState icon={Store} title={t('No modules')}>
                        {t('This site has none to turn on.')}
                    </EmptyState>
                ) : (
                    <div className="flex flex-wrap items-start gap-6">
                        <div className="min-w-0 flex-[999_1_35rem] space-y-6">
                            {on.length > 0 && (
                                <ListCard
                                    heading
                                    icon={Power}
                                    label={t('On', {}, 'modules')}
                                >
                                    <Modules modules={on} {...table} />
                                </ListCard>
                            )}
                            {off.length > 0 && (
                                <ListCard
                                    heading
                                    icon={PowerOff}
                                    label={t('Off', {}, 'modules')}
                                >
                                    <Modules modules={off} {...table} />
                                </ListCard>
                            )}
                        </div>
                        <section
                            ref={card}
                            aria-label={t('The chosen module')}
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
                    title={t(
                        asked.on ? 'Turn off “:title”?' : 'Turn on “:title”?',
                        { title: t(asked.title) },
                    )}
                    description={
                        asked.on
                            ? [
                                  t(
                                      'What it adds is gone from the site and from the panel at once.',
                                  ),
                                  !asked.turning_off &&
                                      t(
                                          'Its data stays, and is there again when you turn it back on.',
                                      ),
                              ]
                                  .filter(Boolean)
                                  .join(' ')
                            : t(
                                  'What it adds is on the site and in the panel at once. You can turn it off again.',
                              )
                    }
                    confirmLabel={t(asked.on ? 'Turn off' : 'Turn on')}
                    tone={asked.on ? 'danger' : 'default'}
                    form={MarketplaceController.update.form(asked.name)}
                    data={{ on: !asked.on }}
                >
                    {(asked.turning_off || asked.usages.length > 0) && (
                        <div
                            // It scrolls, so the keyboard has to reach it.
                            tabIndex={0}
                            role="group"
                            aria-label={t('What changes')}
                            // The rest of the dialog takes the height that is left out, so that its buttons stay in sight.
                            className="-mx-2 max-h-[max(10rem,calc(100svh-20rem))] space-y-4 overflow-y-auto rounded-md px-2 py-1 text-sm/5 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 sm:max-h-[max(10rem,calc(100svh-16rem))]"
                        >
                            {asked.turning_off && (
                                <>
                                    <Items
                                        title={t('Deleted for good')}
                                        items={asked.turning_off.deleted}
                                        className="text-danger"
                                    />
                                    <Items
                                        title={t('Stays')}
                                        items={asked.turning_off.stays}
                                    >
                                        <p className="text-muted-foreground">
                                            {t(
                                                'It is there again when you turn it back on.',
                                            )}
                                        </p>
                                    </Items>
                                    <Items
                                        title={t('While it is off')}
                                        items={asked.turning_off.notes}
                                    />
                                </>
                            )}
                            {asked.usages.length > 0 && (
                                <div className="space-y-2">
                                    <p>
                                        {t(
                                            'Visitors no longer see its blocks here, drafts included. A public page can then be changed only without them.',
                                        )}
                                    </p>
                                    <ul className="flex flex-wrap gap-x-4 gap-y-1">
                                        {asked.usages.map((usage) => (
                                            <li
                                                key={usage}
                                                className="wrap-anywhere"
                                            >
                                                {place(usage)}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>
                    )}
                </ConfirmDialog>
            )}
        </>
    );
}

/** One list of what turning a module off does. */
function Items({
    title,
    items,
    className,
    children,
}: {
    title: string;
    items: string[];
    className?: string;
    children?: ReactNode;
}) {
    return (
        items.length > 0 && (
            <div className="space-y-1">
                <h3 className={cn('font-semibold', className)}>{title}</h3>
                {children}
                <ul className="list-disc space-y-1 pl-5">
                    {items.map((item) => (
                        <li key={item}>{t(item)}</li>
                    ))}
                </ul>
            </div>
        )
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
                { title: t('Module'), width: screens ? '60%' : undefined },
                ...(screens
                    ? [
                          {
                              title: t('Go to'),
                              width: '29%',
                              className: 'max-sm:hidden',
                          },
                      ]
                    : []),
                { title: t('On'), width: '11%', numeric: true },
            ]}
        >
            {modules.map((module) => {
                const { name } = module;
                const title = t(module.title);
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
                                        {t(module.description)}
                                    </p>
                                    {!module.switchable && (
                                        <p className="mt-1">
                                            {t(
                                                'The code of this site turns it on.',
                                            )}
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
                <TextLink href={href}>{t(title)}</TextLink>
            </li>
        ))}
    </ul>
);

/** How many items of a list are there at once. */
const SHOWN = 6;

function Capped({
    items,
    className,
    children: show,
}: {
    items: string[];
    className: string;
    children: (item: string) => ReactNode;
}) {
    const [all, setAll] = useState(false);
    const more = items.length - SHOWN;
    // One more takes no more room than the button.
    const isWhole = all || more <= 1;

    return (
        <ul tabIndex={-1} className={cn('outline-none', className)}>
            {items.slice(0, isWhole ? undefined : SHOWN).map((item) => (
                <li key={item} className="text-pretty wrap-anywhere">
                    {show(item)}
                </li>
            ))}
            {!isWhole && (
                <li className="list-none">
                    <button
                        type="button"
                        onClick={({ currentTarget }) => {
                            // This button goes away, and the focus would go with it.
                            currentTarget.closest('ul')!.focus();
                            setAll(true);
                        }}
                        className="rounded-sm text-muted-foreground underline underline-offset-4 outline-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        {t('and :count more', { count: more })}
                    </button>
                </li>
            )}
        </ul>
    );
}

const Details = ({ module }: { module: Module }) => (
    <>
        <h2 className="flex items-start gap-2 border-b px-6 py-3 text-base/6 font-semibold">
            <TitleIcon icon={moduleIcon(module.icon)} />
            {t(module.title)}
        </h2>
        {module.adds.length > 0 && (
            <div className="space-y-3 px-6 pt-4 pb-5">
                <h3 className="text-xs/4 font-medium text-muted-foreground">
                    {t('What it adds')}
                </h3>
                <Capped
                    items={module.adds}
                    className="list-disc space-y-2 pl-5"
                >
                    {(item) => t(item)}
                </Capped>
            </div>
        )}
        {/* The server looks only for those of a module that can be turned off now. */}
        {module.on && module.switchable && (
            <div className="space-y-3 border-t px-6 pt-4 pb-5">
                <h3 className="text-xs/4 font-medium text-muted-foreground">
                    {t('Where the site uses it')}
                </h3>
                {module.usages.length > 0 ? (
                    <Capped
                        items={module.usages}
                        className="flex flex-wrap gap-x-4 gap-y-1"
                    >
                        {place}
                    </Capped>
                ) : (
                    <p className="text-muted-foreground">
                        {t('No page uses its blocks.')}
                    </p>
                )}
            </div>
        )}
    </>
);

const proposed = 'proposed version of page ';

const place = (owner: string) => {
    if (owner.startsWith('page ')) {
        return owner.slice('page '.length);
    }

    if (owner.startsWith(proposed)) {
        return t(':path, the proposed version', {
            path: owner.slice(proposed.length),
        });
    }

    if (owner.endsWith('/block.json')) {
        return t('Block :type', {
            type: owner.slice(0, -'/block.json'.length),
        });
    }

    if (owner.startsWith('template ')) {
        return t('Template :name', { name: owner.slice('template '.length) });
    }

    const [part, language] = owner.split(' in ');
    const isHeader = part === 'header';

    return language
        ? t(isHeader ? 'Header in :language' : 'Footer in :language', {
              language: inSentence(language),
          })
        : t(isHeader ? 'Header' : 'Footer');
};

Marketplace.layout = () => ({
    breadcrumbs: [
        {
            title: t('Marketplace'),
            href: index(),
        },
    ],
});
