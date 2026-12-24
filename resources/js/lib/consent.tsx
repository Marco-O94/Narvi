import { CircleCheck } from 'lucide-react';
import {
    createContext,
    useContext,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { askedAbout, choose, isAllowed, mustAsk } from '@/lib/measure';
import type { Measurement, Purpose } from '@/lib/measure';
import { cn } from '@/lib/utils';

/**
 * What measures the page around the blocks, or null when nothing does. Undefined outside a public page, as in the builder and in a
 * fixture: the blocks then show themselves as an example, and store nothing.
 */
export const MeasurementContext = createContext<Measurement | null | undefined>(
    undefined,
);

export type ConsentQuestion = {
    /** Each purpose that the site asks for, with the names of its tools, and whether the visitor agreed to all of them before. */
    purposes: { purpose: Purpose; tools: string[]; agreed: boolean }[];
    /** Stores the answer and closes the question. A purpose that is not in the list is refused. */
    choose: (purposes: Purpose[]) => void;
};

const example: ConsentQuestion = {
    purposes: [
        { purpose: 'statistics', tools: [], agreed: false },
        { purpose: 'marketing', tools: [], agreed: false },
    ],
    choose: () => {},
};

/** "saved" are the words for an answer that was just stored. */
type State = { isOpen: boolean; saved: string | null };

const closed: State = { isOpen: false, saved: null };
let state = closed;
/** The button that opened the question. None when it came by itself: it then takes no focus. */
let opener: Element | null = null;
const listeners = new Set<() => void>();

function change(next: State) {
    state = next;
    listeners.forEach((notify) => notify());
}

function subscribe(listener: () => void) {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

/**
 * The one way for a block to ask visitors whether the site may measure them. It shows its content over the page, where it moves nothing,
 * and only while there is something to ask: nobody chose yet, what is asked changed, or a ConsentButton opened it.
 */
export function ConsentBanner({
    label,
    saved,
    className,
    children,
}: {
    /** The name of the region for a screen reader. */
    label: string;
    /** What a screen reader says once the answer is stored, and a ConsentButton shows. */
    saved: string;
    className?: string;
    children: (question: ConsentQuestion) => ReactNode;
}) {
    const measurement = useContext(MeasurementContext);
    const [place, setPlace] = useState<HTMLElement | null>(null);
    const { isOpen, saved: said } = useSyncExternalStore(
        subscribe,
        () => state,
        () => closed,
    );
    const region = useRef<HTMLElement>(null);
    const asked = measurement ? askedAbout(measurement) : [];
    const isNeeded = asked.length > 0;

    useEffect(() => {
        if (!isNeeded) {
            return;
        }

        // The first thing in the page, so that the keyboard and a screen reader meet it first. Not where the block is: its place is
        // often the footer, and inside a container query "fixed" can mean the bottom of the page.
        const element = document.createElement('div');
        document.body.prepend(element);
        setPlace(element);

        return () => element.remove();
    }, [isNeeded]);

    // Again with each page: another tab may have answered.
    useEffect(() => {
        opener = null;
        change({ isOpen: mustAsk(), saved: null });
    }, [measurement]);

    useEffect(() => {
        if (isOpen && opener) {
            region.current?.focus();
        }
    }, [isOpen]);

    if (measurement === undefined) {
        return (
            <section
                aria-label={label}
                className={cn('rounded-lg border', className)}
            >
                {children(example)}
            </section>
        );
    }

    if (!isNeeded || !place) {
        return null;
    }

    const purposes = (['statistics', 'marketing'] as const)
        .filter((purpose) => asked.some((tool) => tool.purpose === purpose))
        .map((purpose) => {
            const tools = asked.filter((tool) => tool.purpose === purpose);

            return {
                purpose,
                tools: tools.map(({ title }) => title),
                agreed: tools.every(isAllowed),
            };
        });

    return createPortal(
        <>
            <p role="status" className="sr-only">
                {said}
            </p>
            {isOpen && (
                <section
                    ref={region}
                    aria-label={label}
                    tabIndex={-1}
                    className={cn(
                        'fixed inset-x-3 bottom-3 z-50 mx-auto max-h-[85svh] max-w-6xl overflow-y-auto rounded-lg border shadow-raised outline-none',
                        className,
                    )}
                >
                    {/* Inside, because around it "fixed" could follow this and not the window. */}
                    <div className="@container">
                        {children({
                            purposes,
                            choose: (agreed) => {
                                choose(agreed);
                                change({ isOpen: false, saved });

                                if (opener instanceof HTMLElement) {
                                    opener.focus();
                                }
                            },
                        })}
                    </div>
                </section>
            )}
        </>,
        place,
    );
}

/** Opens the question again, so that a choice can be changed. Not there while the site asks for nothing. */
export function ConsentButton({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    const measurement = useContext(MeasurementContext);
    // Without JavaScript it would do nothing, so it only keeps its place until this runs.
    const isReady = useSyncExternalStore(
        subscribe,
        () => true,
        () => false,
    );
    const { saved } = useSyncExternalStore(
        subscribe,
        () => state,
        () => closed,
    );

    return measurement === null ||
        (measurement && askedAbout(measurement).length === 0) ? null : (
        <span className="inline-flex flex-wrap items-center gap-x-4">
            <button
                type="button"
                className={cn(className, !isReady && 'invisible')}
                onClick={({ currentTarget }) => {
                    if (measurement) {
                        opener = currentTarget;
                        change({ isOpen: true, saved: null });
                    }
                }}
            >
                {children}
            </button>
            {/* A screen reader hears it from the ConsentBanner. */}
            {saved && (
                <span
                    aria-hidden="true"
                    className="inline-flex items-center gap-1.5 text-sm"
                >
                    <CircleCheck className="size-4 shrink-0 text-success" />
                    {saved}
                </span>
            )}
        </span>
    );
}
