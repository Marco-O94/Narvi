import {
    ArrowDown,
    ArrowUp,
    Columns2,
    Columns3,
    GripVertical,
    LayoutGrid,
    PanelRight,
    RectangleHorizontal,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { Announcer } from '@/components/builder/announcer';
import { SegmentButton, Segments } from '@/components/builder/segments';
import { componentIcon } from '@/components/dashboard/components';
import { dragCard } from '@/components/dashboard/drag';
import {
    placed,
    placeOf,
    put,
    reshape,
    step,
    without,
} from '@/components/dashboard/layout';
import type { Draft, Section, Shape } from '@/components/dashboard/layout';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Columns, Page, PageHeader } from '@/components/page';
import { IconButton } from '@/components/icon-button';
import { Refusal } from '@/components/refusal';
import { SaveErrors } from '@/components/save-errors';
import { TitleIcon } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { msg, t } from '@/lib/t';
import { cn } from '@/lib/utils';
import { update } from '@/routes/admin/dashboard';

export type Customisable = {
    /** All that can be on the dashboard, those of the modules that are on included, and those already there whose module is off. */
    components: {
        name: string;
        title: string;
        description: string;
        /** Of the module, when it is not one of the core. */
        icon: string | null;
    }[];
    default: Section[];
    maxSections: number;
    revision: number;
};

const shapes: (Shape & { label: string; icon: LucideIcon })[] = [
    {
        columns: 1,
        wide: false,
        label: msg('1 column'),
        icon: RectangleHorizontal,
    },
    { columns: 2, wide: false, label: msg('2 columns'), icon: Columns2 },
    {
        columns: 2,
        wide: true,
        label: msg('2 columns, the first wider'),
        icon: PanelRight,
    },
    { columns: 3, wide: false, label: msg('3 columns'), icon: Columns3 },
];

/** The [data-column] of the components that are not on the dashboard. */
const REST = 'rest';

let last = 0;
const draftOf = (section: Section): Draft => ({ ...section, id: ++last });

/** What is sent and compared: without the ids. */
const plain = (sections: Section[]) =>
    sections.map(({ columns, wide }) => ({ columns, wide: Boolean(wide) }));

