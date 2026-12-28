import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ChevronDown,
    ExternalLink,
    Eye,
    GitCompare,
    History as HistoryIcon,
    Keyboard,
    ListTree,
    Moon,
    PanelLeft,
    Redo2,
    Save,
    Sun,
    Undo2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode, Ref } from 'react';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { AskAgent } from '@/components/builder/agent';
import { IconButton } from '@/components/icon-button';
import { Popover, PopoverTitle } from '@/components/builder/popover';
import type { SitePart, StoredPage } from '@/components/builder/save';
import { nameOfRoot } from '@/components/builder/root';
import { languageInText } from '@/components/builder/in-words';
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
import { t, tx } from '@/lib/t';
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
    isLookFixed,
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
    /** The header or the footer of the site, or a template of pages, instead of a page. */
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
    /** The page has the same for every visitor. */
    isLookFixed: boolean;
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
    const template = part?.template;
    const isDraft = !part && !page?.published;
    const undone = past.at(-1);
    const redone = future.at(-1);
    const unsaved = isDirty && (
        <span className="mr-1.5 text-warning">
            {tx('Unsaved<rest> changes</rest>', {
                rest: (words) => <span className="sr-only">{words}</span>,
            })}
        </span>
    );

    return (
        // Every button keeps its place in all the states of a page: what comes and goes is a word under the title, a button after
        // the status, or one of the two that save, which share a room of one size. Not a <header>: the page on the canvas has its own.
        <section
            aria-label={t('Builder')}
            data-side="top"
            className="relative z-30 flex min-h-14 shrink-0 flex-wrap items-center gap-x-2 gap-y-1 border-b bg-card px-3 py-1.5 xl:gap-x-4"
        >
            <div className="flex min-w-0 flex-1 items-center gap-1 max-lg:basis-full">
                <Button variant="ghost" size="sm" asChild>
                    <Link
                        href={
                            template?.back.href ?? (part ? editSite() : index())
                        }
                    >
                        <ArrowLeft aria-hidden="true" />
                        <span className="max-xl:sr-only">
                            {template?.back.title ?? t(part ? 'Site' : 'Pages')}
                        </span>
                    </Link>
                </Button>
                <IconButton
                    variant={isPanelOpen ? 'secondary' : 'ghost'}
                    size="sm"
                    className={icon}
                    label={t('Panel')}
                    aria-pressed={isPanelOpen}
                    onClick={onPanel}
                >
                    <PanelLeft aria-hidden="true" />
                </IconButton>
                <IconButton
                    variant={isNavigatorOpen ? 'secondary' : 'ghost'}
                    size="sm"
                    className={icon}
                    label={t('Navigator')}
                    aria-pressed={isNavigatorOpen}
                    onClick={onNavigator}
                >
                    <ListTree aria-hidden="true" />
                </IconButton>
                {part ? (
                    <div className={cn(name, 'px-1.5 py-0.5')}>
                        <h1 className="truncate text-sm/5 font-semibold">
                            {part.name === 'template'
                                ? template?.title
                                : nameOfRoot(part.name)}
                        </h1>
                        <span className="block truncate text-xs/4 text-muted-foreground">
                            {unsaved}
                            {template
                                ? t('Around every page that uses it')
                                : part.language
                                  ? t('On every page in :language', {
                                        language: languageInText(part.language),
                                    })
                                  : t('On every page')}
                        </span>
                    </div>
                ) : (
                    <button
                        type="button"
                        title={t('Settings of the page')}
                        onClick={onPage}
                        className={cn(
                            name,
                            'rounded-sm px-1.5 py-0.5 text-left transition-colors duration-140 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50',
                        )}
                    >
                        <h1 className="truncate text-sm/5 font-semibold">
                            {title || t('New page')}
                        </h1>
                        <span className="block truncate text-xs/4 text-muted-foreground">
                            {unsaved}
                            {path}
                        </span>
                    </button>
                )}
                {part ? (
                    <PartStatus name={part.name} />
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
                        title={t('Review proposed version')}
                        asChild
                    >
                        <Link href={proposal(page.id)}>
                            <GitCompare aria-hidden="true" />
                            {/* With the words on a smaller screen no room is left for the title of the page. */}
                            <span className="max-[106rem]:sr-only">
                                {t('Review proposed version')}
                            </span>
                        </Link>
                    </Button>
                )}
            </div>

            <div className="flex items-center gap-1 max-md:hidden">
                <DeviceSegments width={width} onWidth={onWidth} />
                <IconButton
                    size="sm"
                    className={icon}
                    label={t(
                        look === 'light'
                            ? 'Show the site in its dark colours'
                            : 'Show the site in its light colours',
                    )}
                    tip={
                        isLookFixed
                            ? t('The page always has these colours.')
                            : undefined
                    }
                    aria-disabled={isLookFixed || undefined}
                    onClick={() => !isLookFixed && onLook()}
                >
                    {look === 'light' ? (
                        <Sun aria-hidden="true" />
                    ) : (
                        <Moon aria-hidden="true" />
                    )}
                </IconButton>
            </div>

            <div className="flex flex-1 items-center justify-end gap-1 max-md:flex-wrap max-md:gap-0">
                <Step
                    label={
                        undone
                            ? t('Undo: :change', { change: undone.label })
                            : t('Undo')
                    }
                    isOff={!undone}
                    onClick={() => onStep(-1)}
                >
                    <Undo2 aria-hidden="true" />
                </Step>
                <Step
                    label={
                        redone
                            ? t('Redo: :change', { change: redone.label })
                            : t('Redo')
                    }
                    isOff={!redone}
                    onClick={() => onStep(1)}
                >
                    <Redo2 aria-hidden="true" />
                </Step>
                <Steps past={past} future={future} onStep={onStep} />
                <Divider />
                <DetailSheet
                    open={showsHistory}
                    onOpenChange={setShowsHistory}
                    title={t('History')}
                    description={
                        part &&
                        t(
                            template
                                ? 'Restore brings back all the settings of the site, not only the template.'
                                : part.name === 'header'
                                  ? 'Restore brings back all the settings of the site, not only the header.'
                                  : 'Restore brings back all the settings of the site, not only the footer.',
                        )
                    }
                    trigger={
                        <Button
                            variant="ghost"
                            size="sm"
                            title={t('History')}
                            className="aria-expanded:bg-accent max-[90rem]:has-[>svg]:px-2"
                        >
                            <HistoryIcon aria-hidden="true" />
                            <span className="max-[90rem]:sr-only">
                                {t('History')}
                            </span>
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
                <AskAgent page={page} template={template} />
                <IconButton
                    ref={previewButton}
                    variant="ghost"
                    size="sm"
                    className={icon}
                    label={t('Preview')}
                    onClick={onPreview}
                >
                    <Eye aria-hidden="true" />
                </IconButton>
                <Shortcuts
                    trigger={
                        <IconButton
                            size="sm"
                            className={cn(icon, 'max-md:hidden')}
                            label={t('Keyboard shortcuts')}
                            tip={t('Keyboard shortcuts (?)')}
                        >
                            <Keyboard aria-hidden="true" />
                        </IconButton>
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
                                    ? t(':count to fix first', {
                                          count: violations,
                                      })
                                    : t(
                                          template
                                              ? 'Visitors see it at once, on every page that uses it'
                                              : 'Visitors see it at once, on every page',
                                      ),
                        })}
                        onClick={onSave}
                    >
                        {/* Here and not by the first word, which Button would not know in another language. */}
                        <Save aria-hidden="true" />
                        {/* One child, or the gap of the icon would be between the words too. */}
                        <span>
                            {part || isDraft
                                ? tx(
                                      part
                                          ? 'Save<rest> and publish</rest>'
                                          : 'Save<rest> draft</rest>',
                                      {
                                          rest: (words) => (
                                              <span className="max-[26rem]:sr-only">
                                                  {words}
                                              </span>
                                          ),
                                      },
                                  )
                                : t('Save')}
                        </span>
                    </Button>
                    {isDraft && (
                        <Button
                            size="sm"
                            disabled={isBusy}
                            aria-describedby="publish-hint"
                            title={
                                violations > 0
                                    ? t(':count to fix first', {
                                          count: violations,
                                      })
                                    : undefined
                            }
                            onClick={violations > 0 ? onViolations : onPublish}
                        >
                            {t('Publish')}
                        </Button>
                    )}
                </div>
                {(part || isDraft) && (
                    <span id="publish-hint" className="sr-only">
                        {violations > 0
                            ? t(':count to fix first. Press it to see them.', {
                                  count: violations,
                              })
                            : part
                              ? t(
                                    template
                                        ? 'Visitors see it at once, on every page that uses it.'
                                        : 'Visitors see it at once, on every page.',
                                )
                              : t(
                                    'Saves the page, and visitors see it at once.',
                                )}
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
    isOff,
    onClick,
    children,
}: {
    label: string;
    isOff: boolean;
    onClick: () => void;
    children: ReactNode;
}) => (
    <IconButton
        size="sm"
        className={cn(icon, 'aria-disabled:opacity-40')}
        label={label}
        // Not disabled: after the last step the button would lose the focus.
        aria-disabled={isOff}
        onClick={() => !isOff && onClick()}
    >
        {children}
    </IconButton>
);

