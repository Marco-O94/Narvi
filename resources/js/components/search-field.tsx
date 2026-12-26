import { Search, X } from 'lucide-react';
import {
    useEffect,
    useImperativeHandle,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { Ref } from 'react';
import { isMac } from '@/components/builder/keys';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t, tn } from '@/lib/t';
import { cn } from '@/lib/utils';

const dialogOf = (element: Element | null) =>
    element?.closest('[role=dialog]') ?? null;

/** Every search of the panel. */
export function SearchField({
    ref,
    label,
    value,
    onSearch,
    onEnter = false,
    shortcut = false,
    size = 'default',
    results,
    className,
}: {
    ref?: Ref<HTMLInputElement>;
    /** Its name and its placeholder, such as "Search by title or path". */
    label: string;
    /** What is searched now. */
    value: string;
    onSearch: (text: string) => void;
    /** Searches when Enter is pressed, and not at each letter: for a list that the server searches. */
    onEnter?: boolean;
    /** ⌘K, or Ctrl K, goes to it. For one field of a screen, or of a dialog. */
    shortcut?: boolean;
    size?: 'default' | 'sm';
    /** How many were found, for screen readers. Leave it out where the screen has a status that says it. */
    results?: number;
    className?: string;
}) {
    const field = useRef<HTMLInputElement>(null);
    const [text, setText] = useState(value);
    const [searched, setSearched] = useState(value);
    // The server does not know the keyboard.
    const mac = useSyncExternalStore(
        () => () => {},
        isMac,
        () => null,
    );

    // Changed from outside, such as by Back or by "Clear filters".
    if (value !== searched) {
        setSearched(value);
        setText(value);
    }

    // Typed and not searched yet: Enter does it.
    const waits = onEnter && text !== value;

    useImperativeHandle(ref, () => field.current!);

    useEffect(() => {
        if (!shortcut) {
            return;
        }

        const go = (event: KeyboardEvent) => {
            const { target } = event;

            if (
                event.key?.toLowerCase() !== 'k' ||
                // On a Mac, Ctrl K cuts the rest of a line.
                !(isMac() ? event.metaKey : event.ctrlKey) ||
                event.shiftKey ||
                event.altKey ||
                event.defaultPrevented ||
                !(target instanceof HTMLElement) ||
                // There it makes a link.
                target.isContentEditable ||
                // This field is under a dialog, or in one that is not in use.
                dialogOf(target) !== dialogOf(field.current)
            ) {
                return;
            }

            event.preventDefault();
            field.current?.focus();
            field.current?.select();
        };
        window.addEventListener('keydown', go);

        return () => window.removeEventListener('keydown', go);
    }, [shortcut]);

    return (
        <div
            role="search"
            aria-label={label}
            className={cn('relative w-full min-w-0', className)}
        >
            <Search
                aria-hidden="true"
                className="pointer-events-none absolute inset-y-0 left-3 my-auto size-4 text-muted-foreground"
            />
            <Input
                ref={field}
                type="search"
                enterKeyHint="search"
                aria-label={label}
                aria-keyshortcuts={
                    shortcut ? (mac ? 'Meta+K' : 'Control+K') : undefined
                }
                placeholder={label}
                maxLength={255}
                value={text}
                className={cn(
                    'pl-9 text-ellipsis [&::-webkit-search-cancel-button]:hidden',
                    text
                        ? waits
                            ? 'pr-16 pointer-coarse:pr-10'
                            : 'pr-10'
                        : shortcut && 'pr-16 pointer-coarse:pr-3',
                    size === 'sm' && 'md:h-8',
                )}
                onChange={({ target }) => {
                    setText(target.value);

                    if (!onEnter) {
                        onSearch(target.value);
                    }
                }}
                onKeyDown={(event) => {
                    if (
                        event.key === 'Enter' &&
                        !event.nativeEvent.isComposing
                    ) {
                        // The field can be in a form, which is not its own.
                        event.preventDefault();
                        onSearch(text);
                    }
                }}
            />
            {waits && (
                <kbd
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-y-0 right-9 my-auto flex h-5 items-center rounded border bg-muted px-1.5 font-mono text-[11px] font-medium text-muted-foreground select-none pointer-coarse:hidden"
                >
                    ↵
                </kbd>
            )}
            {text ? (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={t('Clear the search')}
                    className="absolute inset-y-0 right-0 h-full text-muted-foreground"
                    onClick={() => {
                        setText('');
                        onSearch('');
                        field.current?.focus();
                    }}
                >
                    <X aria-hidden="true" />
                </Button>
            ) : (
                shortcut &&
                mac !== null && (
                    <kbd
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 right-2 my-auto flex h-5 items-center rounded border bg-muted px-1.5 font-mono text-[11px] font-medium text-muted-foreground select-none pointer-coarse:hidden"
                    >
                        {mac ? '⌘K' : 'Ctrl K'}
                    </kbd>
                )
            )}
            {results !== undefined && (
                <p role="status" className="sr-only">
                    {value.trim() &&
                        tn(':count result|:count results', results)}
                </p>
            )}
        </div>
    );
}