/** Where the dashboard is changed: sections of one, two or three columns, and in them the components of a closed list. */
export function Customise({
    sections: saved,
    options: { components, default: start, maxSections, revision },
    onClose,
}: {
    sections: Section[];
    options: Customisable;
    onClose: () => void;
}) {
    const form = useForm(() => ({
        sections: saved.map(draftOf),
        revision,
    }));
    const { sections } = form.data;
    const errors = form.errors as Record<string, string>;
    const [said, setSaid] = useState({ text: '', count: 0 });
    const guard = useUnsavedChanges(
        JSON.stringify(plain(sections)) !== JSON.stringify(plain(saved)),
    );

    // The button that opened this is gone.
    useEffect(() => {
        document
            .querySelector<HTMLElement>('main[tabindex]')
            ?.focus({ preventScroll: true });
    }, []);

    /** "focus" is the button that was pressed: what it is on may have been drawn again somewhere else. */
    const change = (next: Draft[], text: string, focus?: string) => {
        flushSync(() => {
            form.setData('sections', next);
            setSaid(({ count }) => ({ text, count: count + 1 }));
        });

        if (focus) {
            document.querySelector<HTMLElement>(focus)?.focus();
        }
    };

    const titleOf = (name: string) => {
        const found = components.find((component) => component.name === name);

        return found ? t(found.title) : name;
    };

    const say = (next: Draft[], name: string) => {
        const { section, column, index } = placeOf(next, name)!;
        const { columns } = next[section];

        return t(
            ':title: section :section, column :column of :columns, place :place of :places.',
            {
                title: titleOf(name),
                section: section + 1,
                column: column + 1,
                columns: columns.length,
                place: index + 1,
                places: columns[column].length,
            },
        );
    };

    const remove = (name: string) =>
        change(
            without(sections, name),
            t(':title is no longer on the dashboard.', {
                title: titleOf(name),
            }),
        );

    // The layout can change between the press on a grip and the drop.
    const drop = useRef<(name: string, column: string, index: number) => void>(
        () => {},
    );
    useEffect(() => {
        drop.current = (name, target, index) => {
            const [id, column] = target.split('-').map(Number);
            const section = sections.findIndex((other) => other.id === id);

            if (target === REST) {
                if (placeOf(sections, name)) {
                    remove(name);
                }
            } else if (section >= 0) {
                const next = put(sections, name, { section, column, index });
                change(next, say(next, name));
            }
        };
    });
    const grip = (name: string) => (
        // Not a button: the keyboard moves a component with the arrows beside it, or adds it.
        <span
            aria-hidden="true"
            title={t('Drag to move')}
            onPointerDown={(event) =>
                dragCard(event, (column, index) =>
                    drop.current(name, column, index),
                )
            }
            className="grid h-8 w-6 shrink-0 cursor-grab touch-none place-items-center text-muted-foreground select-none hover:text-foreground pointer-coarse:w-8"
        >
            <GripVertical className="size-4" />
        </span>
    );

    const add = (name: string) => {
        const target = sections.length - 1;
        const sizes = sections[target].columns.map(({ length }) => length);
        const next = put(sections, name, {
            section: target,
            column: sizes.indexOf(Math.min(...sizes)),
            index: Infinity,
        });
        change(next, say(next, name));
    };

    const moveSection = (index: number, by: -1 | 1) => {
        const { id } = sections[index];
        change(
            sections
                .toSpliced(index, 1)
                .toSpliced(index + by, 0, sections[index]),
            t('Section :from is now section :to of :total.', {
                from: index + 1,
                to: index + 1 + by,
                total: sections.length,
            }),
            `[data-section="${id}"] > div > [data-move="${by}"]`,
        );
    };

    const save = () => {
        form.transform((data) => ({ ...data, sections: plain(data.sections) }));
        form.submit(update(), { preserveScroll: true, onSuccess: onClose });
    };

    const isFull = sections.length >= maxSections;
    const shown = new Set(placed(sections));
    const rest = components.filter(({ name }) => !shown.has(name));

    return (
        <>
            <Page>
                <PageHeader
                    sticky
                    title={t('Customise')}
                    description={t(
                        'Everybody who uses the panel sees the same dashboard.',
                    )}
                    actions={
                        <>
                            <Button variant="outline" onClick={onClose}>
                                {t('Cancel')}
                            </Button>
                            <Button onClick={save} disabled={form.processing}>
                                {t('Save')}
                            </Button>
                        </>
                    }
                />

                {errors.revision ? (
                    <SaveErrors errors={errors} />
                ) : (
                    <Refusal title={t('Not saved')} errors={errors} />
                )}

                <Columns
                    aside={
                        // Not a SectionCard, which would cut a card that is dragged out of it.
                        <section
                            aria-labelledby={REST}
                            className="space-y-4 rounded-lg border bg-card p-5 shadow-card"
                        >
                            <h2
                                id={REST}
                                className="flex items-start gap-2 text-base/6 font-semibold"
                            >
                                <TitleIcon icon={LayoutGrid} />
                                {t('Not on the dashboard')}
                            </h2>
                            <div
                                data-column={REST}
                                className="min-h-16 rounded-md data-aim:bg-accent"
                            >
                                <AnimatedList className="space-y-2">
                                    {rest.map(
                                        ({
                                            name,
                                            title,
                                            description,
                                            icon,
                                        }) => (
                                            <Card
                                                key={name}
                                                name={name}
                                                title={t(title)}
                                                icon={componentIcon(name, icon)}
                                                grip={grip(name)}
                                            >
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            aria-label={t(
                                                                'Add :what',
                                                                {
                                                                    what: t(
                                                                        title,
                                                                    ),
                                                                },
                                                            )}
                                                            onClick={() =>
                                                                add(name)
                                                            }
                                                        >
                                                            {t('Add')}
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>
                                                        {t(description)}
                                                    </TooltipContent>
                                                </Tooltip>
                                            </Card>
                                        ),
                                    )}
                                </AnimatedList>
                                {rest.length === 0 && (
                                    <p className="py-4 text-sm/6 text-muted-foreground">
                                        {t('Everything is on the dashboard.')}
                                    </p>
                                )}
                            </div>
                        </section>
                    }
                >
                    <AnimatedList ordered className="space-y-4">
                        {sections.map((section, index) => (
                            <AnimatedItem
                                key={section.id}
                                data-section={section.id}
                                className="rounded-lg border bg-card shadow-card"
                            >
                                <div className="flex flex-wrap items-center gap-1 border-b px-3 py-2">
                                    <h2 className="mr-auto text-sm/6 font-semibold max-sm:w-full">
                                        {t('Section :number', {
                                            number: index + 1,
                                        })}
                                    </h2>
                                    <Segments
                                        label={t('Columns of section :number', {
                                            number: index + 1,
                                        })}
                                    >
                                        {shapes.map(
                                            ({
                                                label,
                                                icon: Icon,
                                                ...shape
                                            }) => (
                                                <SegmentButton
                                                    key={label}
                                                    label={t(label)}
                                                    active={
                                                        section.columns
                                                            .length ===
                                                            shape.columns &&
                                                        Boolean(
                                                            section.wide,
                                                        ) === shape.wide
                                                    }
                                                    onClick={() =>
                                                        change(
                                                            sections.with(
                                                                index,
                                                                reshape(
                                                                    section,
                                                                    shape,
                                                                ),
                                                            ),
                                                            t(
                                                                'Section :number has :columns.',
                                                                {
                                                                    number:
                                                                        index +
                                                                        1,
                                                                    columns:
                                                                        t(
                                                                            label,
                                                                        ),
                                                                },
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Icon aria-hidden="true" />
                                                </SegmentButton>
                                            ),
                                        )}
                                    </Segments>
                                    <MoveButtons
                                        what={t('section :number', {
                                            number: index + 1,
                                        })}
                                        isFirst={index === 0}
                                        isLast={index === sections.length - 1}
                                        onMove={(by) => moveSection(index, by)}
                                    />
                                    <CardButton
                                        label={t('Remove section :number', {
                                            number: index + 1,
                                        })}
                                        // The dashboard has at least one.
                                        disabled={sections.length === 1}
                                        onClick={() =>
                                            change(
                                                sections.toSpliced(index, 1),
                                                t(
                                                    'Section :number removed. What was in it is no longer on the dashboard.',
                                                    { number: index + 1 },
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </CardButton>
                                </div>
                                <div className="flex flex-col gap-3 p-3 md:flex-row">
                                    {section.columns.map((names, column) => (
                                        <div
                                            // Columns have no identity of their own.
                                            // eslint-disable-next-line react/no-array-index-key
                                            key={column}
                                            role="group"
                                            aria-label={t(
                                                'Section :number, column :column of :columns',
                                                {
                                                    number: index + 1,
                                                    column: column + 1,
                                                    columns:
                                                        section.columns.length,
                                                },
                                            )}
                                            data-column={`${section.id}-${column}`}
                                            className={cn(
                                                'min-h-20 min-w-0 rounded-md border border-dashed p-2 data-aim:bg-accent md:flex-1',
                                                names.length === 0
                                                    ? 'border-input'
                                                    : 'border-transparent bg-muted/50',
                                                section.wide &&
                                                    column === 0 &&
                                                    'md:flex-2',
                                            )}
                                        >
                                            <AnimatedList className="space-y-2">
                                                {names.map((name) => {
                                                    const title = titleOf(name);

                                                    return (
                                                        <Card
                                                            key={name}
                                                            name={name}
                                                            title={title}
                                                            icon={componentIcon(
                                                                name,
                                                                components.find(
                                                                    (other) =>
                                                                        other.name ===
                                                                        name,
                                                                )?.icon ?? null,
                                                            )}
                                                            grip={grip(name)}
                                                        >
                                                            <MoveButtons
                                                                what={title}
                                                                isFirst={
                                                                    !step(
                                                                        sections,
                                                                        name,
                                                                        -1,
                                                                    )
                                                                }
                                                                isLast={
                                                                    !step(
                                                                        sections,
                                                                        name,
                                                                        1,
                                                                    )
                                                                }
                                                                onMove={(
                                                                    by,
                                                                ) => {
                                                                    const to =
                                                                        step(
                                                                            sections,
                                                                            name,
                                                                            by,
                                                                        )!;
                                                                    const next =
                                                                        put(
                                                                            sections,
                                                                            name,
                                                                            to,
                                                                        );
                                                                    change(
                                                                        next,
                                                                        say(
                                                                            next,
                                                                            name,
                                                                        ),
                                                                        `[data-column="${next[to.section].id}-${to.column}"] [data-card="${name}"] [data-move="${by}"]`,
                                                                    );
                                                                }}
                                                            />
                                                            <CardButton
                                                                label={t(
                                                                    'Remove :what',
                                                                    {
                                                                        what: title,
                                                                    },
                                                                )}
                                                                onClick={() =>
                                                                    remove(name)
                                                                }
                                                            >
                                                                <X />
                                                            </CardButton>
                                                        </Card>
                                                    );
                                                })}
                                            </AnimatedList>
                                            {names.length === 0 && (
                                                <p className="p-2 text-sm/6 text-muted-foreground">
                                                    {t(
                                                        'Empty: drag a component here.',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </AnimatedItem>
                        ))}
                    </AnimatedList>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            disabled={isFull}
                            onClick={() =>
                                change(
                                    [...sections, draftOf({ columns: [[]] })],
                                    t('Section :number added, with 1 column.', {
                                        number: sections.length + 1,
                                    }),
                                )
                            }
                        >
                            {t('Add a section')}
                        </Button>
                        <Button
                            variant="ghost"
                            onClick={() =>
                                change(
                                    start.map(draftOf),
                                    t(
                                        'The default layout is back. Save to keep it.',
                                    ),
                                )
                            }
                        >
                            {t('Reset to the default')}
                        </Button>
                        {isFull && (
                            <p className="text-sm/6 text-muted-foreground">
                                {t(':count sections are the most that fit.', {
                                    count: maxSections,
                                })}
                            </p>
                        )}
                    </div>
                </Columns>
                <Announcer said={said} />
            </Page>
            {guard}
        </>
    );
}

/** A component, by its name only: what it shows is on the dashboard. */
function Card({
    name,
    title,
    icon: Icon,
    grip,
    children,
    ...item
}: {
    name: string;
    title: string;
    icon: LucideIcon;
    grip: ReactNode;
    /** Its buttons. */
    children: ReactNode;
}) {
    return (
        <AnimatedItem
            {...item}
            data-card={name}
            className="flex flex-wrap items-center gap-x-1 rounded-md border bg-background p-1.5 data-dragged:pointer-events-none data-dragged:relative data-dragged:z-20 data-dragged:shadow-floating data-[aim=after]:shadow-[0_4px_0_-1px_var(--ring)] data-[aim=before]:shadow-[0_-4px_0_-1px_var(--ring)]"
        >
            {grip}
            <div className="flex min-w-0 flex-1 basis-28 items-center gap-2 py-1">
                <Icon
                    aria-hidden="true"
                    className="size-4 shrink-0 text-muted-foreground"
                />
                <p className="min-w-0 text-sm/5 font-medium wrap-anywhere">
                    {title}
                </p>
            </div>
            <div className="ml-auto flex shrink-0 items-center">{children}</div>
        </AnimatedItem>
    );
}

function MoveButtons({
    what,
    isFirst,
    isLast,
    onMove,
}: {
    what: string;
    isFirst: boolean;
    isLast: boolean;
    onMove: (by: -1 | 1) => void;
}) {
    return (
        <>
            <CardButton
                data-move={-1}
                label={t('Move :what up', { what })}
                disabled={isFirst}
                onClick={() => onMove(-1)}
            >
                <ArrowUp />
            </CardButton>
            <CardButton
                data-move={1}
                label={t('Move :what down', { what })}
                disabled={isLast}
                onClick={() => onMove(1)}
            >
                <ArrowDown />
            </CardButton>
        </>
    );
}

const CardButton = (
    props: ComponentProps<typeof IconButton> & { 'data-move'?: number },
) => (
    <IconButton
        {...props}
        className="size-8 text-muted-foreground pointer-coarse:size-10"
    />
);
