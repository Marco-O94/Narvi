import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronDown,
    ExternalLink,
    Eye,
    EyeOff,
    History as HistoryIcon,
    ListTree,
    Moon,
    PanelLeft,
    Redo2,
    Sun,
    Undo2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode, Ref } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { DeviceSwitch } from '@/components/blocks/preview';
import { AskAgent } from '@/components/builder/agent';
import type { StoredPage } from '@/components/builder/save';
import { Steps } from '@/components/builder/steps';
import type { Step as StepType } from '@/components/builder/use-builder';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DetailSheet } from '@/components/detail-sheet';
import { History } from '@/components/history';
import type { HistoryEntry } from '@/components/history';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ResolvedAppearance } from '@/hooks/use-appearance';
import { index } from '@/routes/admin/pages';

export function TopBar({
    page,
    title,
    path,
    isDirty,
    isBusy,
    isPanelOpen,
    isNavigatorOpen,
    width,
    look,
    history,
    revision,
    past,
    future,
    checks,
    violations,
    onViolations,
    saveButton,
    previewButton,
    onPanel,
    onNavigator,
    onPage,
    onWidth,
    onLook,
    onPreview,
    onStep,
    onSave,
    onPublish,
    onRevision,
}: {
    page: StoredPage | null;
    title: string;
    path: string;
    isDirty: boolean;
    isBusy: boolean;
    isPanelOpen: boolean;
    isNavigatorOpen: boolean;
    width: number;
    /** The colours in which the site is shown. */
    look: ResolvedAppearance;
    history: HistoryEntry[];
    revision: number | undefined;
    past: StepType[];
    future: StepType[];
    checks: ReactNode;
    /** How many things stop the page from being published. */
    violations: number;
    /** Show what they are. */
    onViolations: () => void;
    saveButton: Ref<HTMLButtonElement>;
    previewButton: Ref<HTMLButtonElement>;
    onPanel: () => void;
    onNavigator: () => void;
    /** Open the settings of the page. */
    onPage: () => void;
    onWidth: (width: number) => void;
    onLook: () => void;
    onPreview: () => void;
    /** Undo when it is less than zero, and redo. */
    onStep: (by: number) => void;
    onSave: () => void;
    onPublish: () => void;
    onRevision: (revision: number) => void;
}) {
    const [showsHistory, setShowsHistory] = useState(false);
    const other = look === 'light' ? 'dark' : 'light';

    return (
        // Not a <header>: the page on the canvas has its own.
        <section
            aria-label="Builder"
            className="flex min-h-14 shrink-0 flex-wrap items-center gap-x-2 gap-y-1 border-b bg-card px-3 py-1.5"
        >
            <div className="flex min-w-0 flex-1 items-center gap-2 max-md:basis-full">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        <span className="max-lg:sr-only">Pages</span>
                    </Link>
                </Button>
                <Button
                    variant={isPanelOpen ? 'secondary' : 'ghost'}
                    size="sm"
                    aria-label="Panel"
                    title="Panel"
                    aria-pressed={isPanelOpen}
                    onClick={onPanel}
                >
                    <PanelLeft aria-hidden="true" />
                </Button>
                <Button
                    variant={isNavigatorOpen ? 'secondary' : 'ghost'}
                    size="sm"
                    aria-label="Navigator"
                    title="Navigator"
                    aria-pressed={isNavigatorOpen}
                    onClick={onNavigator}
                >
                    <ListTree aria-hidden="true" />
                </Button>
                <button
                    type="button"
                    title="Settings of the page"
                    onClick={onPage}
                    className="min-w-0 rounded-md px-1.5 py-0.5 text-left outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 max-sm:flex-1"
                >
                    <h1 className="max-w-56 truncate text-sm/5 font-semibold">
                        {title || 'New page'}
                    </h1>
                    <span className="block max-w-56 truncate text-xs/4 text-muted-foreground">
                        {path}
                    </span>
                </button>
                <Status
                    page={page}
                    revision={revision}
                    onRevision={onRevision}
                />
                {isDirty && (
                    <span className="text-xs text-warning">
                        Unsaved<span className="max-xl:sr-only"> changes</span>
                    </span>
                )}
            </div>

            <div className="flex items-center gap-1 max-md:hidden">
                <DeviceSwitch width={width} onChange={onWidth} />
                <Button
                    variant="ghost"
                    size="sm"
                    className="px-2 max-lg:hidden"
                    aria-label={`Show the site in its ${other} colours`}
                    title={`Show the site in its ${other} colours`}
                    onClick={onLook}
                >
                    {look === 'light' ? (
                        <Sun aria-hidden="true" />
                    ) : (
                        <Moon aria-hidden="true" />
                    )}
                </Button>
            </div>

            <div className="flex flex-1 items-center justify-end gap-1">
                <Step
                    label="Undo"
                    step={past.at(-1)}
                    onClick={() => onStep(-1)}
                >
                    <Undo2 aria-hidden="true" />
                </Step>
                <Step
                    label="Redo"
                    step={future.at(-1)}
                    onClick={() => onStep(1)}
                >
                    <Redo2 aria-hidden="true" />
                </Step>
                <Steps past={past} future={future} onStep={onStep} />
                {page && revision !== undefined && (
                    <DetailSheet
                        open={showsHistory}
                        onOpenChange={setShowsHistory}
                        title="History"
                        description="What was saved before, to go back to it."
                        trigger={
                            <Button
                                variant="ghost"
                                size="sm"
                                className="max-lg:px-2"
                            >
                                <HistoryIcon aria-hidden="true" />
                                <span className="max-lg:sr-only">History</span>
                            </Button>
                        }
                    >
                        <History
                            entries={history}
                            revision={revision}
                            restore={(restore) =>
                                PageController.restore([page.id, restore])
                            }
                        />
                    </DetailSheet>
                )}
                {checks}
                {page && <AskAgent page={page} revision={revision} />}
                <Button
                    ref={previewButton}
                    variant="ghost"
                    size="sm"
                    className="px-2"
                    aria-label="Preview"
                    title="Preview"
                    onClick={onPreview}
                >
                    <Eye aria-hidden="true" />
                </Button>
                <Button
                    ref={saveButton}
                    size="sm"
                    variant={page?.published ? 'default' : 'outline'}
                    disabled={isBusy}
                    onClick={onSave}
                >
                    {page?.published ? 'Save' : 'Save draft'}
                </Button>
                {!page?.published && (
                    <>
                        <Button
                            size="sm"
                            disabled={isBusy}
                            // It can be pressed, to say why it does not publish.
                            aria-disabled={isBusy || violations > 0}
                            className="aria-disabled:pointer-events-auto"
                            aria-describedby="publish-hint"
                            title={
                                violations > 0
                                    ? `${violations} to fix first`
                                    : undefined
                            }
                            onClick={violations > 0 ? onViolations : onPublish}
                        >
                            Publish
                        </Button>
                        <span id="publish-hint" className="sr-only">
                            {violations > 0
                                ? `${violations} to fix first. Press it to see them.`
                                : 'Saves the page, and visitors see it at once.'}
                        </span>
                    </>
                )}
            </div>
        </section>
    );
}

