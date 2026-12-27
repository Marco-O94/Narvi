import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { ReactNode } from 'react';

type Movement = {
    /** Whether a block may move by itself now. False also while the page is changed in the builder, and in a fixture. */
    isMoving: boolean;
    /** Whether the visitor stopped all movement, or asked the system for less and did not start it here. */
    isPaused: boolean;
    toggle: () => void;
};

const MovementContext = createContext<Movement>({
    isMoving: false,
    isPaused: false,
    toggle: () => {},
});

/** What a block that moves by itself, or that stops the others, reads. For CSS there is the variant "moves:". */
export const useMovement = () => useContext(MovementContext);

const query = '(prefers-reduced-motion: reduce)';

function subscribe(listener: () => void) {
    const list = window.matchMedia?.(query);
    list?.addEventListener('change', listener);

    return () => list?.removeEventListener('change', listener);
}

/** One state for a whole page, its header and its footer. It is gone with the page: nothing is stored in the browser. */
export function MovementScope({
    isStill,
    children,
}: {
    /** Nothing moves by itself, such as while the builder changes the page. */
    isStill: boolean;
    children: ReactNode;
}) {
    const asksForLess = useSyncExternalStore(
        subscribe,
        () => window.matchMedia?.(query).matches ?? false,
        () => false,
    );
    const [chosen, setChosen] = useState<'paused' | 'playing' | null>(null);
    const isPaused = chosen === null ? asksForLess : chosen === 'paused';

    // On the page itself, because a window of a block is outside the element that holds the others.
    useEffect(() => {
        if (chosen === null || isStill) {
            return;
        }

        const { dataset } = document.documentElement;
        dataset.movement = chosen;

        return () => {
            delete dataset.movement;
        };
    }, [chosen, isStill]);

    const movement = useMemo(
        () => ({
            isMoving: !isPaused && !isStill,
            isPaused,
            toggle: () => setChosen(isPaused ? 'playing' : 'paused'),
        }),
        [isPaused, isStill],
    );

    return <MovementContext value={movement}>{children}</MovementContext>;
}

const watched = new Map<Element, (isInView: boolean) => void>();
let observer: IntersectionObserver | undefined;

/** Tells when an element comes into view and leaves it. One observer for every block of the page. */
export function watch(element: Element, tell: (isInView: boolean) => void) {
    observer ??= new IntersectionObserver((entries) =>
        entries.forEach(({ target, isIntersecting }) =>
            watched.get(target)?.(isIntersecting),
        ),
    );
    watched.set(element, tell);
    observer.observe(element);

    return () => {
        watched.delete(element);
        observer!.unobserve(element);
    };
}

const entrances = {
    fade: 'animate-in duration-600 ease-out fade-in-0',
    rise: 'animate-in duration-600 ease-out fade-in-0 slide-in-from-bottom-6',
};

/**
 * An element whose content appears when it first comes into view. The HTML never hides it: only the script does, and only while it is out of
 * view. What is in view when the page opens stays as it is, so it does not go away to come back.
 */
export function Reveal({
    effect,
    className = '',
    id,
    children,
}: {
    effect: 'none' | keyof typeof entrances;
    className?: string;
    id?: string;
    children?: ReactNode;
}) {
    const element = useRef<HTMLDivElement>(null);
    const isDone = useRef(false);
    const [stage, setStage] = useState<'shown' | 'waiting' | 'entering'>(
        'shown',
    );
    const { isMoving } = useMovement();
    const isOn = isMoving && effect !== 'none';

    useEffect(() => {
        if (!isOn || isDone.current) {
            return;
        }

        const leave = watch(element.current!, (isInView) => {
            if (isInView) {
                isDone.current = true;
                leave();
            }

            setStage((stage) =>
                !isInView
                    ? 'waiting'
                    : stage === 'waiting'
                      ? 'entering'
                      : 'shown',
            );
        });

        return () => {
            leave();
            setStage('shown');
        };
    }, [isOn]);

    const looks = {
        shown: '',
        // It keeps its place, and is on paper all the same.
        waiting: 'opacity-0 print:opacity-100',
        entering: effect === 'none' ? '' : entrances[effect],
    };

    return (
        <div
            ref={element}
            id={id}
            className={`${className} ${isOn ? looks[stage] : ''}`}
            // The class would start again in a tab that is closed and opened.
            onAnimationEnd={({ target, currentTarget }) =>
                target === currentTarget && setStage('shown')
            }
        >
            {children}
        </div>
    );
}
