import { router, usePage } from '@inertiajs/react';
import { FileText, Plus, Settings2, X } from 'lucide-react';
import {
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { flushSync } from 'react-dom';
import { toast } from 'sonner';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { ImageDialog } from '@/components/blocks/image-input';
import { ActionTargetsContext } from '@/components/blocks/action-input';
import { AnchorsContext } from '@/components/blocks/link-input';
import { usePreviewWidth } from '@/components/blocks/preview';
import type { Order } from '@/components/blocks/field';
import type { Props } from '@/components/blocks/schema';
import { schemaAt, valueAt, withValue } from '@/components/blocks/schema';
import {
    accepts,
    errorsByBlock,
    locate,
    trail,
    typeOf,
    walk,
    inSlot,
    replace,
} from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import { AddTab } from '@/components/builder/add-tab';
import { Announcer } from '@/components/builder/announcer';
import { BlockMenu } from '@/components/builder/block-menu';
import type { BlockActions } from '@/components/builder/block-menu';
import { Canvas } from '@/components/builder/canvas';
import type { CanvasFrame } from '@/components/builder/canvas';
import { Checks } from '@/components/builder/checks';
import { Crumbs } from '@/components/builder/crumbs';
import {
    arrange,
    changedPath,
    hasColumns,
    imagePaths,
    losesContent,
    losesSection,
    moveTo,
    nameOf,
    place,
    positionOf,
    setProps,
    spotFor,
    startBlock,
    targetsOf,
} from '@/components/builder/document';
import type { PageDocument, Spot } from '@/components/builder/document';
import { beginDrag } from '@/components/builder/drag/drag';
import type { DragSource } from '@/components/builder/drag/drag';
import { Ghost } from '@/components/builder/drag/ghost';
import { EditTab, partOfProp } from '@/components/builder/edit-tab';
import type { EditPart } from '@/components/builder/edit-tab';
import {
    blockAt,
    createElements,
    shownOf,
} from '@/components/builder/elements';
import { glide } from '@/components/builder/glide';
import type { Scene } from '@/components/builder/glide';
import { IconButton } from '@/components/icon-button';
import { inPanelWords } from '@/components/builder/in-words';
import { keepPlace } from '@/components/builder/keep-place';
import { anywhere, commandOf } from '@/components/builder/keys';
import type { Command } from '@/components/builder/keys';
import { isCalm, settle, watchCalm } from '@/components/builder/motion';
import type { ModulePart } from '@/components/builder/module-parts';
import { MoveTo } from '@/components/builder/move-to';
import { Navigator, rowsOf } from '@/components/builder/navigator';
import type { Problem } from '@/components/builder/navigator';
import { PageTab } from '@/components/builder/page-tab';
import type { SiteDefaults } from '@/components/builder/page-tab';
import type { Point } from '@/components/builder/point-menu';
import { AddSection, PageEnd } from '@/components/builder/presets';
import { PreviewBar } from '@/components/builder/preview-bar';
import { useSave } from '@/components/builder/save';
import type { SitePart, StoredPage } from '@/components/builder/save';
import {
    nameOfRoot,
    onRoot,
    RootContext,
    LanguageContext,
    PageContext,
} from '@/components/builder/root';
import { CONTENT, inSections, isSection } from '@/components/builder/sections';
import { SegmentButton, Segments } from '@/components/builder/segments';
import { Shortcuts } from '@/components/builder/shortcuts';
import { TopBar } from '@/components/builder/top-bar';
import {
    sayGone,
    undoable,
    useActions,
} from '@/components/builder/use-actions';
import { useBuilder } from '@/components/builder/use-builder';
import type { Edit } from '@/components/builder/use-builder';
import { useChecks } from '@/components/builder/use-checks';
import { useWriting } from '@/components/builder/use-writing';
import { ViewMenu } from '@/components/builder/view';
import type { Zoom } from '@/components/builder/view';
import { createWriting } from '@/components/builder/writing';
import { ChangedOutside } from '@/components/changed-outside';
import type { HistoryList } from '@/components/history';
import { Refusal } from '@/components/refusal';
import { SaveErrors } from '@/components/save-errors';
import { useAppearance } from '@/hooks/use-appearance';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { inWords } from '@/lib/error-words';
import { t, tx } from '@/lib/t';
import { cn } from '@/lib/utils';
import { edit as editPart } from '@/routes/admin/site/part';

export type BuilderProps = {
    page:
        | (StoredPage & {
              seo_title: string | null;
              description: string | null;
              share_image: string | null;
              noindex: boolean;
              layout: PageDocument['layout'];
              appearance: PageDocument['appearance'];
              theme?: PageDocument['theme'];
              blocks: BlockInstance[];
          })
        | null;
    /** Instead of a page. */
    part?: SitePart;
    /** What the modules keep about the page. */
    moduleParts?: ModulePart[];
    /** Null for a new page. */
    history: HistoryList | null;
    catalogue: BlockType[];
    /** What is around the blocks, as visitors see it. */
    frame: CanvasFrame;
    /** What a page takes from the site for search engines and shared links. A part of the site needs none. */
    site?: SiteDefaults;
    canEditSite: boolean;
};

type Tab = 'add' | 'edit' | 'page';

/** What is open over the page, or nothing. */
type Open =
    | { what: 'menu'; at: Point }
    | { what: 'sections'; at: Point; index: number }
    | { what: 'moveTo' }
    | { what: 'shortcuts' };

const matches = (query: string) =>
    typeof window !== 'undefined' &&
    // Not in jsdom.
    Boolean(window.matchMedia?.(query).matches);

/** The panel and the navigator lie over the page. */
const isOverPage = () => matches('(max-width: 1023px)');

/** There is room for one of the two. */
const oneSide = '(max-width: 1180px)';

const none = new Set<string>();

/** Whether a refusal is about the page itself, and not about its blocks or its revision. */
const isOfPage = (key: string) =>
    key !== 'revision' && !/^blocks(\/|$)/.test(key);

const isField = (target: EventTarget | null) =>
    target instanceof HTMLElement &&
    (target.isContentEditable || target.matches('input, textarea, select'));

/** The screen that builds a page, the header or the footer of the site, or a template of pages: the page itself in the middle, and what changes it at the left. */
export function Builder({
    page,
    part: sitePart,
    moduleParts = [],
    history,
    catalogue: installed,
    frame,
    site,
    canEditSite,
}: BuilderProps) {
    const catalogue = useMemo(() => inPanelWords(installed), [installed]);
    const template =
        sitePart?.name === 'template' ? sitePart.template : undefined;
    const root =
        !sitePart || sitePart.name === 'template' ? 'page' : sitePart.name;
    const name = nameOfRoot(sitePart?.name ?? 'page');
    const stored: PageDocument = {
        title: page?.title ?? '',
        seo_title: page?.seo_title ?? '',
        path: page?.path ?? '/',
        description: page?.description ?? '',
        share_image: page?.share_image ?? '',
        noindex: page?.noindex ?? false,
        layout: page?.layout ?? 'template',
        appearance: page?.appearance ?? 'auto',
        theme: page?.theme ?? null,
        ...((site?.languages?.length ?? 0) > 1 && {
            language: page?.language ?? site!.languages![0],
            translation_of: page?.versions?.[0]?.path ?? '',
        }),
        blocks: (sitePart ?? page)?.blocks ?? [],
    };
    const builder = useBuilder(
        // As the server stores them, so that the places of its messages are the ones on the screen. A page from before that
        // rule counts as changed: until it is saved, visitors have another one.
        {
            ...stored,
            blocks: inSections(
                stored.blocks,
                catalogue,
                root,
                stored.layout === 'blank',
            ),
        },
        stored,
    );
    const { doc, selected, change, select, jump } = builder;
    const { blocks } = doc;

    // Those of the site have none in their address.
    const partLanguage =
        sitePart?.language ??
        (doc.language === site?.languages?.[0] ? undefined : doc.language);

    const [tab, setTab] = useState<Tab>(page || sitePart ? 'add' : 'page');
    const [part, setPart] = useState<EditPart>('content');
    const [isPanelOpen, setPanelOpen] = useState(() => !isOverPage());
    const [isNavigatorOpen, setNavigatorOpen] = useState(false);
    const [folded, setFolded] = useState(none);
    const [pointed, setPointed] = useState<string | null>(null);
    const [width, setWidth] = usePreviewWidth();
    const [zoom, setZoom] = useState<Zoom>('fit');
    const { resolvedAppearance } = useAppearance();
    const [chosenLook, setLook] = useState(resolvedAppearance);
    const look = doc.appearance === 'auto' ? chosenLook : doc.appearance;
    const { siteTheme } = usePage().props;
    const [isPreview, setPreview] = useState(false);
    // What was dragged last, and whether it still is.
    const [drag, setDrag] = useState({ type: '', isNew: false, isOn: false });
    const [open, setOpen] = useState<Open | null>(null);
    // By the module parts, which save on their own.
    const [dirtyParts, setDirtyParts] = useState<Record<string, boolean>>({});
    const [showsChecks, setShowsChecks] = useState(false);
    // Where the library adds, when that was chosen on the page.
    const [spot, setSpot] = useState<Spot | null>(null);
    const [said, setSaid] = useState({ text: '', count: 0 });
    const [picking, setPicking] = useState<{ id: string; path: string }>();
    // The field to go to, once it is drawn.
    const [goal, setGoal] = useState<string | null>(null);

    const scroller = useRef<HTMLDivElement>(null);
    const stage = useRef<HTMLDivElement>(null);
    const canvasPage = useRef<HTMLDivElement>(null);
    const overlay = useRef<HTMLDivElement>(null);
    const measure = useRef(() => {});
    const [refs] = useState({
        scroller,
        stage,
        page: canvasPage,
        overlay,
        measure,
    });
    const ghost = useRef<HTMLDivElement>(null);
    const panel = useRef<HTMLElement>(null);
    const tree = useRef<HTMLUListElement>(null);
    const saveButton = useRef<HTMLButtonElement>(null);
    const previewButton = useRef<HTMLButtonElement>(null);
    const leaveButton = useRef<HTMLButtonElement>(null);
    // Where the keys were used last: the focus goes back there.
    const usesTree = useRef(false);
    const [elements] = useState(createElements);
    const [writing] = useState(createWriting);
    const isWriting = useSyncExternalStore(
        writing.subscribe,
        () => writing.current() !== null,
    );

    // For the functions of the canvas, which stay the same while the page changes.
    const latest = useRef(doc);
    const onLeave = useRef(() => {});
    useLayoutEffect(() => {
        latest.current = doc;
        onLeave.current = focusCanvas;
    });

    const parts = JSON.stringify(moduleParts);
    const pageId = page?.id ?? template?.example ?? undefined;
    const pageContext = useMemo(() => ({ id: pageId, parts }), [pageId, parts]);

    const checks = useChecks(doc, sitePart?.name, catalogue, {
        id: page?.id,
        saved: builder.saved,
        parts,
    });
    const saving = useSave({
        page,
        part: sitePart,
        doc,
        onSaved: builder.markSaved,
        // The Publish button goes away with the focus.
        onPublished: () => saveButton.current?.focus(),
        onRefused: (errors) => {
            checks.report(blocks, errors);

            // Something of the page itself is wrong, and not of its blocks.
            if (!sitePart && Object.keys(errors).some(isOfPage)) {
                openTab('page');
            }
        },
    });
    /** There is no draft of a part of the site: like the server, it saves nothing while something is left to fix. */
    const save = () => {
        if (
            sitePart &&
            checks.blocks === blocks &&
            checks.violations.length > 0
        ) {
            // Checks opens under its button, in the bar that the preview hides: the bar must be in its place first.
            if (isPreview) {
                showPreview(false);
                settle();
            }

            setShowsChecks(true);
        } else {
            saving.save();
        }
    };
    // Not for the sections that a page got when it opened: nothing that anybody did is lost.
    const losesWork =
        Object.values(dirtyParts).includes(true) ||
        (builder.dirty && builder.past.length + builder.future.length > 0);
    const leaveDialog = useUnsavedChanges(losesWork);

    const errors = errorsByBlock(
        checks.blocks,
        Object.fromEntries(
            checks.violations.map(({ path, message }) => [
                `blocks${path}`,
                message,
            ]),
        ),
    );

    const scene = (): Scene => ({
        scroller: scroller.current!,
        stage: stage.current!,
        page: canvasPage.current!,
        overlay: overlay.current,
        tree: tree.current,
        elements,
        measure: () => measure.current(),
    });

    /** Change what is around the page or how it is looked at, and stay where it was. "isEcho": the page itself looks different. */
    const rearrange = (change: () => void, isEcho = false) =>
        glide(
            scene(),
            () =>
                keepPlace(
                    scroller.current!,
                    canvasPage.current!,
                    elements.of(selected ?? '')[0],
                    () => {
                        flushSync(change);
                        measure.current();
                    },
                ),
            { isEcho },
        );

    /** One of the two gives way when there is no room for both. */
    const showSides = (panel: boolean, navigator: boolean) =>
        rearrange(() => {
            setPanelOpen(panel);
            setNavigatorOpen(navigator);
        });

    const openTab = (tab: Tab) => {
        setTab(tab);
        setSpot(null);
        const navigator = isNavigatorOpen && !matches(oneSide);

        if (!isPanelOpen || navigator !== isNavigatorOpen) {
            showSides(true, navigator);
        }
    };

    const toggleNavigator = () =>
        showSides(isPanelOpen && !matches(oneSide), !isNavigatorOpen);

    useEffect(watchCalm, []);

    useEffect(() => {
        const media = window.matchMedia?.(oneSide);
        const onChange = () => {
            if (media.matches && isNavigatorOpen) {
                setPanelOpen(false);
            }
        };
        media?.addEventListener('change', onChange);

        return () => media?.removeEventListener('change', onChange);
    }, [isNavigatorOpen]);

    const say = (text: string) =>
        setSaid(({ count }) => ({ text, count: count + 1 }));

    const choose = (id: string | null) => {
        select(id);

        if (id !== null) {
            setTab('edit');
            setSpot(null);
        }
    };

    /** Bring a block into sight, out of the tab, the slide or the answer that hides it. */
    const reveal = (id: string) => {
        const [element] = elements.of(id);

        if (!element) {
            return;
        }

        // The canvas takes other clicks for a selection.
        scroller.current?.setAttribute('data-revealing', '');

        for (
            let around: Element | null | undefined =
                element.closest('[role=tabpanel]');
            around;
            around = around.parentElement?.closest('[role=tabpanel]')
        ) {
            const label = around.getAttribute('aria-labelledby');

            if (around.hasAttribute('hidden') && label) {
                flushSync(() => document.getElementById(label)?.click());
            }
        }

        scroller.current?.removeAttribute('data-revealing');

        element.scrollIntoView({
            block: 'nearest',
            inline: 'nearest',
            behavior: isCalm() ? 'auto' : 'smooth',
        });
    };

    /** For the keys of the selected block. What was pressed in the library goes away with its tab. */
    const focusCanvas = () => scroller.current?.focus({ preventScroll: true });

    /** After a menu, a dialog or a change that takes away what had the focus. */
    const focusKeys = () => {
        const row =
            usesTree.current &&
            tree.current?.querySelector<HTMLElement>(
                '[data-row][tabindex="0"]',
            );

        if (row) {
            row.focus({ preventScroll: true });
        } else {
            focusCanvas();
        }
    };

    const step = (by: number) => {
        writing.close();
        setSpot(null);
        const label =
            by < 0 ? builder.past.at(by)?.label : builder.future.at(-by)?.label;
        glide(scene(), () => flushSync(() => jump(by)));

        if (label) {
            say(
                t(by < 0 ? 'Undone: :change' : 'Redone: :change', {
                    change: label,
                }),
            );
        }
    };

    const actions = useActions({
        builder,
        catalogue,
        root,
        scene,
        say,
        // The message stays while the page changes.
        onUndo: () => keys.current.step(-1),
        onReveal: reveal,
    });
    const located = selected === null ? undefined : locate(blocks, selected);
    const block = located?.block;
    const titleOf = (block: BlockInstance) =>
        typeOf(catalogue, block.type)?.title ?? block.type;

    const insert = (block: BlockInstance, spot: Spot, label: string) => {
        actions.insert(block, spot, label);
        setTab('edit');
        setPart('content');
        setSpot(null);

        // It would cover what was just added.
        if (isOverPage() && isPanelOpen) {
            showSides(false, isNavigatorOpen);
        }

        focusCanvas();
    };

    const removeBlock = () => {
        actions.remove();
        focusKeys();
    };

    // The button of a message takes back the last change, so it goes with the next one.
    const undoing = useRef(doc);
    useEffect(() => {
        if (undoing.current !== doc) {
            undoing.current = doc;
            toast
                .getToasts()
                .filter((shown) => 'action' in shown && shown.action)
                .forEach(({ id }) => toast.dismiss(id));
        }
    }, [doc]);

    const sayLost = () =>
        undoable(t('Tab removed, with what it showed'), () =>
            keys.current.step(-1),
        );
    const onLost = useRef(sayLost);

    /** An item of a list in the settings of a block was added, removed or moved. */
    const arrangeList = (
        block: BlockInstance,
        props: Props,
        list: { name: string; order: Order },
    ) => {
        const edit = (blocks: BlockInstance[]) =>
            arrange(blocks, block.id, list, props, catalogue);
        const after = locate(edit(blocks), block.id)!.block;
        change(t('Change :title', { title: titleOf(block) }), (doc) => ({
            ...doc,
            blocks: edit(doc.blocks),
        }));

        if (losesContent(block, after)) {
            // Once the page has changed: a change takes the messages of the ones before it away.
            queueMicrotask(sayLost);
        }
    };

    const { tools, finish } = useWriting({
        catalogue,
        elements,
        writing,
        latest,
        change,
        onLeave,
        onLost,
    });

    const showPreview = (on: boolean) => {
        finish(false);
        setOpen(null);
        rearrange(() => setPreview(on));
        (on ? leaveButton : previewButton).current?.focus();
    };

    const fold = (id: string) =>
        glide(scene(), () =>
            flushSync(() =>
                setFolded((folded) => {
                    const next = new Set(folded);

                    if (!next.delete(id)) {
                        next.add(id);
                    }

                    return next;
                }),
            ),
        );
    /** So that the row of a block shows. */
    const unfoldTo = (id: string, blocks: BlockInstance[]) =>
        setFolded((folded) => {
            const path = trail(blocks, id).slice(0, -1);

            return path.some(({ id }) => folded.has(id))
                ? folded.difference(new Set(path.map(({ id }) => id)))
                : folded;
        });

    const grab = (event: PointerEvent, source: DragSource) =>
        beginDrag(event, source, {
            stage: {
                ...scene(),
                overlay: overlay.current!,
                ghost: ghost.current!,
            },
            read: () => latest.current.blocks,
            catalogue,
            root,
            onClick: () => add(typeOf(catalogue, source.type)!),
            onStart: () => {
                finish(false);
                setDrag({
                    type: source.type,
                    isNew: source.id === undefined,
                    isOn: true,
                });
            },
            onDrop: (spot, isInTree) => {
                const type = typeOf(catalogue, source.type);

                if (source.id === undefined) {
                    const block = startBlock(type!, catalogue);

                    if (isInTree) {
                        setTimeout(() => reveal(block.id), 300);
                    }

                    change(
                        t('Add :title', { title: type!.title }),
                        (doc) => ({
                            ...doc,
                            blocks: place(
                                doc.blocks,
                                block,
                                spot,
                                catalogue,
                                root,
                                doc.layout === 'blank',
                            ),
                        }),
                        { select: block.id },
                    );
                    setTab('edit');
                    setPart('content');
                    focusCanvas();

                    return block.id;
                }

                const { id } = source;
                const { blocks, layout } = latest.current;
                const moved = moveTo(
                    blocks,
                    id,
                    spot,
                    catalogue,
                    root,
                    layout === 'blank',
                );
                change(
                    t('Move :title', { title: type?.title ?? source.type }),
                    (doc) => ({ ...doc, blocks: moved }),
                    { select: id },
                );
                setTab('edit');
                say(
                    t('Moved: :place', {
                        place: positionOf(moved, id, catalogue, root),
                    }),
                );

                if (losesSection(blocks, moved)) {
                    // Once the page has changed, as for a tab that is lost.
                    queueMicrotask(() =>
                        sayGone(type?.title ?? source.type, () =>
                            keys.current.step(-1),
                        ),
                    );
                }

                if (isInTree) {
                    unfoldTo(id, moved);
                    // Once the blocks are where they go.
                    setTimeout(() => reveal(id), 300);
                }

                return id;
            },
            onRefused: (why) => toast.info(`${why}.`),
            onEnd: () => setDrag((drag) => ({ ...drag, isOn: false })),
        });

    /** Write in the first text of the block, or go to its settings. */
    const enter = () => {
        const text =
            selected !== null &&
            shownOf(
                elements
                    .of(selected)
                    .flatMap((element) => [
                        ...(element.matches('[data-text]') ? [element] : []),
                        ...element.querySelectorAll<HTMLElement>('[data-text]'),
                    ])
                    .filter((text) => blockAt(text) === selected),
            );

        if (text) {
            writing.open(text, selected as string);
        } else {
            openTab('edit');
            setGoal('');
        }
    };

    /** Select with the keys, and say what: nobody hears a frame. */
    const go = (id: string | null) => {
        choose(id);

        if (id !== null) {
            unfoldTo(id, blocks);
            reveal(id);
            say(positionOf(blocks, id, catalogue, root));
        }
    };

    const rows = rowsOf(blocks, isNavigatorOpen ? folded : none, catalogue);
    const walkBy = (by: number) => {
        const at = rows.findIndex(({ id }) => id === selected);
        const next = at === -1 ? (by > 0 ? 0 : rows.length - 1) : at + by;

        if (rows[next]) {
            go(rows[next].id);
        }
    };

    const moveBy = (
        to: keyof NonNullable<typeof actions.moves>,
        label: string,
    ) => {
        const moved = actions.moves?.[to];

        if (moved) {
            actions.moved(moved, label);
            unfoldTo(selected!, moved);
        } else {
            say(t('It cannot go there'));
        }
    };

    const openMenu = () => {
        const row =
            usesTree.current &&
            tree.current?.querySelector('[aria-selected=true]');
        const at = (row || elements.of(selected!)[0])?.getBoundingClientRect();
        const view = scroller.current!.getBoundingClientRect();

        setOpen({
            what: 'menu',
            at: {
                x: Math.max(at?.left ?? 0, 8) + 24,
                y: Math.max(at?.top ?? 0, view.top) + 24,
            },
        });
    };

    const run = (command: Command): void => {
        const commands: Partial<Record<Command, () => void>> = {
            undo: () => step(-1),
            redo: () => step(1),
            shortcuts: () => setOpen({ what: 'shortcuts' }),
            next: () => walkBy(1),
            previous: () => walkBy(-1),
            paste: actions.paste,
            ...(located &&
                block && {
                    leave: () => go(located.parent?.id ?? null),
                    back: () =>
                        usesTree.current &&
                        isNavigatorOpen &&
                        block.children.length > 0 &&
                        !folded.has(block.id)
                            ? fold(block.id)
                            : located.parent && go(located.parent.id),
                    forth: () =>
                        isNavigatorOpen && folded.has(block.id)
                            ? fold(block.id)
                            : block.children[0] && go(block.children[0].id),
                    up: () => moveBy('up', t('Move up')),
                    down: () => moveBy('down', t('Move down')),
                    into: () => moveBy('into', t('Move into the block above')),
                    out: () => moveBy('out', t('Move out of its parent')),
                    write: enter,
                    duplicate: actions.duplicate,
                    copy: actions.copy,
                    cut: () => {
                        actions.cut();
                        focusKeys();
                    },
                    delete: removeBlock,
                    menu: openMenu,
                }),
        };
        commands[command]?.();
    };

    const onKey = (event: globalThis.KeyboardEvent) => {
        const target = event.target as Element;
        const command = commandOf(event);

        if (event.defaultPrevented || !command || command === 'save') {
            return;
        }

        if (isPreview) {
            if (command === 'leave') {
                event.preventDefault();
                showPreview(false);
            }

            return;
        }

        // What is open over the page has its own keys.
        if (target.closest?.('[role=dialog], [role=menu], [role=listbox]')) {
            return;
        }

        if (isField(target)) {
            if (command === 'leave' && panel.current?.contains(target)) {
                focusCanvas();
            }

            return;
        }

        const isOnBlocks =
            target === document.body ||
            target.closest('[data-canvas], [role=tree]') !== null;

        if (
            (!isOnBlocks && !anywhere.includes(command)) ||
            // It presses the button.
            (command === 'write' && target.closest('button')) ||
            // There is a text of the panel to copy.
            (['copy', 'cut'].includes(command) &&
                getSelection()?.isCollapsed === false)
        ) {
            return;
        }

        event.preventDefault();
        run(command);
    };

    const onSaveKey = (event: globalThis.KeyboardEvent) => {
        if (commandOf(event) === 'save') {
            event.preventDefault();

            const dialog = (event.target as Element).closest?.('[role=dialog]');

            if (dialog) {
                // What is open over the page is saved apart from it, or holds nothing to save. Its button may be outside the form.
                const form =
                    dialog.querySelector<HTMLFormElement>('form[data-save]');
                [...(form?.elements ?? [])]
                    .find(
                        (element): element is HTMLButtonElement =>
                            element instanceof HTMLButtonElement &&
                            element.type === 'submit',
                    )
                    ?.click();

                return;
            }

            // A text that is being written ends first, and the save is of what is left then.
            finish(false);
            keys.current.save();
        }
    };

    const keys = useRef({ onKey, onSaveKey, save, step });
    useLayoutEffect(() => {
        keys.current = { onKey, onSaveKey, save, step };
    });
    useEffect(() => {
        const onKey = (event: globalThis.KeyboardEvent) =>
            keys.current.onKey(event);
        const onSaveKey = (event: globalThis.KeyboardEvent) =>
            keys.current.onSaveKey(event);
        window.addEventListener('keydown', onKey);
        // Before a text that is written on the page, which keeps its keys to itself.
        window.addEventListener('keydown', onSaveKey, true);

        return () => {
            window.removeEventListener('keydown', onKey);
            window.removeEventListener('keydown', onSaveKey, true);
        };
    }, []);

    useEffect(() => {
        if (goal === null) {
            return;
        }

        // A closed item of a list has no fields: then what is around it.
        for (
            let path = goal;
            path !== '';
            path = path.slice(0, path.lastIndexOf('/'))
        ) {
            const field = panel.current
                ?.querySelector(`[data-path="${path}"]`)
                ?.querySelector<HTMLElement>('input, textarea, button');

            if (field) {
                field.focus();
                setGoal(null);

                return;
            }
        }

        panel.current
            ?.querySelector<HTMLElement>(
                '[data-fields] :is(input, textarea, button)',
            )
            ?.focus();

        setGoal(null);
    }, [goal]);

    const openField = (id: string, prop: string) => {
        const type = typeOf(catalogue, locate(blocks, id)?.block.type ?? '');
        choose(id);
        openTab('edit');
        setPart(partOfProp(type, prop.split('/')[0]));
        reveal(id);
        setGoal(prop === '' ? null : `/props/${prop}`);
    };

    const editIt = () => {
        openTab('edit');
        setGoal('');
    };

    const menu: BlockActions = {
        edit: editIt,
        parent: located?.parent && (() => go(located.parent!.id)),
        addSection: () =>
            setOpen((open) =>
                open?.what === 'menu'
                    ? {
                          what: 'sections',
                          at: open.at,
                          index:
                              blocks.indexOf(trail(blocks, selected!)[0]) + 1,
                      }
                    : null,
            ),
        duplicate: actions.duplicate,
        copy: actions.copy,
        cut: actions.cut,
        paste: actions.paste,
        copyStyle: actions.copyStyle,
        pasteStyle: actions.pasteStyle,
        up: actions.moves?.up && (() => moveBy('up', t('Move up'))),
        down: actions.moves?.down && (() => moveBy('down', t('Move down'))),
        into:
            actions.moves?.into &&
            (() => moveBy('into', t('Move into the block above'))),
        out:
            actions.moves?.out &&
            (() => moveBy('out', t('Move out of its parent'))),
        moveTo: () => setOpen({ what: 'moveTo' }),
        separate: actions.separate,
        shortcuts: () => setOpen({ what: 'shortcuts' }),
        remove: actions.remove,
    };

    /** The focus goes to the block that the menu was about, and not to a button that is not there. */
    const giveBack = (event: Event) => {
        event.preventDefault();

        // The menu can end in a field, in a text or in a dialog.
        if (
            document.activeElement === document.body ||
            document.activeElement?.closest('[role=menu], [role=dialog]')
        ) {
            focusKeys();
        }
    };
    const close = (what: Open['what']) =>
        setOpen((open) => (open?.what === what ? null : open));

    const problems = new Map<string, Problem>([
        ...Object.keys(
            errorsByBlock(
                checks.blocks,
                Object.fromEntries(
                    checks.warnings.map(({ path }) => [`blocks${path}`, '']),
                ),
            ),
        ).map((id) => [id, 'warning'] as const),
        ...Object.keys(errors).map((id) => [id, 'error'] as const),
    ]);

    const isContainer =
        block && (typeOf(catalogue, block.type)?.children.length ?? 0) > 0;
    // What a save refused, for as long as it is still so.
    const pageErrors = Object.fromEntries(
        Object.entries({
            ...Object.fromEntries(
                Object.entries(saving.fields).filter(
                    ([key]) => isOfPage(key) && !checks.follows(key),
                ),
            ),
            ...checks.fields,
        }).map(([key, message]) => [key, inWords(message)]),
    );
    const leftOf = (errors: Record<string, string>) =>
        Object.fromEntries(
            Object.entries(errors).filter(
                ([key]) =>
                    key === 'revision' ||
                    (isOfPage(key)
                        ? key in pageErrors
                        : checks.violations.length > 0),
            ),
        );
    const notSaved = leftOf(saving.errors);
    const notPublished = leftOf(saving.refusal);
    // They say already that the builder is behind.
    const isOutdated = 'revision' in { ...notSaved, ...notPublished };
    const held = { query: { revision: saving.revision } };

    // Its block may be gone since.
    const chosen =
        spot?.parentId === undefined || locate(blocks, spot.parentId)
            ? spot
            : null;
    /** Where a click in the library puts a block: where it was chosen, if that takes it. */
    const spotOf = (type: string) => {
        const holder =
            chosen?.parentId !== undefined &&
            locate(blocks, chosen.parentId)?.block;

        return chosen &&
            (!holder ||
                (accepts(typeOf(catalogue, holder.type), type) &&
                    !isSection(type, catalogue)))
            ? chosen
            : spotFor(blocks, selected, type, catalogue, root);
    };

    /** A click in the library. */
    const add = (type: BlockType) =>
        insert(
            startBlock(type, catalogue),
            spotOf(type.type),
            t('Add :title', { title: type.title }),
        );

    const targets = useMemo(
        () => targetsOf(blocks, catalogue, selected ?? ''),
        [blocks, catalogue, selected],
    );

    // The anchors of a header or a footer have the address of whichever page is open.
    const anchors = {
        path: sitePart ? null : doc.path,
        anchors: (sitePart ? [] : walk(blocks)).flatMap(
            ({ props: { anchor } }) =>
                typeof anchor === 'string' && anchor !== '' ? [anchor] : [],
        ),
    };

    const setDoc = (label: string, values: Partial<PageDocument>) => {
        const edit: Edit = (doc) => ({ ...doc, ...values });
        change(label, edit, { key: `page/${Object.keys(values).join()}` });
    };

    return (
        <RootContext value={root}>
            <PageContext value={pageContext}>
                <LanguageContext value={sitePart?.language ?? doc.language}>
                    <AnchorsContext value={anchors}>
                        {leaveDialog}
                        <div
                            data-builder=""
                            // "--edge" goes around the orange lines over the page: they show on its light parts too.
                            className="flex h-svh flex-col overflow-hidden bg-background [--edge:#1a1c22]"
                        >
                            <div className={isPreview ? 'hidden' : 'contents'}>
                                <TopBar
                                    page={page}
                                    part={sitePart}
                                    title={doc.title}
                                    path={doc.path}
                                    isDirty={builder.dirty}
                                    isBusy={saving.isBusy}
                                    isPanelOpen={isPanelOpen}
                                    width={width}
                                    history={history}
                                    revision={saving.revision}
                                    isNavigatorOpen={isNavigatorOpen}
                                    look={look}
                                    isLookFixed={doc.appearance !== 'auto'}
                                    past={builder.past}
                                    future={builder.future}
                                    onStep={step}
                                    violations={
                                        checks.violations.length +
                                        Object.keys(checks.fields).length
                                    }
                                    onViolations={() => setShowsChecks(true)}
                                    saveButton={saveButton}
                                    checks={
                                        <Checks
                                            checks={checks}
                                            refused={Object.values(pageErrors)}
                                            name={name}
                                            isPage={!sitePart}
                                            isPublic={page?.published === true}
                                            catalogue={catalogue}
                                            open={showsChecks}
                                            onOpenChange={setShowsChecks}
                                            onPage={() =>
                                                sitePart
                                                    ? choose(null)
                                                    : openTab('page')
                                            }
                                            onOpen={openField}
                                        />
                                    }
                                    previewButton={previewButton}
                                    onPanel={() =>
                                        showSides(
                                            !isPanelOpen,
                                            isNavigatorOpen &&
                                                !matches(oneSide),
                                        )
                                    }
                                    onNavigator={toggleNavigator}
                                    onPage={() => openTab('page')}
                                    onWidth={(width) =>
                                        rearrange(() => setWidth(width), true)
                                    }
                                    onLook={() =>
                                        rearrange(
                                            () =>
                                                setLook(
                                                    look === 'light'
                                                        ? 'dark'
                                                        : 'light',
                                                ),
                                            true,
                                        )
                                    }
                                    onPreview={() => showPreview(true)}
                                    onSave={save}
                                    onPublish={() =>
                                        saving.publish(builder.dirty)
                                    }
                                    onRevision={saving.setRevision}
                                />
                            </div>

                            <div className="relative flex min-h-0 flex-1">
                                <section
                                    ref={panel}
                                    aria-label={t('Panel')}
                                    data-side="left"
                                    hidden={!isPanelOpen || isPreview}
                                    className={cn(
                                        'relative z-10 flex w-80 max-w-[88vw] shrink-0 flex-col border-r bg-card transition-[translate] duration-180 ease-motion max-lg:absolute max-lg:inset-y-0 max-lg:left-0 max-lg:z-20 max-lg:shadow-raised [&[hidden]]:hidden',
                                        // Over the page, it would be over the place too.
                                        drag.isOn &&
                                            drag.isNew &&
                                            'max-lg:translate-x-[-105%]',
                                    )}
                                >
                                    <div className="flex items-center gap-1 border-b px-4 py-3">
                                        <div className="flex-1">
                                            <Segments label={t('Panel')}>
                                                <SegmentButton
                                                    active={tab === 'add'}
                                                    onClick={() =>
                                                        openTab('add')
                                                    }
                                                >
                                                    <Plus aria-hidden="true" />{' '}
                                                    {t('Add')}
                                                </SegmentButton>
                                                <SegmentButton
                                                    active={tab === 'edit'}
                                                    onClick={() =>
                                                        openTab('edit')
                                                    }
                                                >
                                                    <Settings2 aria-hidden="true" />{' '}
                                                    {t('Edit')}
                                                </SegmentButton>
                                                {!sitePart && (
                                                    <SegmentButton
                                                        active={tab === 'page'}
                                                        onClick={() =>
                                                            openTab('page')
                                                        }
                                                    >
                                                        <FileText aria-hidden="true" />{' '}
                                                        {t('Page')}
                                                    </SegmentButton>
                                                )}
                                            </Segments>
                                        </div>
                                        <IconButton
                                            size="sm"
                                            className="px-2 lg:hidden"
                                            label={t('Close the panel')}
                                            onClick={() =>
                                                showSides(
                                                    false,
                                                    isNavigatorOpen,
                                                )
                                            }
                                        >
                                            <X aria-hidden="true" />
                                        </IconButton>
                                    </div>
                                    <div className="min-h-0 flex-1 overflow-y-auto">
                                        {tab === 'add' && (
                                            <AddTab
                                                catalogue={
                                                    template
                                                        ? catalogue
                                                        : catalogue.filter(
                                                              ({ type }) =>
                                                                  type !==
                                                                  CONTENT,
                                                          )
                                                }
                                                hint={
                                                    chosen
                                                        ? t(
                                                              'Drag, or click to add where you chose :where.',
                                                              {
                                                                  where: onRoot(
                                                                      root,
                                                                  ),
                                                              },
                                                          )
                                                        : block
                                                          ? tx(
                                                                hasColumns(
                                                                    block,
                                                                )
                                                                    ? 'Drag, or click to add in a column of :block.'
                                                                    : isContainer
                                                                      ? 'Drag, or click to add at the end of :block.'
                                                                      : 'Drag, or click to add after :block.',
                                                                {
                                                                    block: (
                                                                        <b>
                                                                            {isContainer
                                                                                ? titleOf(
                                                                                      block,
                                                                                  )
                                                                                : nameOf(
                                                                                      block,
                                                                                      catalogue,
                                                                                  )}
                                                                        </b>
                                                                    ),
                                                                },
                                                            )
                                                          : t(
                                                                'Drag, or click to add at the end.',
                                                            )
                                                }
                                                onAdd={add}
                                                onGrab={(event, type) =>
                                                    grab(event.nativeEvent, {
                                                        type: type.type,
                                                        tile: event.currentTarget,
                                                    })
                                                }
                                            />
                                        )}
                                        {tab === 'edit' &&
                                            (located && block ? (
                                                <ActionTargetsContext
                                                    value={targets}
                                                >
                                                    <EditTab
                                                        block={block}
                                                        parent={located.parent}
                                                        type={typeOf(
                                                            catalogue,
                                                            block.type,
                                                        )}
                                                        errors={
                                                            errors[block.id] ??
                                                            {}
                                                        }
                                                        part={part}
                                                        onPart={setPart}
                                                        onSelect={go}
                                                        onAddInside={() =>
                                                            openTab('add')
                                                        }
                                                        catalogue={catalogue}
                                                        onMenu={(button) =>
                                                            setOpen({
                                                                what: 'menu',
                                                                at: button.getBoundingClientRect(),
                                                            })
                                                        }
                                                        onDuplicate={
                                                            actions.duplicate
                                                        }
                                                        onDelete={removeBlock}
                                                        onSlot={(slot) =>
                                                            change(
                                                                t(
                                                                    'Change :title',
                                                                    {
                                                                        title: titleOf(
                                                                            block,
                                                                        ),
                                                                    },
                                                                ),
                                                                (doc) => ({
                                                                    ...doc,
                                                                    blocks: replace(
                                                                        doc.blocks,
                                                                        inSlot(
                                                                            locate(
                                                                                doc.blocks,
                                                                                block.id,
                                                                            )
                                                                                ?.block ??
                                                                                block,
                                                                            slot,
                                                                        ),
                                                                    ),
                                                                }),
                                                            )
                                                        }
                                                        onChange={(
                                                            props,
                                                            list,
                                                        ) => {
                                                            if (list) {
                                                                arrangeList(
                                                                    block,
                                                                    props,
                                                                    list,
                                                                );

                                                                return;
                                                            }

                                                            const path =
                                                                changedPath(
                                                                    block.props,
                                                                    props,
                                                                );
                                                            change(
                                                                t(
                                                                    'Change :title',
                                                                    {
                                                                        title: titleOf(
                                                                            block,
                                                                        ),
                                                                    },
                                                                ),
                                                                (doc) => ({
                                                                    ...doc,
                                                                    blocks: setProps(
                                                                        doc.blocks,
                                                                        block.id,
                                                                        () =>
                                                                            props,
                                                                    ),
                                                                }),
                                                                {
                                                                    key:
                                                                        path &&
                                                                        `props/${block.id}/${path}`,
                                                                },
                                                            );
                                                        }}
                                                    />
                                                </ActionTargetsContext>
                                            ) : (
                                                <p className="p-4 text-sm/6 text-pretty text-muted-foreground">
                                                    {t(
                                                        root === 'page'
                                                            ? 'On the page, click a block to change it, click again to write in it, and drag it to move it.'
                                                            : root === 'header'
                                                              ? 'In the header, click a block to change it, click again to write in it, and drag it to move it.'
                                                              : 'In the footer, click a block to change it, click again to write in it, and drag it to move it.',
                                                    )}
                                                </p>
                                            ))}
                                        {/* Not taken away with the tab: what is not saved in the parts of the modules would be lost. */}
                                        {!sitePart && (
                                            <div hidden={tab !== 'page'}>
                                                <PageTab
                                                    doc={doc}
                                                    page={page}
                                                    isDirty={builder.dirty}
                                                    errors={pageErrors}
                                                    tokens={
                                                        checks.tokens ??
                                                        siteTheme
                                                    }
                                                    redirect={
                                                        page && saving.moves
                                                            ? {
                                                                  from: page.path,
                                                                  keep: saving.keepRedirect,
                                                                  onKeep: saving.setKeepRedirect,
                                                              }
                                                            : null
                                                    }
                                                    onChange={(values) =>
                                                        setDoc(
                                                            t(
                                                                'Change the page',
                                                            ),
                                                            values,
                                                        )
                                                    }
                                                    onSave={saving.save}
                                                    site={site}
                                                    canEditSite={canEditSite}
                                                    parts={moduleParts}
                                                    onDirtyParts={setDirtyParts}
                                                />
                                            </div>
                                        )}
                                    </div>
                                </section>

                                <div
                                    className="flex min-w-0 flex-1 flex-col"
                                    onFocus={() => {
                                        usesTree.current = false;
                                    }}
                                >
                                    <div className="max-h-[40svh] shrink-0 space-y-2 overflow-auto border-b bg-background p-3 empty:hidden">
                                        <SaveErrors errors={notSaved} />
                                        {notPublished.revision ? (
                                            <SaveErrors
                                                title={t('Not published')}
                                                errors={notPublished}
                                            />
                                        ) : (
                                            <Refusal
                                                title={t('Not published')}
                                                errors={notPublished}
                                            />
                                        )}
                                        {/* A page that was never saved has nobody else who could change it. */}
                                        {(page ?? sitePart) &&
                                            saving.revision !== undefined && (
                                                <ChangedOutside
                                                    what={
                                                        page ? 'page' : 'site'
                                                    }
                                                    url={
                                                        page
                                                            ? PageController.revision.url(
                                                                  page.id,
                                                                  held,
                                                              )
                                                            : SiteController.revision.url(
                                                                  held,
                                                              )
                                                    }
                                                    revision={saving.revision}
                                                    isDirty={losesWork}
                                                    isQuiet={
                                                        saving.isBusy ||
                                                        isOutdated
                                                    }
                                                    // The page must stay where it was measured.
                                                    isPaused={drag.isOn}
                                                />
                                            )}
                                    </div>
                                    <Canvas
                                        refs={refs}
                                        scene={scene}
                                        tools={tools}
                                        name={name}
                                        blocks={blocks}
                                        catalogue={catalogue}
                                        selected={block}
                                        moves={actions.moves}
                                        frame={
                                            doc.layout === 'blank'
                                                ? null
                                                : frame
                                        }
                                        theme={
                                            (checks.tokens ?? siteTheme)?.[look]
                                        }
                                        width={width}
                                        zoom={zoom}
                                        isPreview={isPreview}
                                        isWriting={isWriting}
                                        isDragging={drag.isOn}
                                        pointed={pointed}
                                        onSelect={choose}
                                        onGrab={(event, id) => {
                                            const found = locate(
                                                latest.current.blocks,
                                                id,
                                            );

                                            if (found) {
                                                grab(event, {
                                                    id,
                                                    type: found.block.type,
                                                });
                                            }
                                        }}
                                        onMove={actions.moved}
                                        onEdit={editIt}
                                        onMenu={(at) =>
                                            setOpen({ what: 'menu', at })
                                        }
                                        onAdd={(index, at) =>
                                            setOpen({
                                                what: 'sections',
                                                index,
                                                at,
                                            })
                                        }
                                        onColumns={(id, columns, session) =>
                                            glide(scene(), () =>
                                                flushSync(() =>
                                                    change(
                                                        t('Change the columns'),
                                                        (doc) => ({
                                                            ...doc,
                                                            blocks: setProps(
                                                                doc.blocks,
                                                                id,
                                                                (props) => ({
                                                                    ...props,
                                                                    columns,
                                                                }),
                                                            ),
                                                        }),
                                                        {
                                                            key: `columns/${id}/${session}`,
                                                            at: 0,
                                                        },
                                                    ),
                                                ),
                                            )
                                        }
                                        onAddInside={(id) => {
                                            select(id);
                                            openTab('add');
                                        }}
                                        onImage={(id, order) => {
                                            const found = locate(
                                                blocks,
                                                id,
                                            )?.block;
                                            const schema =
                                                found &&
                                                typeOf(catalogue, found.type)
                                                    ?.props;
                                            const paths = schema
                                                ? imagePaths(
                                                      schema,
                                                      found.props,
                                                  )
                                                : [];
                                            const path =
                                                paths[order] ?? paths[0];

                                            if (path !== undefined) {
                                                setPicking({ id, path });
                                            }
                                        }}
                                        onLocked={(part) => {
                                            select(null);
                                            const isOfTemplate =
                                                part === 'before' ||
                                                part === 'after';
                                            const href = isOfTemplate
                                                ? frame.template?.href
                                                : canEditSite &&
                                                  editPart(part, {
                                                      query: {
                                                          language:
                                                              partLanguage,
                                                      },
                                                  });
                                            toast(
                                                t(
                                                    isOfTemplate
                                                        ? 'The template is shared by every page that uses it'
                                                        : part === 'header'
                                                          ? 'The header is shared by every page'
                                                          : 'The footer is shared by every page',
                                                ),
                                                {
                                                    description: href
                                                        ? undefined
                                                        : t(
                                                              'An administrator can change it.',
                                                          ),
                                                    action: href
                                                        ? {
                                                              label: t(
                                                                  isOfTemplate
                                                                      ? 'Edit the template'
                                                                      : part ===
                                                                          'header'
                                                                        ? 'Edit the header'
                                                                        : 'Edit the footer',
                                                              ),
                                                              onClick: () =>
                                                                  router.visit(
                                                                      href,
                                                                  ),
                                                          }
                                                        : undefined,
                                                },
                                            );
                                        }}
                                        onLink={(address) =>
                                            toast.info(
                                                t(
                                                    'For visitors this leads to :address',
                                                    { address },
                                                ),
                                            )
                                        }
                                        end={
                                            // A header or a footer is mostly one section, and what is under it is not its own: there
                                            // the plus at its end adds another one.
                                            (root === 'page' ||
                                                blocks.length === 0) && (
                                                <PageEnd
                                                    isEmpty={
                                                        blocks.length === 0
                                                    }
                                                    catalogue={catalogue}
                                                    onAdd={(block, title) =>
                                                        insert(
                                                            block,
                                                            {
                                                                parentId:
                                                                    undefined,
                                                                index: blocks.length,
                                                            },
                                                            t('Add :title', {
                                                                title,
                                                            }),
                                                        )
                                                    }
                                                />
                                            )
                                        }
                                        footer={(scale) =>
                                            !isPreview && (
                                                <Crumbs
                                                    name={name}
                                                    blocks={blocks}
                                                    selected={selected}
                                                    catalogue={catalogue}
                                                    onSelect={(id) => {
                                                        go(id);
                                                        focusCanvas();
                                                    }}
                                                >
                                                    <ViewMenu
                                                        scale={scale}
                                                        zoom={zoom}
                                                        onZoom={(zoom) =>
                                                            rearrange(() =>
                                                                setZoom(zoom),
                                                            )
                                                        }
                                                    />
                                                </Crumbs>
                                            )
                                        }
                                    />
                                </div>
                                {isNavigatorOpen && !isPreview && (
                                    <Navigator
                                        ref={tree}
                                        rows={rows}
                                        selected={selected}
                                        problems={problems}
                                        onSelect={go}
                                        onFold={fold}
                                        onPoint={setPointed}
                                        onFocus={() => {
                                            usesTree.current = true;
                                        }}
                                        onGrab={(event, id, row) =>
                                            grab(event, {
                                                id,
                                                row,
                                                type: locate(blocks, id)!.block
                                                    .type,
                                            })
                                        }
                                        onMenu={(id, at) => {
                                            choose(id);
                                            setOpen({ what: 'menu', at });
                                        }}
                                        onClose={() => {
                                            showSides(isPanelOpen, false);
                                            focusCanvas();
                                        }}
                                    />
                                )}
                            </div>

                            <PreviewBar
                                ref={leaveButton}
                                isOn={isPreview}
                                width={width}
                                onWidth={(width) =>
                                    rearrange(() => setWidth(width), true)
                                }
                                onLeave={() => showPreview(false)}
                            />

                            <BlockMenu
                                at={
                                    open?.what === 'menu' && block
                                        ? open.at
                                        : null
                                }
                                title={block ? titleOf(block) : ''}
                                isComposite={
                                    block !== undefined &&
                                    Boolean(typeOf(catalogue, block.type)?.tree)
                                }
                                pastesInside={actions.pastesInside}
                                actions={menu}
                                onClose={() => close('menu')}
                                onCloseAutoFocus={giveBack}
                            />
                            <AddSection
                                at={open?.what === 'sections' ? open.at : null}
                                catalogue={catalogue}
                                onAdd={(block, title) =>
                                    open?.what === 'sections' &&
                                    insert(
                                        block,
                                        {
                                            parentId: undefined,
                                            index: open.index,
                                        },
                                        t('Add :title', { title }),
                                    )
                                }
                                onAll={() => {
                                    if (open?.what === 'sections') {
                                        openTab('add');
                                        setSpot({
                                            parentId: undefined,
                                            index: open.index,
                                        });
                                    }
                                }}
                                onClose={() => close('sections')}
                                onCloseAutoFocus={giveBack}
                            />
                            <MoveTo
                                open={open?.what === 'moveTo'}
                                block={block}
                                blocks={blocks}
                                catalogue={catalogue}
                                onMove={(spot) => {
                                    close('moveTo');
                                    actions.moveIt(spot);
                                }}
                                onClose={() => close('moveTo')}
                                onCloseAutoFocus={giveBack}
                            />
                            <Shortcuts
                                open={open?.what === 'shortcuts'}
                                onClose={() => close('shortcuts')}
                                onCloseAutoFocus={giveBack}
                            />
                            <Announcer said={said} />
                            <Ghost
                                ref={ghost}
                                type={drag.type}
                                title={
                                    typeOf(catalogue, drag.type)?.title ??
                                    drag.type
                                }
                            />
                            <ImageDialog
                                open={picking !== undefined}
                                onOpenChange={(open) =>
                                    !open && setPicking(undefined)
                                }
                                onPick={(src, alt) => {
                                    const { id, path } = picking!;
                                    const schema = typeOf(
                                        catalogue,
                                        locate(blocks, id)?.block.type ?? '',
                                    )?.props;
                                    const altPath = path.replace(
                                        /[^/]+$/,
                                        'alt',
                                    );
                                    change(t('Choose an image'), (doc) => ({
                                        ...doc,
                                        blocks: setProps(
                                            doc.blocks,
                                            id,
                                            (props) => {
                                                const next = withValue(
                                                    props,
                                                    path,
                                                    src,
                                                );

                                                return (
                                                    alt &&
                                                    schema &&
                                                    schemaAt(schema, altPath) &&
                                                    !valueAt(props, altPath)
                                                        ? withValue(
                                                              next,
                                                              altPath,
                                                              alt,
                                                          )
                                                        : next
                                                ) as typeof props;
                                            },
                                        ),
                                    }));
                                }}
                            />
                        </div>
                    </AnchorsContext>
                </LanguageContext>
            </PageContext>
        </RootContext>
    );
}
