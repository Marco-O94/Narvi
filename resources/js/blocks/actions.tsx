import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { ComponentProps, ReactNode } from 'react';

/** All that a press can make another block do: the same list as in Narvi\Core\Blocks\Actions. */
export type What = 'open' | 'close' | 'toggle' | 'show' | 'next' | 'previous';

/** The value of a prop with the role "action". The target is the id of a block of the same page, header or footer. */
export type Action = Step & {
    /** What the same press does next, in this order. */
    next?: Step[];
};

type Step = {
    do: What;
    target: string;
    /** Of what "show" shows, from 1. */
    index?: number;
};

type Target = {
    act: (what: What, index: number) => void;
    /** Undefined for what does not open and close. */
    isOpen?: boolean;
    /** The id of its element, while that is in the page. */
    controls?: string;
};

/** The blocks that can be a target now, by their id. A press on a block that is not there does nothing. */
function createScope() {
    const targets = new Map<string, Target>();
    /** What gets the focus when a block closes. Null for nothing. */
    const openers = new Map<string, HTMLElement | null>();
    const listeners = new Set<() => void>();
    const tell = () => listeners.forEach((listener) => listener());

    return {
        subscribe: (listener: () => void) => {
            listeners.add(listener);

            return () => void listeners.delete(listener);
        },
        targetOf: (id: string) => targets.get(id),
        join(id: string, target: Target) {
            targets.set(id, target);
            tell();

            return () => {
                // A window draws what it holds in another place when it opens.
                if (targets.get(id) === target) {
                    targets.delete(id);
                    tell();
                }
            };
        },
        press({ next = [], ...first }: Action, button: HTMLElement) {
            let opener: HTMLElement | null = button;

            for (const [at, { do: what, target: id, index = 1 }] of [
                first,
                ...next,
            ].entries()) {
                const target = targets.get(id);
                const isLast = at === next.length;

                if (target?.isOpen === false && what !== 'close') {
                    openers.set(id, opener);
                }

                // The button may be in what closes: what opens after it gives the focus back to what had opened that, and until then nothing takes it.
                if (target?.isOpen && what === 'close' && !isLast) {
                    opener =
                        openers.get(id) ??
                        document.querySelector<HTMLElement>(
                            '[data-slot=dialog-trigger][data-state=open]',
                        ) ??
                        opener;
                    openers.set(id, null);
                }

                target?.act(what, index);
            }
        },
        closeAll() {
            targets.forEach((target, id) => {
                if (target.isOpen) {
                    openers.set(id, null);
                    target.act('close', 1);
                }
            });
        },
        takeOpener(id: string) {
            const opener = openers.get(id);
            openers.delete(id);

            return opener;
        },
    };
}

const ScopeContext = createContext<ReturnType<typeof createScope> | null>(null);

/** The id of the block around, from the renderer. Undefined for one that no action can have as its target. */
const BlockIdContext = createContext<string | undefined>(undefined);

/** Around the blocks of one page, one header or one footer: an id says nothing outside its own list. */
export function ActionScope({ children }: { children: ReactNode }) {
    const [scope] = useState(createScope);

    return <ScopeContext value={scope}>{children}</ScopeContext>;
}

/** Around each block, also one without an id: it is not the block that holds it. */
export const BlockId = ({
    id,
    children,
}: {
    id: string | undefined;
    children: ReactNode;
}) => <BlockIdContext value={id}>{children}</BlockIdContext>;

/** What a visitor presses for the action of a block. In a fixture, where nothing else is, it is a button that does nothing. */
export function ActionButton({
    does,
    className = '',
    children,
    ...own
}: {
    does: Action;
    className?: string;
    children: ReactNode;
} & Pick<
    ComponentProps<'button'>,
    'id' | 'lang' | 'aria-label' | 'aria-labelledby' | 'aria-describedby'
>) {
    const scope = useContext(ScopeContext);
    const target = useSyncExternalStore(
        scope?.subscribe ?? never,
        () => scope?.targetOf(does.target),
        // The blocks join once they are in the browser.
        () => undefined,
    );

    return (
        <button
            {...own}
            type="button"
            // The builder tells it from the buttons that a block has for itself.
            data-action=""
            aria-expanded={
                does.do === 'open' || does.do === 'toggle'
                    ? (target?.isOpen ?? false)
                    : undefined
            }
            aria-controls={target?.controls}
            onClick={({ currentTarget }) => scope?.press(does, currentTarget)}
            className={`cursor-pointer ${className}`}
        >
            {children}
        </button>
    );
}

const never = () => () => {};

/**
 * Makes the block a target: "act" runs what "actions" of its block.json lists. "isOpen" is for one that opens and closes, and "controls"
 * for the id of an element that is always in the page.
 */
export function useTarget(
    act: Target['act'],
    { isOpen, controls }: Omit<Target, 'act'> = {},
) {
    const scope = useContext(ScopeContext);
    const id = useContext(BlockIdContext);
    const latest = useRef(act);

    useEffect(() => {
        latest.current = act;
    });

    useEffect(
        () =>
            id === undefined
                ? undefined
                : scope?.join(id, {
                      act: (what, index) => latest.current(what, index),
                      isOpen,
                      controls,
                  }),
        [scope, id, isOpen, controls],
    );
}

/** Closes all that is open in the page, for a link that leads to a part of it: a window can have opened another. The focus goes nowhere. */
export function useCloseAll() {
    const scope = useContext(ScopeContext);

    return () => scope?.closeAll();
}

/**
 * What was pressed to open the block around, once: the focus goes back to it. Undefined when the block has opened by itself, and null when
 * the focus must stay where it is.
 */
export function useOpener() {
    const scope = useContext(ScopeContext);
    const id = useContext(BlockIdContext);

    return useCallback(
        () => (id === undefined ? undefined : scope?.takeOpener(id)),
        [scope, id],
    );
}
