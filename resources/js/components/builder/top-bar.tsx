import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ExternalLink,
    Eye,
    GitCompare,
    History as HistoryIcon,
    Keyboard,
    ListTree,
    Moon,
    PanelLeft,
    Redo2,
    Sun,
    Undo2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode, Ref } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { humanise } from '@/components/blocks/schema';
import { AskAgent } from '@/components/builder/agent';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import type { SitePart, StoredPage } from '@/components/builder/save';
import { useRoot } from '@/components/builder/root';
import { DeviceSegments } from '@/components/builder/segments';
import { Shortcuts } from '@/components/builder/shortcuts';
import { Steps } from '@/components/builder/steps';
import type { Step as StepType } from '@/components/builder/use-builder';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DetailSheet } from '@/components/detail-sheet';
import { ReloadButton, reloadHint } from '@/components/reload-button';
import { History } from '@/components/history';
import type { HistoryList } from '@/components/history';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import type { ResolvedAppearance } from '@/hooks/use-appearance';
import { languageName } from '@/lib/language';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { index } from '@/routes/admin/pages';
import { show as proposal } from '@/routes/admin/pages/proposal';
import { edit as editSite } from '@/routes/admin/site';

/** A button that is only an icon is a square, larger on a phone. */
const icon = 'md:has-[>svg]:px-2';

/** As wide for a short title as for a long one, or the status after it would move. */
const name = 'max-w-56 min-w-0 flex-1 xl:mr-1.5 xl:ml-1';

