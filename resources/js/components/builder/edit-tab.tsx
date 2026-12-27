import { CircleHelp, CopyPlus, Ellipsis, Plus, Trash2 } from 'lucide-react';
import { useRef } from 'react';
import type { ComponentProps } from 'react';
import { blockLook, firstSentence } from '@/components/blocks/block-groups';
import { ObjectFields } from '@/components/blocks/field';
import { forPeople } from '@/components/blocks/schema';
import { typeOf } from '@/components/blocks/tree';
import type {
    BlockErrors,
    BlockInstance,
    BlockType,
} from '@/components/blocks/tree';
import { textIn } from '@/components/builder/document';
import { IconButton } from '@/components/icon-button';
import { useRoot } from '@/components/builder/root';
import { SegmentButton, Segments } from '@/components/builder/segments';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { msg, t } from '@/lib/t';

export type EditPart = 'content' | 'style';

/** Whether a prop is about how a block looks: a choice that can be left out. One that must be made says what the block is. */
export const partOfProp = (
    type: BlockType | undefined,
    name: string,
): EditPart => {
    const schema = type?.props.properties?.[name];

    return (schema?.enum && !type?.props.required?.includes(name)) ||
        name === 'collapse'
        ? 'style'
        : 'content';
};

/** Props that do nothing where the block is. One that has a value is shown, to be taken away. */
const isIdle = (
    name: string,
    { props }: BlockInstance,
    parent: BlockInstance | undefined,
) =>
    props[name] === undefined &&
    ((/^(column|row)Span$/.test(name) && parent?.type !== 'core/grid') ||
        (name === 'position' && (props.width ?? 'auto') === 'auto'));

