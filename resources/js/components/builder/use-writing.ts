import { useCallback, useMemo } from 'react';
import type { RefObject } from 'react';
import { flushSync } from 'react-dom';
import type { Order } from '@/components/blocks/field';
import { valueAt, withValue } from '@/components/blocks/schema';
import { locate, typeOf } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import type { CanvasTools } from '@/components/builder/canvas-block';
import {
    arrange,
    holderOf,
    losesContent,
    setProps,
} from '@/components/builder/document';
import type { PageDocument } from '@/components/builder/document';
import { shownOf } from '@/components/builder/elements';
import type { Elements } from '@/components/builder/elements';
import type { Change } from '@/components/builder/use-builder';
import type { Writing } from '@/components/builder/writing';
import { t } from '@/lib/t';

/** Writing on the page itself: what the canvas needs for it, and how it ends. All of it stays the same while the page changes. */
export function useWriting({
    catalogue,
    elements,
    writing,
    latest,
    change,
    onLeave,
    onLost,
}: {
    catalogue: BlockType[];
    elements: Elements;
    writing: Writing;
    latest: RefObject<PageDocument>;
    change: Change;
    /** The text that is finished had the focus. */
    onLeave: RefObject<() => void>;
    /** An emptied label took the content of its tab with it. */
    onLost: RefObject<() => void>;
}) {
    const finish = useCallback(
        (wantsNext: boolean) => {
            const spot = writing.current();

            if (!spot) {
                return;
            }

            const { id, path } = spot;
            const hadFocus =
                document.activeElement?.closest('[data-writing]') !== null;
            writing.close();

            if (hadFocus) {
                onLeave.current();
            }

            const block = locate(latest.current.blocks, id)?.block;
            const schema = block && typeOf(catalogue, block.type)?.props;
            const holder = schema && holderOf(schema, path);

            if (!block || !holder) {
                return;
            }

            const isEmpty = !valueAt(block.props, path);
            const setValue = (at: string, value: unknown, label: string) =>
                flushSync(() =>
                    change(
                        label,
                        (doc) => ({
                            ...doc,
                            blocks: setProps(
                                doc.blocks,
                                id,
                                (props) =>
                                    withValue(props, at, value) as typeof props,
                            ),
                        }),
                        { key: `write/${spot.session}`, at: 0 },
                    ),
                );

            if (!/^\d+$/.test(holder.key)) {
                if (
                    isEmpty &&
                    valueAt(block.props, path) !== undefined &&
                    !holder.schema?.required?.includes(holder.key)
                ) {
                    setValue(path, undefined, t('Write'));
                }

                return;
            }

            const setItems = (order: Order, label: string) => {
                const value = order.map((from) =>
                    from < 0 ? '' : items[from],
                );
                const edit = (blocks: BlockInstance[]) =>
                    arrange(
                        blocks,
                        id,
                        { name: holder.path, order },
                        withValue(
                            locate(blocks, id)!.block.props,
                            holder.path,
                            value,
                        ) as typeof block.props,
                        catalogue,
                    );
                const { blocks } = latest.current;
                const after = locate(edit(blocks), id)!.block;
                flushSync(() =>
                    change(
                        label,
                        (doc) => ({ ...doc, blocks: edit(doc.blocks) }),
                        { key: `write/${spot.session}`, at: 0 },
                    ),
                );

                if (losesContent(block, after)) {
                    onLost.current();
                }
            };

            // One of a list: another one follows it, and an empty one ends the list.
            const items = valueAt(block.props, holder.path) as unknown[];
            const places = items.map((_, at) => at);
            const index = Number(holder.key);

            if (isEmpty) {
                if (items.length > (holder.schema?.minItems ?? 1)) {
                    setItems(
                        places.toSpliced(index, 1),
                        t('Remove from the list'),
                    );
                }
            } else if (
                wantsNext &&
                items.length < (holder.schema?.maxItems ?? Infinity)
            ) {
                setItems(
                    places.toSpliced(index + 1, 0, -1),
                    t('Add to the list'),
                );
                const text = shownOf(
                    elements
                        .of(id)
                        .flatMap((element) => [
                            ...element.querySelectorAll<HTMLElement>(
                                `[data-text="${holder.path}/${index + 1}"]`,
                            ),
                        ]),
                );

                if (text) {
                    writing.open(text, id);
                }
            }
        },
        [catalogue, change, elements, latest, onLeave, onLost, writing],
    );

    const tools: CanvasTools = useMemo(
        () => ({
            catalogue,
            elements,
            writing,
            finish,
            write: (id, path, text, session) =>
                change(
                    t('Write'),
                    (doc) => ({
                        ...doc,
                        blocks: setProps(doc.blocks, id, (props) =>
                            valueAt(props, path) === text
                                ? props
                                : (withValue(
                                      props,
                                      path,
                                      text,
                                  ) as typeof props),
                        ),
                    }),
                    // However long the author thinks, one text is one step.
                    { key: `write/${session}`, at: 0 },
                ),
            read: (id, path) => {
                const text = valueAt(
                    locate(latest.current.blocks, id)?.block.props,
                    path,
                );

                return typeof text === 'string' ? text : '';
            },
        }),
        [catalogue, change, elements, finish, latest, writing],
    );

    return { tools, finish };
}