const Step = ({
    label,
    step,
    onClick,
    children,
}: {
    label: string;
    step: StepType | undefined;
    onClick: () => void;
    children: ReactNode;
}) => (
    <Button
        variant="ghost"
        size="sm"
        className="px-2 aria-disabled:opacity-40"
        aria-label={step ? `${label}: ${step.label}` : label}
        title={step ? `${label}: ${step.label}` : label}
        // Not disabled: after the last step the button would lose the focus.
        aria-disabled={!step}
        onClick={() => step && onClick()}
    >
        {children}
    </Button>
);

const Revision = ({ revision }: { revision: number | undefined }) =>
    revision !== undefined && (
        <span className="max-2xl:hidden">, revision {revision}</span>
    );

/** Whether visitors see the page, and what follows from it. */
function Status({
    page,
    revision,
    onRevision,
}: {
    page: StoredPage | null;
    revision: number | undefined;
    onRevision: (revision: number) => void;
}) {
    const [asking, setAsking] = useState(false);

    if (!page?.published) {
        return (
            <StatusBadge tone="neutral">
                Draft
                <Revision revision={revision} />
            </StatusBadge>
        );
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger className="group flex items-center gap-1 rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
                    <StatusBadge tone="positive">
                        Published
                        <Revision revision={revision} />
                    </StatusBadge>
                    <ChevronDown
                        aria-hidden="true"
                        className="size-3.5 text-muted-foreground"
                    />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuItem asChild>
                        <a href={page.path} target="_blank" rel="noreferrer">
                            <ExternalLink aria-hidden="true" />
                            View the public page (new tab)
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => setAsking(true)}>
                        <EyeOff aria-hidden="true" />
                        Unpublish
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <ConfirmDialog
                open={asking}
                onOpenChange={setAsking}
                title={`Unpublish “${page.title}”?`}
                description={`Visitors who open ${page.path} get “not found”. The page stays here as a draft, and you can publish it again.`}
                confirmLabel="Unpublish page"
                tone="default"
                data={revision === undefined ? {} : { revision }}
                form={{
                    ...PageController.unpublish.form(page.id),
                    onSuccess: ({ flash }) => {
                        if (typeof flash.revision === 'number') {
                            onRevision(flash.revision);
                        }
                    },
                }}
            />
        </>
    );
}