/** What the selected block says and how it looks. */
export function EditTab({
    block,
    parent,
    type,
    errors,
    catalogue,
    part,
    onPart,
    onChange,
    onSlot,
    onSelect,
    onAddInside,
    onMenu,
    onDuplicate,
    onDelete,
}: {
    block: BlockInstance;
    parent: BlockInstance | undefined;
    type: BlockType | undefined;
    errors: BlockErrors;
    catalogue: BlockType[];
    part: EditPart;
    onPart: (part: EditPart) => void;
    /** "arranged" is the list of which an item was added, removed or moved. */
    onChange: ComponentProps<typeof ObjectFields>['onChange'];
    /** Put the block in another place of the one around it. */
    onSlot: (slot: string | undefined) => void;
    /** Go to a block that is inside it. */
    onSelect: (id: string) => void;
    onAddInside: () => void;
    /** Everything else, in a menu under the button. */
    onMenu: (button: HTMLElement) => void;
    onDuplicate: () => void;
    onDelete: () => void;
}) {
    const root = useRoot();
    const more = useRef<HTMLButtonElement>(null);
    const title = type?.title ?? block.type;
    const Icon = blockLook(block.type).icon;
    const names = Object.keys(type?.props.properties ?? {}).filter(
        (name) => !isIdle(name, block, parent),
    );
    const of = (wanted: EditPart) =>
        names.filter((name) => partOfProp(type, name) === wanted);
    const slots = typeOf(catalogue, parent?.type ?? '')?.drawing?.slots ?? [];
    const isHolder = (type?.children.length ?? 0) > 0;
    const parts = (['content', 'style'] as const).filter(
        (wanted) => of(wanted).length > 0 || (wanted === 'content' && isHolder),
    );
    const shown = parts.includes(part) ? part : parts[0];
    const isWrong = (wanted: EditPart) =>
        of(wanted).some((name) =>
            Object.keys(errors).some((path) =>
                `${path}/`.startsWith(`/props/${name}/`),
            ),
        );

    return (
        <section aria-label={t(':title settings', { title })}>
            <div className="px-4 pt-4 pb-3">
                <div className="flex items-center gap-2">
                    <Icon aria-hidden="true" className="size-4 shrink-0" />
                    <h2 className="min-w-0 truncate text-base/6 font-semibold">
                        {title}
                    </h2>
                    {type && (
                        <IconButton
                            label={t('About this block')}
                            tip={[
                                firstSentence(type.description),
                                type.data &&
                                    t(
                                        'Its content comes from the site and updates by itself.',
                                    ),
                            ]
                                .filter(Boolean)
                                .join(' ')}
                            className="-mx-1 text-muted-foreground md:size-6"
                        >
                            <CircleHelp className="size-3.5" />
                        </IconButton>
                    )}
                    <div className="ml-auto flex md:[&_button]:size-8">
                        <IconButton
                            label={t('Duplicate')}
                            onClick={onDuplicate}
                        >
                            <CopyPlus />
                        </IconButton>
                        <IconButton label={t('Delete')} onClick={onDelete}>
                            <Trash2 />
                        </IconButton>
                        <IconButton
                            label={t('More')}
                            onClick={() => onMenu(more.current!)}
                            ref={more}
                        >
                            <Ellipsis />
                        </IconButton>
                    </div>
                </div>
            </div>

            {parts.length > 1 && (
                <Segments label={t('Settings of the block')} isLine>
                    {parts.map((wanted) => (
                        <SegmentButton
                            key={wanted}
                            isLine
                            active={wanted === shown}
                            onClick={() => onPart(wanted)}
                        >
                            {t(wanted === 'content' ? 'Content' : 'Style')}
                            {isWrong(wanted) && (
                                <span className="size-1.5 rounded-full bg-danger">
                                    <span className="sr-only">
                                        {t('has errors')}
                                    </span>
                                </span>
                            )}
                        </SegmentButton>
                    ))}
                </Segments>
            )}

            <div data-fields="" className="space-y-5 p-4">
                {slots.length > 1 && (shown ?? 'content') === 'content' && (
                    <ObjectFields
                        schema={{
                            type: 'object',
                            required: ['slot'],
                            properties: {
                                slot: {
                                    type: 'string',
                                    title: msg('Place'),
                                    description: msg(
                                        'Where the block goes in the one around it.',
                                    ),
                                    enum: slots,
                                },
                            },
                        }}
                        value={{
                            slot: slots.includes(block.slot ?? '')
                                ? (block.slot ?? '')
                                : slots[0],
                        }}
                        path=""
                        errors={errors}
                        onChange={({ slot }) =>
                            onSlot(slot === '' ? undefined : (slot as string))
                        }
                    />
                )}
                {isHolder && (shown ?? 'content') === 'content' && (
                    <Children
                        blocks={block.children}
                        catalogue={catalogue}
                        onSelect={onSelect}
                        onAdd={onAddInside}
                    />
                )}
                {Object.entries(errors)
                    .filter(
                        ([path]) =>
                            !path.startsWith('/props/') &&
                            (path !== '/slot' || slots.length < 2),
                    )
                    .map(([path, message]) => (
                        <InputError key={path} message={message} />
                    ))}
                {!type && (
                    <p className="text-sm/6 text-muted-foreground">
                        {t(
                            root === 'page'
                                ? 'This block is not installed, or its module is off. Install it or turn the module on, or delete it from the page.'
                                : root === 'header'
                                  ? 'This block is not installed, or its module is off. Install it or turn the module on, or delete it from the header.'
                                  : 'This block is not installed, or its module is off. Install it or turn the module on, or delete it from the footer.',
                        )}
                    </p>
                )}
                {type && names.length === 0 && !isHolder && (
                    <p className="text-sm/6 text-muted-foreground">
                        {t('This block has no settings.')}
                    </p>
                )}
                {type && (
                    <ObjectFields
                        // The fields of another block hold no state of this one.
                        key={block.id}
                        schema={forPeople(type.props)}
                        value={block.props}
                        path="/props"
                        errors={errors}
                        hasManyPresses={type.kind === 'markup'}
                        only={(name) =>
                            shown !== undefined && of(shown).includes(name)
                        }
                        onChange={onChange}
                    />
                )}
            </div>
        </section>
    );
}

/** The blocks inside a container: a way to them for who does not find them on the page. */
const Children = ({
    blocks,
    catalogue,
    onSelect,
    onAdd,
}: {
    blocks: BlockInstance[];
    catalogue: BlockType[];
    onSelect: (id: string) => void;
    onAdd: () => void;
}) => (
    <div className="space-y-2">
        <h3 className="text-sm/5 font-medium">
            {t(blocks.length > 0 ? 'Blocks inside' : 'Nothing inside yet')}
        </h3>
        {blocks.length > 0 && (
            <ul className="-mx-2">
                {blocks.map((block) => {
                    const Icon = blockLook(block.type).icon;

                    return (
                        <li key={block.id}>
                            <button
                                type="button"
                                onClick={() => onSelect(block.id)}
                                className="flex min-h-8 w-full items-center gap-2 rounded-md px-2 text-left text-sm/5 outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 max-md:min-h-10"
                            >
                                <Icon
                                    aria-hidden="true"
                                    className="size-3.5 shrink-0 text-muted-foreground"
                                />
                                <span className="shrink-0 font-medium">
                                    {typeOf(catalogue, block.type)?.title ??
                                        block.type}
                                </span>
                                <span className="truncate text-muted-foreground">
                                    {textIn(block, catalogue)}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        )}
        <Button variant="outline" size="sm" onClick={onAdd}>
            <Plus aria-hidden="true" /> {t('Add a block inside')}
        </Button>
    </div>
);
