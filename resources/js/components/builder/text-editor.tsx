import {
    useContext,
    useEffect,
    useId,
    useLayoutEffect,
    useRef,
    useSyncExternalStore,
} from 'react';
import type { KeyboardEvent, Ref } from 'react';
import {
    CanvasContext,
    OriginsContext,
    TypeContext,
} from '@/components/builder/canvas-block';
import { labelOf } from '@/components/builder/document';
import { EMPTY, originOf } from '@/components/builder/expand';
import {
    blankLine,
    oneLine,
    serialise,
    toNodes,
} from '@/components/builder/inline-dom';
import type { Spot } from '@/components/builder/writing';
import { InlineText } from '@/lib/block-text';
import type { BlockTextProps } from '@/lib/block-text';
import { msg, t } from '@/lib/t';

/** What an empty text asks for, where the name of its field does not say it. */
const hints: Record<string, string> = {
    'core/heading text': msg('Write a title'),
    'core/text text': msg('Write a text'),
    'core/styled-text text': msg('Write a few words'),
    'core/badge text': msg('Label'),
    'core/list items': msg('Write a point'),
    'core/quote text': msg('The words of the person'),
    'core/faq items/question': msg('Write a question'),
    'core/faq items/answer': msg('Write the answer'),
    'core/card title': msg('Card title'),
    'core/button label': msg('Button text'),
    'core/nav links/label': msg('Link'),
};

/** What BlockText draws in the builder: the same text, which can be written in where it is. */
export function EditableText({ at, ...text }: BlockTextProps) {
    const { writing } = useContext(CanvasContext)!;
    const origins = useContext(OriginsContext);
    const type = useContext(TypeContext);
    const element = useId();
    // Null for a text that the composite fixes: nobody can change it here.
    const path = origins ? originOf(origins, at) : at;
    const open = useSyncExternalStore(writing.subscribe, () => {
        const spot = writing.current();

        return spot?.element === element ? spot : null;
    });

    if (path === null) {
        return <InlineText at={at} {...text} />;
    }

    const asked = hints[`${type} ${at.replace(/\/\d+/g, '')}`];
    const hint = asked ? t(asked) : `${labelOf(path)}…`;

    if (open) {
        return <Writer key={open.session} spot={open} hint={hint} {...text} />;
    }

    const Tag = text.paragraphs ? 'div' : 'span';

    return (
        <Tag
            data-text={path}
            data-spot={element}
            data-format={text.format}
            className="data-ready:cursor-text"
        >
            {text.value === EMPTY ? (
                <span className="opacity-60">{hint}</span>
            ) : (
                <InlineText at={at} {...text} />
            )}
        </Tag>
    );
}