export function TopBar({
    page,
    part,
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
    /** The header or the footer of the site, instead of a page. */
    part: SitePart | undefined;
    title: string;
    path: string;
    isDirty: boolean;
    isBusy: boolean;
    isPanelOpen: boolean;
    isNavigatorOpen: boolean;
    width: number;
    /** The colours in which the site is shown. */
    look: ResolvedAppearance;
    history: HistoryList | null;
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
    const isDraft = !part && !page?.published;
    const unsaved = isDirty && (
        <span className="mr-1.5 text-warning">
            Unsaved<span className="sr-only"> changes</span>
        </span>
    );

    return (
        // Every button keeps its place in all the states of a page: what comes and goes is a word under the title, a button after
        // the status, or one of the two that save, which share a room of one size. Not a <header>: the page on the canvas has its own.
        <section
            aria-label="Builder"
            data-side="top"
            className="relative z-30 flex min-h-14 shrink-0 flex-wrap items-center gap-x-2 gap-y-1 border-b bg-card px-3 py-1.5 xl:gap-x-4"
        >
            <div className="flex min-w-0 flex-1 items-center gap-1 max-lg:basis-full">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={part ? editSite() : index()}>
                        <ArrowLeft aria-hidden="true" />
                        <span className="max-xl:sr-only">
                            {part ? 'Site' : 'Pages'}
                        </span>
                    </Link>
                </Button>
                <Button
                    variant={isPanelOpen ? 'secondary' : 'ghost'}
                    size="sm"
                    className={icon}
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
                    className={icon}
                    aria-label="Navigator"
                    title="Navigator"
                    aria-pressed={isNavigatorOpen}
                    onClick={onNavigator}
                >
                    <ListTree aria-hidden="true" />
                </Button>
                {part ? (
                    <div className={cn(name, 'px-1.5 py-0.5')}>
                        <h1 className="truncate text-sm/5 font-semibold">
                            {humanise(part.name)}
                        </h1>
                        <span className="block truncate text-xs/4 text-muted-foreground">
                            {unsaved}
                            {part.language
                                ? `On every page in ${languageName(part.language)}`
                                : 'On every page'}
                        </span>
                    </div>
                ) : (
                    <button
                        type="button"
                        title="Settings of the page"
                        onClick={onPage}
                        className={cn(
                            name,
                            'rounded-sm px-1.5 py-0.5 text-left transition-colors duration-140 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50',
                        )}
                    >
                        <h1 className="truncate text-sm/5 font-semibold">
                            {title || 'New page'}
                        </h1>
                        <span className="block truncate text-xs/4 text-muted-foreground">
                            {unsaved}
                            {path}
                        </span>
                    </button>
                )}
                {part ? (
                    <PartStatus revision={revision} />
                ) : (
                    <Status
                        page={page}
                        revision={revision}
                        onRevision={onRevision}
                    />
                )}
                {page?.proposed && (
                    <Button
                        variant="outline"
                        size="sm"
                        title="Proposed version"
                        asChild
                    >
                        <Link href={proposal(page.id)}>
                            <GitCompare aria-hidden="true" />
                            {/* With the words on a smaller screen no room is left for the title of the page. */}
                            <span className="max-[106rem]:sr-only">
                                Proposed version
                            </span>
                        </Link>
                    </Button>
                )}
            </div>

            <div className="flex items-center gap-1 max-md:hidden">
                <DeviceSegments width={width} onWidth={onWidth} />
                <Button
                    variant="ghost"
                    size="sm"
                    className={icon}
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

            <div className="flex flex-1 items-center justify-end gap-1 max-md:flex-wrap max-md:gap-0">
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
                <Divider />
                <DetailSheet
                    open={showsHistory}
                    onOpenChange={setShowsHistory}
                    title="History"
                    description={
                        part
                            ? 'What was saved before of the site. Going back brings back all its settings: also the name, the theme and the rest.'
                            : 'What was saved before, to go back to it.'
                    }
                    trigger={
                        <Button
                            variant="ghost"
                            size="sm"
                            title="History"
                            className="aria-expanded:bg-accent max-[90rem]:has-[>svg]:px-2"
                        >
                            <HistoryIcon aria-hidden="true" />
                            <span className="max-[90rem]:sr-only">History</span>
                        </Button>
                    }
                >
                    <History
                        list={history}
                        keepsAddress
                        // A new page has none, and no entries.
                        revision={revision ?? 0}
                        restore={(restore) =>
                            page
                                ? PageController.restore([page.id, restore])
                                : SiteController.restore(restore)
                        }
                    />
                </DetailSheet>
                {checks}
                <AskAgent page={page} revision={revision} />
                <Button
                    ref={previewButton}
                    variant="ghost"
                    size="sm"
                    className={icon}
                    aria-label="Preview"
                    title="Preview"
                    onClick={onPreview}
                >
                    <Eye aria-hidden="true" />
                </Button>
                <Shortcuts
                    trigger={
                        <Button
                            variant="ghost"
                            size="sm"
                            className={cn(icon, 'max-md:hidden')}
                            aria-label="Keyboard shortcuts"
                            title="Keyboard shortcuts (?)"
                        >
                            <Keyboard aria-hidden="true" />
                        </Button>
                    }
                />
                <Divider />
                <div
                    className={cn(
                        'flex gap-2 *:grow max-md:gap-1',
                        // What the two of a draft take, with their icons where there is room for them.
                        !part && 'min-w-43 max-[26rem]:min-w-32 xl:min-w-56',
                        isDraft && '*:max-xl:[&>svg]:hidden',
                    )}
                >
                    <Button
                        ref={saveButton}
                        size="sm"
                        className="max-[24rem]:[&>svg]:hidden"
                        variant={isDraft ? 'outline' : 'default'}
                        disabled={isBusy}
                        {...(part && {
                            'aria-describedby': 'publish-hint',
                            title:
                                violations > 0
                                    ? `${violations} to fix first`
                                    : 'Visitors see it at once, on every page',
                        })}
                        onClick={onSave}
                    >
                        {/* One child, or the gap of the icon would be between the words too. */}
                        <span>
                            Save
                            {(part || isDraft) && (
                                <span className="max-[26rem]:sr-only">
                                    {part ? ' and publish' : ' draft'}
                                </span>
                            )}
                        </span>
                    </Button>
                    {isDraft && (
                        <Button
                            size="sm"
                            disabled={isBusy}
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
                    )}
                </div>
                {(part || isDraft) && (
                    <span id="publish-hint" className="sr-only">
                        {violations > 0
                            ? `${violations} to fix first. Press it to see them.`
                            : part
                              ? 'Visitors see it at once, on every page.'
                              : 'Saves the page, and visitors see it at once.'}
                    </span>
                )}
            </div>
        </section>
    );
}

/** Between the groups of buttons. */
const Divider = () => (
    <span
        aria-hidden="true"
        className="mx-1.5 h-5 w-px shrink-0 bg-border max-xl:mx-0.5 max-lg:hidden"
    />
);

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
        className={cn(icon, 'aria-disabled:opacity-40')}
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

/** What saving the header or the footer does. */
const PartStatus = ({ revision }: { revision: number | undefined }) => {
    const root = useRoot();

    return (
        <Popover
            trigger={
                <button
                    type="button"
                    title={`Status of the ${root}`}
                    className="flex shrink-0 rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <StatusBadge state="done">
                        <span>
                            Live
                            <Revision revision={revision} />
                        </span>
                    </StatusBadge>
                </button>
            }
        >
            <PopoverTitle>Live, revision {revision}</PopoverTitle>
            <p>
                Every page shows this {root}, but for those with a blank layout.
                It has no draft: what you save, visitors see at once.
            </p>
            <p className="text-muted-foreground">
                The revision counts the changes of all the settings of the site,
                and History keeps the state before each.
            </p>
            <div className="pt-1">
                <Button variant="outline" size="sm" asChild>
                    <a href={home.url()} target="_blank" rel="noreferrer">
                        <ExternalLink aria-hidden="true" />
                        View the site (new tab)
                    </a>
                </Button>
            </div>
        </Popover>
    );
};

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
    const [isOpen, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const asksNext = useRef(false);
    const state = page?.published ? 'Published' : 'Draft';

    return (
        <>
            <Popover
                open={isOpen}
                onOpenChange={setOpen}
                // Not before: when the question closes, the focus goes back to where it was.
                onCloseAutoFocus={() => {
                    setAsking(asksNext.current);
                    asksNext.current = false;
                }}
                trigger={
                    <button
                        type="button"
                        title="Status of the page"
                        className="flex shrink-0 rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        <StatusBadge state={page?.published ? 'done' : 'draft'}>
                            <span>
                                {state}
                                <Revision revision={revision} />
                            </span>
                        </StatusBadge>
                    </button>
                }
            >
                <PopoverTitle>
                    {state}
                    {revision !== undefined && `, revision ${revision}`}
                </PopoverTitle>
                <p>
                    {!page
                        ? 'It is not saved yet. Once it is, only people of the panel see it until you publish.'
                        : page.published
                          ? `Anyone can see it at ${page.path}. What you save shows there at once.`
                          : `Only people of the panel see it. ${page.path} answers “not found” until you publish.`}
                </p>
                <p className="text-muted-foreground">
                    Each save and each publication adds one to the revision, and
                    History keeps the state before it.
                </p>
                {page?.published && (
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={page.path}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink aria-hidden="true" />
                                View it (new tab)
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                asksNext.current = true;
                                setOpen(false);
                            }}
                        >
                            Unpublish
                        </Button>
                    </div>
                )}
            </Popover>
            {page && (
                <ConfirmDialog
                    open={asking}
                    onOpenChange={setAsking}
                    title={`Unpublish “${page.title}”?`}
                    description={`Visitors who open ${page.path} get “not found”. The page stays here as a draft, and you can publish it again.`}
                    confirmLabel="Unpublish page"
                    tone="default"
                    data={revision === undefined ? {} : { revision }}
                    conflictHint={reloadHint}
                    conflictAction={<ReloadButton />}
                    form={{
                        ...PageController.unpublish.form(page.id),
                        onSuccess: ({ flash }) => {
                            if (typeof flash.revision === 'number') {
                                onRevision(flash.revision);
                            }
                        },
                    }}
                />
            )}
        </>
    );
}
