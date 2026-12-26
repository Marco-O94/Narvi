import { Check, ChevronDown } from 'lucide-react';
import { useEffect, useImperativeHandle, useRef, useState } from 'react';
import type { KeyboardEvent, Ref } from 'react';
import { placeAt } from '@/components/builder/point-menu';
import type { FieldControl } from '@/components/field-row';
import { Input } from '@/components/ui/input';
import { languageName } from '@/lib/language';
import { cn } from '@/lib/utils';

type Language = { tag: string; name: string };

/** Those that hold every word, in their name or in their tag: "it" gives Italian before the others that hold those letters. */
export function matching(languages: Language[], text: string) {
    const typed = text.trim().toLowerCase();
    const words = typed.split(/\s+/);
    const place = ({ tag, name }: Language) =>
        tag.toLowerCase() === typed
            ? 0
            : [tag, name].some((text) => text.toLowerCase().startsWith(typed))
              ? 1
              : 2;

    return languages
        .filter(({ tag, name }) =>
            words.every((word) =>
                `${name} ${tag}`.toLowerCase().includes(word),
            ),
        )
        .sort((one, other) => place(one) - place(other));
}

/** One language of a closed list. What is typed only searches it. */
export function LanguageSelect({
    ref,
    id,
    tags,
    value,
    onChange,
    ...control
}: FieldControl & {
    ref?: Ref<HTMLInputElement>;
    /** Those to choose from. */
    tags: string[];
    /** The tag of the one that is chosen, or an empty text. */
    value: string;
    onChange: (tag: string) => void;
}) {
    const field = useRef<HTMLInputElement>(null);
    const popup = useRef<HTMLDivElement>(null);
    const [isOpen, setOpen] = useState(false);
    /** Null until something is typed: the field shows the language that is chosen, and the list has them all. */
    const [typed, setTyped] = useState<string | null>(null);
    const [active, setActive] = useState(0);
    const languages = tags
        .map((tag) => ({ tag, name: languageName(tag) }))
        .sort((one, other) => one.name.localeCompare(other.name, 'en'));
    const found = matching(languages, typed ?? '');
    const name = languageName(value);

    useImperativeHandle(ref, () => field.current!);

    // Over everything, also over what cuts its content, such as a card.
    useEffect(() => {
        if (isOpen) {
            popup.current?.showPopover?.();
        }
    }, [isOpen]);

    // Under the field, also when the page moves, or above it where there is no room.
    useEffect(() => {
        const list = popup.current;

        if (!isOpen || !list) {
            return;
        }

        const place = () => {
            const box = field.current!.getBoundingClientRect();
            list.style.width = `${box.width}px`;
            placeAt(list, box);
        };
        place();
        list.querySelector('[aria-selected=true]')?.scrollIntoView?.({
            block: 'nearest',
        });
        window.addEventListener('scroll', place, true);
        window.addEventListener('resize', place);

        return () => {
            window.removeEventListener('scroll', place, true);
            window.removeEventListener('resize', place);
        };
    }, [isOpen, found.length]);

    const open = () => {
        if (!isOpen) {
            setOpen(true);
            setActive(
                Math.max(
                    0,
                    found.findIndex(({ tag }) => tag === value),
                ),
            );
        }
    };
    const close = () => {
        setOpen(false);
        setTyped(null);
    };
    const choose = (tag: string) => {
        close();
        onChange(tag);
    };
    const onKeyDown = (event: KeyboardEvent) => {
        if (event.nativeEvent.isComposing) {
            return;
        }

        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];

        if (step !== undefined) {
            event.preventDefault();

            if (isOpen && found.length > 0) {
                const next = (active + step + found.length) % found.length;
                setActive(next);
                popup.current
                    ?.querySelectorAll('[role=option]')
                    [next].scrollIntoView?.({ block: 'nearest' });
            } else {
                open();
            }
        } else if (event.key === 'Enter') {
            // Not the form around it.
            event.preventDefault();

            if (!isOpen) {
                open();
            } else if (found[active]) {
                choose(found[active].tag);
            }
        } else if (event.key === 'Escape' && isOpen) {
            event.stopPropagation();
            close();
        }
    };

    return (
        <div className="relative w-full min-w-0">
            <Input
                {...control}
                ref={field}
                id={id}
                role="combobox"
                aria-expanded={isOpen}
                aria-autocomplete="list"
                aria-controls={isOpen ? `${id}-list` : undefined}
                aria-activedescendant={
                    isOpen && found[active]
                        ? `${id}-${found[active].tag}`
                        : undefined
                }
                autoComplete="off"
                autoCapitalize="none"
                spellCheck={false}
                placeholder="Choose a language"
                className="pr-9 text-ellipsis"
                value={
                    typed ??
                    // One from before the list may have no name.
                    (name === value ? value : `${name} (${value})`)
                }
                onFocus={({ target }) => target.select()}
                onClick={open}
                onBlur={close}
                onChange={({ target }) => {
                    setOpen(true);
                    setTyped(target.value);
                    setActive(0);
                }}
                onKeyDown={onKeyDown}
            />
            <ChevronDown
                aria-hidden="true"
                className="pointer-events-none absolute inset-y-0 right-3 my-auto size-4 text-muted-foreground"
            />
            {isOpen && (
                <div
                    ref={popup}
                    popover="manual"
                    className="fixed inset-auto z-50 overflow-visible rounded-md border bg-popover text-sm/5 text-popover-foreground shadow-raised"
                    // The focus stays in the field.
                    onMouseDown={(event) => event.preventDefault()}
                >
                    <ul
                        id={`${id}-list`}
                        role="listbox"
                        aria-label="Languages"
                        className="max-h-72 overflow-y-auto p-1 empty:hidden"
                    >
                        {found.map(({ tag, name }, index) => (
                            <li
                                key={tag}
                                id={`${id}-${tag}`}
                                role="option"
                                aria-selected={index === active}
                                className={cn(
                                    'relative flex min-h-10 cursor-default items-center gap-2 rounded-sm px-2 py-1.5 select-none hover:bg-accent/50 aria-selected:bg-accent aria-selected:text-accent-foreground md:min-h-8',
                                    tag === value && 'font-medium',
                                )}
                                onClick={() => choose(tag)}
                            >
                                <span>{name}</span>
                                {name !== tag && (
                                    <span className="font-normal text-muted-foreground">
                                        {tag}
                                    </span>
                                )}
                                {tag === value && (
                                    <>
                                        <Check
                                            aria-hidden="true"
                                            className="ml-auto size-4 shrink-0"
                                        />
                                        <span className="sr-only">
                                            chosen now
                                        </span>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                    {found.length === 0 && (
                        <p className="px-3 py-2.5 text-muted-foreground">
                            No language has this name or tag.
                        </p>
                    )}
                </div>
            )}
            <p role="status" className="sr-only">
                {isOpen && typed !== null && `${found.length} found`}
            </p>
        </div>
    );
}
