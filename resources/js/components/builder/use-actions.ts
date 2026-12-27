import { CircleCheck } from 'lucide-react';
import { createElement } from 'react';
import { flushSync } from 'react-dom';
import { toast } from 'sonner';
import {
    copyOf,
    insertAt,
    locate,
    remove,
    typeOf,
} from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import {
    fitting,
    hold,
    pasteSpot,
    separate,
    styleOf,
    useHeld,
    withStyle,
} from '@/components/builder/clipboard';
import {
    losesSection,
    movesOf,
    moveTo,
    place,
    positionOf,
    setProps,
} from '@/components/builder/document';
import type { Spot } from '@/components/builder/document';
import { glide } from '@/components/builder/glide';
import type { Scene } from '@/components/builder/glide';
import type { Root } from '@/components/builder/root';
import type { useBuilder } from '@/components/builder/use-builder';
import { t } from '@/lib/t';

/** Say that something is gone, with a way to take it back. */
export const undoable = (text: string, onUndo: () => void) =>
    toast.success(text, {
        duration: 6000,
        icon: createElement(CircleCheck, { className: 'size-4' }),
        action: { label: t('Undo'), onClick: onUndo },
    });

/** A move that took the section away too: the button takes both back. */
export const sayGone = (title: string, onUndo: () => void) =>
    undoable(
        t(':title moved, and its empty section removed', { title }),
        onUndo,
    );

/** What can be done to the blocks. The bar, the menu, the keys and the panel all call these, on the selected block. */
export function useActions({
    builder: { doc, selected, change },
    catalogue,
    root,
    scene,
    say,
    onUndo,
    onReveal,
}: {
    builder: ReturnType<typeof useBuilder>;
    catalogue: BlockType[];
    root: Root;
    /** What moves when the page changes. */
    scene: () => Scene;
    /** To who does not see the page. */
    say: (text: string) => void;
    onUndo: () => void;
    /** Bring a block into sight. */
    onReveal: (id: string) => void;
}) {
    const held = useHeld();
    const { blocks } = doc;
    const isBlank = doc.layout === 'blank';
    const found = selected === null ? undefined : locate(blocks, selected);
    const block = found?.block;
    const type = block && typeOf(catalogue, block.type);
    const titleOf = ({ type }: { type: string }) =>
        typeOf(catalogue, type)?.title ?? type;

    /** Change the blocks, and let them slide to where they go. */
    const act = (
        label: string,
        edit: (blocks: BlockInstance[]) => BlockInstance[],
        select?: string | null,
        /** The block that passes over the others. */
        over?: string,
    ) =>
        glide(
            scene(),
            () =>
                flushSync(() =>
                    change(
                        label,
                        (doc) => ({ ...doc, blocks: edit(doc.blocks) }),
                        { select },
                    ),
                ),
            { over },
        );

    /** Put a new block on the page, and select it. */
    const insert = (block: BlockInstance, spot: Spot, label: string) => {
        act(
            label,
            (blocks) => place(blocks, block, spot, catalogue, root, isBlank),
            block.id,
        );
        onReveal(block.id);
        say(t(':title added', { title: titleOf(block) }));
    };

    const moved = (after: BlockInstance[], label: string) => {
        if (block) {
            act(label, () => after, undefined, block.id);
            onReveal(block.id);
            say(
                t('Moved: :place', {
                    place: positionOf(after, block.id, catalogue, root),
                }),
            );

            if (losesSection(blocks, after)) {
                sayGone(titleOf(block), onUndo);
            }
        }
    };

    const moveIt = (spot: Spot) => {
        if (!block) {
            return;
        }

        const after = moveTo(blocks, block.id, spot, catalogue, root, isBlank);

        if (after === blocks) {
            toast.info(t('It is there already.'));
        } else {
            moved(after, t('Move :title', { title: titleOf(block) }));
        }
    };

    const copy = () => {
        if (block) {
            hold({ block });
            toast.info(t(':title copied', { title: titleOf(block) }));
        }
    };

    const removeIt = () => {
        if (!block) {
            return;
        }

        // The parent, and never the next one: another press of the key would delete that too.
        act(
            t('Delete :title', { title: titleOf(block) }),
            (blocks) => remove(blocks, block.id),
            found?.parent?.id ?? null,
        );
        undoable(t(':title deleted', { title: titleOf(block) }), onUndo);
    };

    const pasteAt =
        held.block && pasteSpot(blocks, selected, held.block, catalogue, root);

    return {
        act,
        insert,
        moved,
        moveIt,
        copy,
        remove: removeIt,
        cut: () => {
            if (block) {
                hold({ block });
                removeIt();
            }
        },
        duplicate: () => {
            if (!block || !found) {
                return;
            }

            const { parent, index } = found;
            const copy = copyOf(block);
            act(
                t('Duplicate :title', { title: titleOf(block) }),
                (blocks) => insertAt(blocks, parent?.id, index + 1, copy),
                copy.id,
            );
            onReveal(copy.id);
            say(t(':title duplicated', { title: titleOf(block) }));
        },
        paste: held.block
            ? () => {
                  const { block: copied } = held;

                  if (!copied) {
                      return;
                  }

                  if (pasteAt) {
                      insert(
                          copyOf(copied),
                          pasteAt,
                          t('Paste :title', { title: titleOf(copied) }),
                      );
                  } else {
                      toast.error(
                          found?.parent
                              ? t(':holder does not take :title.', {
                                    holder: titleOf(found.parent),
                                    title: titleOf(copied),
                                })
                              : t('This block does not take :title.', {
                                    title: titleOf(copied),
                                }),
                      );
                  }
              }
            : undefined,
        pastesInside: pasteAt !== undefined && pasteAt.parentId === selected,
        copyStyle:
            block && type && Object.keys(styleOf(block, type)).length > 0
                ? () => {
                      hold({ style: styleOf(block, type) });
                      toast.info(
                          t('Style of :title copied', {
                              title: titleOf(block),
                          }),
                      );
                  }
                : undefined,
        pasteStyle:
            block && type && held.style && fitting(held.style, type).length > 0
                ? () => {
                      const style = held.style!;
                      act(
                          t('Paste style on :title', { title: titleOf(block) }),
                          (blocks) =>
                              setProps(blocks, block.id, (props) =>
                                  withStyle(props, style, type),
                              ),
                      );
                      toast.info(t('Style pasted'));
                  }
                : undefined,
        separate:
            block && type?.tree
                ? () => {
                      const made = separate(
                          blocks,
                          block.id,
                          catalogue,
                          root,
                          isBlank,
                      );

                      if (made) {
                          act(
                              t('Separate :title', { title: titleOf(block) }),
                              () => made.blocks,
                              made.id,
                          );
                          undoable(
                              t(
                                  root === 'page'
                                      ? ':title is now separate blocks, on this page only'
                                      : root === 'header'
                                        ? ':title is now separate blocks, in this header only'
                                        : ':title is now separate blocks, in this footer only',
                                  { title: titleOf(block) },
                              ),
                              onUndo,
                          );
                      }
                  }
                : undefined,
        moves: block && movesOf(blocks, block.id, catalogue, root, isBlank),
    };
}