/** Its content is made once and then belongs to the browser: React would move the caret. */
function Writer({
    spot,
    hint,
    format,
    paragraphs,
}: Omit<BlockTextProps, 'at'> & { spot: Spot; hint: string }) {
    const { write, finish, read } = useContext(CanvasContext)!;
    const host = useRef<HTMLElement>(null);
    const before = useRef('');
    const composing = useRef(false);

    const store = () => {
        const element = host.current!;
        const text = serialise(element, { format, paragraphs }, before.current);

        if (!element.textContent && !paragraphs) {
            // Browsers leave a line break behind the last letter.
            element.replaceChildren();
        }

        element.toggleAttribute('data-empty', !element.textContent);
        write(spot.id, spot.path, text, spot.session);
    };

    useLayoutEffect(() => {
        const element = host.current!;
        before.current = read(spot.id, spot.path);
        element.replaceChildren(
            ...toNodes(before.current, { format, paragraphs }),
        );
        element.toggleAttribute('data-empty', !element.textContent);
        element.focus({ preventScroll: true });
        placeCaret(element, spot.point);
        // Only when it opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Not onBeforeInput: React has an older event under that name.
    useEffect(() => {
        const element = host.current!;
        const refuse = (event: InputEvent) => {
            const isMark = /^format(Bold|Italic|Remove)/.test(event.inputType);

            // What has no way to be stored must not look as if it had.
            if (
                event.inputType.startsWith('format') &&
                !(format === 'inline' && isMark)
            ) {
                event.preventDefault();
            }
        };
        element.addEventListener('beforeinput', refuse);

        return () => element.removeEventListener('beforeinput', refuse);
    }, [format]);

    const onKeyDown = (event: KeyboardEvent) => {
        // The keys of the page, such as the arrows of its tabs, are not for who writes.
        event.stopPropagation();

        if (event.nativeEvent.isComposing) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            finish(false);
        } else if (event.key === 'Enter' && event.shiftKey && paragraphs) {
            // A single line break is shown as a space, so it would be gone at the end.
            event.preventDefault();
            document.execCommand('insertParagraph');
        } else if (event.key === 'Enter' && !paragraphs) {
            event.preventDefault();
            finish(true);
        } else if (
            (event.metaKey || event.ctrlKey) &&
            !event.shiftKey &&
            !event.altKey &&
            format === 'inline' &&
            /^[bik]$/i.test(event.key)
        ) {
            // Not every browser has its own bold and italic here.
            event.preventDefault();
            const key = event.key.toLowerCase();

            if (key === 'k') {
                document
                    .querySelector<HTMLElement>('[data-link-button]')
                    ?.click();
            } else {
                document.execCommand(key === 'b' ? 'bold' : 'italic');
            }
        } else if (event.key === ' ' && host.current!.closest('button')) {
            // Firefox presses the button instead of writing the space.
            event.preventDefault();
            document.execCommand('insertText', false, ' ');
        }
    };

    const Tag = paragraphs ? 'div' : 'span';

    return (
        <Tag
            ref={host as Ref<HTMLDivElement & HTMLSpanElement>}
            contentEditable
            suppressContentEditableWarning
            role="textbox"
            aria-multiline={paragraphs === true}
            aria-label={labelOf(spot.path)}
            data-writing=""
            data-format={format}
            data-placeholder={hint}
            // A link looks as in InlineText: the browser makes some of them, so a class on the <a> would miss those.
            className="cursor-text whitespace-pre-wrap outline-none select-text data-empty:inline-block data-empty:min-w-[4ch] data-empty:before:pointer-events-none data-empty:before:float-left data-empty:before:h-0 data-empty:before:opacity-60 data-empty:before:content-[attr(data-placeholder)] [&_a]:font-medium [&_a]:underline [&_a]:underline-offset-4"
            onInput={() => !composing.current && store()}
            onCompositionStart={() => {
                composing.current = true;
            }}
            onCompositionEnd={() => {
                composing.current = false;
                store();
            }}
            onKeyDown={onKeyDown}
            onKeyUp={(event) => event.stopPropagation()}
            onPaste={(event) => {
                event.preventDefault();
                const text = event.clipboardData.getData('text/plain');
                document.execCommand(
                    'insertText',
                    false,
                    paragraphs
                        ? text.split(blankLine).map(oneLine).join('\n\n')
                        : oneLine(text),
                );
            }}
            onDrop={(event) => event.preventDefault()}
            onBlur={(event) => {
                // To the bar that formats it. Another window takes the focus too, and gives it back.
                if (
                    document.hasFocus() &&
                    !event.relatedTarget?.closest('[data-format-bar]')
                ) {
                    finish(false);
                }
            }}
        />
    );
}

function placeCaret(element: HTMLElement, point: Spot['point']) {
    const selection = getSelection();

    if (!selection) {
        return;
    }

    let range = point && rangeAt(point.x, point.y);

    if (!range || !element.contains(range.startContainer)) {
        range = document.createRange();
        range.selectNodeContents(element);
        range.collapse(false);
    }

    selection.removeAllRanges();
    selection.addRange(range);

    if (point?.word) {
        // Not in every version of every browser. The caret is there already.
        selection.modify?.('move', 'backward', 'word');
        selection.modify?.('extend', 'forward', 'word');
    }
}

function rangeAt(x: number, y: number): Range | undefined {
    // Safari has only the second.
    if ('caretPositionFromPoint' in document) {
        const position = document.caretPositionFromPoint(x, y);

        if (!position) {
            return undefined;
        }

        const range = document.createRange();
        range.setStart(position.offsetNode, position.offset);

        return range;
    }

    return (
        (
            document as {
                caretRangeFromPoint?: (x: number, y: number) => Range | null;
            }
        ).caretRangeFromPoint?.(x, y) ?? undefined
    );
}