/** It opens what the state means and what can be done about it. */
const statusButton =
    'flex shrink-0 items-center gap-1 rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';
const Opens = () => (
    <ChevronDown
        aria-hidden="true"
        className="size-3.5 text-muted-foreground"
    />
);

/** What saving a part of the site does. */
const PartStatus = ({ name }: Pick<SitePart, 'name'>) => (
    <Popover
        trigger={
            <button
                type="button"
                title={t(
                    name === 'header'
                        ? 'Status of the header'
                        : name === 'footer'
                          ? 'Status of the footer'
                          : 'Status of the template',
                )}
                className={statusButton}
            >
                <StatusBadge state="done">{t('Live', {}, 'site')}</StatusBadge>
                <Opens />
            </button>
        }
    >
        <PopoverTitle>{t('Live', {}, 'site')}</PopoverTitle>
        <p>
            {t(
                'It has no draft: visitors see what you save at once. Pages with a blank layout do not show it.',
            )}
        </p>
        <div className="pt-1">
            <Button variant="outline" size="sm" asChild>
                <a href={home.url()} target="_blank" rel="noreferrer">
                    <ExternalLink aria-hidden="true" />
                    {t('View the site (new tab)')}
                </a>
            </Button>
        </div>
    </Popover>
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
    const [isOpen, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const asksNext = useRef(false);
    const state = t(page?.published ? 'Published' : 'Draft');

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
                        title={t('Status of the page')}
                        className={statusButton}
                    >
                        <StatusBadge state={page?.published ? 'done' : 'draft'}>
                            {state}
                        </StatusBadge>
                        <Opens />
                    </button>
                }
            >
                <PopoverTitle>{state}</PopoverTitle>
                <p>
                    {!page
                        ? t(
                              'It is not saved yet. After that, only people of the panel see it until you publish.',
                          )
                        : page.published
                          ? t(
                                'Anyone can see it at :path. What you save shows there at once.',
                                { path: page.path },
                            )
                          : t(
                                'Only people of the panel see it until you publish.',
                            )}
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
                                {t('View it (new tab)')}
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
                            {t('Unpublish')}
                        </Button>
                    </div>
                )}
            </Popover>
            {page && (
                <ConfirmDialog
                    open={asking}
                    onOpenChange={setAsking}
                    title={t('Unpublish “:title”?', { title: page.title })}
                    description={t(
                        'Visitors who open :path get “not found”. The page stays here as a draft, and you can publish it again.',
                        { path: page.path },
                    )}
                    confirmLabel={t('Unpublish page')}
                    tone="default"
                    data={revision === undefined ? {} : { revision }}
                    conflictHint={t(reloadHint)}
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
