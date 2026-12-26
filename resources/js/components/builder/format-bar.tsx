import { Bold, FileText, Italic, Link } from 'lucide-react';
import { useRef, useState, useSyncExternalStore } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { LinkDialog } from '@/components/blocks/link-input';
import { placed } from '@/components/builder/overlay';
import { Input } from '@/components/ui/input';
import { inlineUrl } from '@/lib/inline';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

const button =
    'grid size-[34px] place-items-center outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset aria-pressed:bg-accent aria-pressed:text-highlight';

const watchSelection = (listener: () => void) => {
    document.addEventListener('selectionchange', listener);

    return () => document.removeEventListener('selectionchange', listener);
};

/** The link around the caret, if any. */
const linkHere = () => {
    const node = getSelection()?.anchorNode;

    return (
        node instanceof Element ? node : node?.parentElement
    )?.closest<HTMLAnchorElement>('[data-writing] a');
};

/**
 * Bold, italic and links for the text that is being written. execCommand is old, and still the only way that keeps the undo of
 * the browser. What it makes is read back by inline-dom.ts, which knows these three and nothing else.
 */
export function FormatBar({ onLeave }: { onLeave: () => void }) {
    const [range, setRange] = useState<Range | null>(null);
    const [address, setAddress] = useState('');
    const [refused, setRefused] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    // The focus is in the dialog, and the text is still being written.
    const isPicking = useRef(false);
    const state = useSyncExternalStore(watchSelection, () =>
        [
            document.queryCommandState?.('bold'),
            document.queryCommandState?.('italic'),
            Boolean(linkHere()),
        ].join(),
    );
    const [bold, italic, linked] = state.split(',').map((on) => on === 'true');

    const ask = () => {
        const selection = getSelection();

        if (!selection?.rangeCount) {
            return;
        }

        const link = linkHere();

        if (link) {
            selection.selectAllChildren(link);
        }

        setRange(selection.getRangeAt(0).cloneRange());
        setAddress(link?.getAttribute('href') ?? '');
        setRefused(false);
    };

    const back = () => {
        const host = document.querySelector<HTMLElement>('[data-writing]');
        const selection = getSelection();
        host?.focus({ preventScroll: true });

        if (range && selection) {
            selection.removeAllRanges();
            selection.addRange(range);
        }

        setRange(null);
    };

    const apply = () => {
        const href = address.trim();

        if (href !== '' && inlineUrl(href) === undefined) {
            setRefused(true);

            return;
        }

        const isEmpty = range?.collapsed;
        back();

        if (href === '') {
            document.execCommand('unlink');
        } else if (isEmpty) {
            // Nothing was selected: the address is the text.
            document.execCommand('insertText', false, href);
            const selection = getSelection();
            const node = selection?.focusNode;

            if (selection && node) {
                const end = selection.focusOffset;
                selection.setBaseAndExtent(node, end - href.length, node, end);
            }

            document.execCommand('createLink', false, href);
        } else {
            document.execCommand('createLink', false, href);
        }
    };

    return (
        <div
            data-part="format"
            data-format-bar=""
            role="toolbar"
            aria-label={t('Format of the text')}
            className={cn(
                placed,
                'flex items-center overflow-hidden rounded-md bg-popover text-popover-foreground shadow-floating outline outline-border data-shown:pointer-events-auto',
            )}
            onBlur={(event) =>
                !isPicking.current &&
                !event.relatedTarget?.closest(
                    '[data-format-bar], [data-writing]',
                ) &&
                document.hasFocus() &&
                onLeave()
            }
            // The caret stays in the text.
            onMouseDown={(event) =>
                !(event.target instanceof HTMLInputElement) &&
                event.preventDefault()
            }
        >
            {range ? (
                <div className="flex items-center gap-1 p-1">
                    <Input
                        ref={input}
                        autoFocus
                        aria-label={t('Address of the link')}
                        aria-invalid={refused || undefined}
                        placeholder={t('/contact or https://…')}
                        spellCheck={false}
                        value={address}
                        className="h-8 w-60 bg-card text-card-foreground"
                        onChange={(event) => {
                            setAddress(event.target.value);
                            setRefused(false);
                        }}
                        onKeyDown={(event: KeyboardEvent) => {
                            event.stopPropagation();

                            if (event.key === 'Enter') {
                                event.preventDefault();
                                apply();
                            } else if (event.key === 'Escape') {
                                event.preventDefault();
                                back();
                            }
                        }}
                    />
                    <LinkDialog
                        onOpen={() => {
                            isPicking.current = true;
                        }}
                        onPick={(address) => {
                            setAddress(address);
                            setRefused(false);
                        }}
                        onCloseAutoFocus={(event) => {
                            event.preventDefault();
                            input.current?.focus();
                            isPicking.current = false;
                        }}
                        trigger={
                            <button
                                type="button"
                                aria-label={t('Choose a page of this site')}
                                title={t('Choose a page of this site')}
                                className="grid size-8 place-items-center rounded-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <FileText
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            </button>
                        }
                    />
                    <button
                        type="button"
                        className="h-8 rounded-sm px-2 text-sm font-medium outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                        onClick={apply}
                    >
                        {address.trim() === ''
                            ? t('Remove')
                            : t('Link', {}, 'verb')}
                    </button>
                    {refused && (
                        <p role="alert" className="pr-2 text-xs text-danger">
                            {t('Start with / or https://')}
                        </p>
                    )}
                </div>
            ) : (
                <>
                    <Mark label={t('Bold')} on={bold} command="bold">
                        <Bold aria-hidden="true" className="size-4" />
                    </Mark>
                    <Mark label={t('Italic')} on={italic} command="italic">
                        <Italic aria-hidden="true" className="size-4" />
                    </Mark>
                    <button
                        type="button"
                        aria-label={t('Link')}
                        title={t('Link')}
                        aria-pressed={linked}
                        data-link-button=""
                        className={button}
                        onClick={ask}
                    >
                        <Link aria-hidden="true" className="size-4" />
                    </button>
                </>
            )}
        </div>
    );
}

const Mark = ({
    label,
    on,
    command,
    children,
}: {
    label: string;
    on: boolean;
    command: string;
    children: ReactNode;
}) => (
    <button
        type="button"
        aria-label={label}
        title={label}
        aria-pressed={on}
        className={button}
        onClick={() => document.execCommand(command)}
    >
        {children}
    </button>
);
