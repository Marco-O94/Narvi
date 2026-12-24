import { Head } from '@inertiajs/react';
import { useState } from 'react';
import MarketplaceController from '@/actions/App/Http/Controllers/Admin/MarketplaceController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { Appear } from '@/components/motion';
import { Page, PageHeader } from '@/components/page';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Switch } from '@/components/ui/switch';
import { index } from '@/routes/admin/marketplace';
import { Store } from 'lucide-react';

export type Module = {
    name: string;
    title: string;
    description: string;
    adds: string[];
    on: boolean;
    /** False for a module that the code of the site turns on. */
    switchable: boolean;
    /** What shows its blocks, as the server names it: "page /about", "proposed version of page /about", "header" or "site/hero/block.json". */
    usages: string[];
};

export default function Marketplace({ modules }: { modules: Module[] }) {
    return (
        <>
            <Head title="Marketplace" />

            <Page>
                <PageHeader
                    title="Marketplace"
                    description="What this site can do besides its pages. Everything here comes with Narvi: turning something on downloads nothing."
                />

                {modules.length === 0 ? (
                    <EmptyState icon={Store} title="No modules">
                        This site has none to turn on.
                    </EmptyState>
                ) : (
                    <div className="grid items-start gap-6 lg:grid-cols-2">
                        {modules.map((module) => (
                            <ModuleCard key={module.name} module={module} />
                        ))}
                    </div>
                )}
            </Page>
        </>
    );
}

function ModuleCard({ module }: { module: Module }) {
    const [open, setOpen] = useState(false);
    const { title, on } = module;
    // What the dialog asks for. The answer changes the module before the dialog has faded out.
    const [{ turnOn, usages }, setAsked] = useState({
        turnOn: !on,
        usages: module.usages,
    });

    return (
        <SectionCard
            title={title}
            description={module.description}
            action={
                <div className="flex items-center gap-3">
                    <Appear key={String(on)}>
                        <StatusBadge tone={on ? 'positive' : 'neutral'}>
                            {on ? 'On' : 'Off'}
                        </StatusBadge>
                    </Appear>
                    {module.switchable && (
                        <Switch
                            checked={on}
                            aria-label={title}
                            onCheckedChange={(wanted) => {
                                setAsked({
                                    turnOn: wanted,
                                    usages: module.usages,
                                });
                                setOpen(true);
                            }}
                        />
                    )}
                </div>
            }
        >
            {module.adds.length > 0 && (
                <>
                    <h3 className="text-sm/6 font-medium">What it adds</h3>
                    <ul className="mt-1 list-disc space-y-1 pl-5 text-sm/6 text-muted-foreground">
                        {module.adds.map((item) => (
                            <li key={item}>{item}</li>
                        ))}
                    </ul>
                </>
            )}
            {!module.switchable && (
                <p className="mt-3 text-sm/6 text-muted-foreground">
                    The code of this site turns it on.
                </p>
            )}

            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title={turnOn ? `Turn on “${title}”?` : `Turn off “${title}”?`}
                description={
                    turnOn
                        ? 'What it adds is on the site and in the panel at once. You can turn it off again.'
                        : 'What it adds is gone from the site and from the panel at once. Its data stays, and is there again when you turn it back on.'
                }
                confirmLabel={turnOn ? 'Turn on' : 'Turn off'}
                tone={turnOn ? 'default' : 'danger'}
                form={MarketplaceController.update.form(module.name)}
                data={{ on: turnOn }}
            >
                {!turnOn && usages.length > 0 && (
                    <div className="space-y-2 text-sm/6">
                        <p>
                            These use its blocks or its data, drafts included.
                            Visitors no longer see those blocks, and a public
                            page can then be changed only without them.
                        </p>
                        <ul className="max-h-60 list-disc overflow-y-auto pl-5">
                            {usages.map((usage) => (
                                <li key={usage} className="wrap-anywhere">
                                    {place(usage)}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </ConfirmDialog>
        </SectionCard>
    );
}

const place = (owner: string) => {
    if (owner.startsWith('page ')) {
        return `Page ${owner.slice('page '.length)}`;
    }

    if (owner.startsWith('proposed ')) {
        return `The ${owner}`;
    }

    return owner.endsWith('/block.json')
        ? `Block ${owner.slice(0, -'/block.json'.length)}`
        : `The ${owner} of the site`;
};

Marketplace.layout = {
    breadcrumbs: [
        {
            title: 'Marketplace',
            href: index(),
        },
    ],
};
