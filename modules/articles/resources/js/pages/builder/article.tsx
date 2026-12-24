import { useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { Group } from '@/components/builder/group';
import type { ModulePartProps } from '@/components/builder/module-parts';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DetailSheet } from '@/components/detail-sheet';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { SaveErrors } from '@/components/save-errors';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Named = { id: number; name: string };

type Fields = {
    author_id: number | null;
    /** These three as YYYY-MM-DD. */
    published_on: string | null;
    updated_on: string | null;
    reviewed_on: string | null;
    reviewer_id: number | null;
    sources: { title: string; url: string }[];
    categories: number[];
    /** 0 for a page that is not an article. */
    revision: number;
};

export type ArticleProps = {
    /** Null for a page that is not an article. */
    article: Fields | null;
    authors: (Named & { picture: string | null })[];
    categories: Named[];
    address: string;
    authorsUrl: string;
    categoriesUrl: string;
};

const none: Fields = {
    author_id: null,
    published_on: null,
    updated_on: null,
    reviewed_on: null,
    reviewer_id: null,
    sources: [],
    categories: [],
    revision: 0,
};

/** A day has no time zone: the one of the browser could show the day before. */
const written = (day: string) =>
    new Date(day).toLocaleDateString('en', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });

/** In the Page tab of the builder: what the page has more when it is an article. */
export default function Article({
    article,
    authors,
    categories,
    address,
    authorsUrl,
    categoriesUrl,
    onDirty,
}: ArticleProps & ModulePartProps) {
    const [open, setOpen] = useState(false);
    // Not the prop: a refused save brings the article as it is now, and what is open here is still based on the old one.
    const [stored, setStored] = useState(article ?? none);
    const [data, setData] = useState(stored);
    const saving = useForm({});
    const add = useRef<HTMLButtonElement>(null);
    const errors = saving.errors as Record<string, string>;
    const isDirty = JSON.stringify(data) !== JSON.stringify(stored);
    const current = article ?? none;

    // Saved here, or changed when the page became public.
    if (!isDirty && JSON.stringify(current) !== JSON.stringify(stored)) {
        setStored(current);
        setData(current);
    }

    useEffect(() => onDirty(isDirty), [isDirty, onDirty]);

    const change = (values: Partial<Fields>) =>
        setData((data) => ({ ...data, ...values }));

    const save = () => {
        saving.transform(() => data);
        saving.put(address, {
            preserveScroll: true,
            onSuccess: () => {
                // Both, because the new props may be in place already: nothing is left to save, so what the server stored
                // takes their place.
                setStored(data);
                setData(data);
                setOpen(false);
            },
        });
    };

    const day = (
        name: 'published_on' | 'updated_on' | 'reviewed_on',
        label: string,
        hint: string,
    ) => (
        <FieldRow
            id={`article-${name}`}
            label={label}
            hint={hint}
            error={errors[name]}
        >
            {(control) => (
                <Input
                    {...control}
                    type="date"
                    value={data[name] ?? ''}
                    onChange={({ target }) =>
                        change({ [name]: target.value || null })
                    }
                />
            )}
        </FieldRow>
    );

    const person = (
        name: 'author_id' | 'reviewer_id',
        label: string,
        empty: string,
        hint: string,
    ) => (
        <FieldRow
            id={`article-${name}`}
            label={label}
            hint={hint}
            error={errors[name]}
        >
            {(control) => (
                <Select
                    value={String(data[name] ?? 'none')}
                    onValueChange={(id) =>
                        change({
                            [name]: id === 'none' ? null : Number(id),
                            // Nobody reviewed it on that day.
                            ...(name === 'reviewer_id' &&
                                id === 'none' && { reviewed_on: null }),
                        })
                    }
                >
                    <SelectTrigger {...control} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{empty}</SelectItem>
                        {authors.map(({ id, name }) => (
                            <SelectItem key={id} value={String(id)}>
                                {name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FieldRow>
    );

    const setSource = (
        index: number,
        values: Partial<Fields['sources'][number]>,
    ) =>
        change({
            sources: data.sources.map((source, at) =>
                at === index ? { ...source, ...values } : source,
            ),
        });

    const removeSource = (index: number) => {
        flushSync(() =>
            change({ sources: data.sources.filter((_, at) => at !== index) }),
        );

        // The last button of the list is gone, and the focus with it.
        if (index === data.sources.length - 1) {
            add.current?.focus();
        }
    };

    const author = authors.find(({ id }) => id === stored.author_id);
    const reviewer = authors.find(({ id }) => id === stored.reviewer_id);
    const chosen = categories
        .filter(({ id }) => stored.categories.includes(id))
        .map(({ name }) => name)
        .join(', ');
    const isArticle = stored.revision > 0;

    return (
        <Group
            title="Article"
            summary={
                isArticle
                    ? [author?.name ?? 'No author yet', chosen]
                          .filter(Boolean)
                          .join(', ')
                    : 'Not an article'
            }
            note={isDirty && 'You have changes here that are not saved.'}
            startsOpen={isArticle}
        >
            {isArticle ? (
                <dl className="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-x-3 gap-y-2 wrap-anywhere [&>dt]:text-muted-foreground">
                    <dt>Author</dt>
                    <dd className="flex items-center gap-2">
                        {author?.picture && (
                            <img
                                src={author.picture}
                                alt=""
                                className="size-5 shrink-0 rounded-full object-cover"
                            />
                        )}
                        {author?.name ?? 'Nobody yet'}
                    </dd>
                    <dt>Published</dt>
                    <dd>
                        {stored.published_on
                            ? written(stored.published_on)
                            : 'Not yet'}
                    </dd>
                    {stored.updated_on && (
                        <>
                            <dt>Updated</dt>
                            <dd>{written(stored.updated_on)}</dd>
                        </>
                    )}
                    {(stored.reviewed_on || reviewer) && (
                        <>
                            <dt>Reviewed</dt>
                            <dd>
                                {stored.reviewed_on &&
                                    written(stored.reviewed_on)}{' '}
                                {reviewer && (
                                    <span className="text-muted-foreground">
                                        by {reviewer.name}
                                    </span>
                                )}
                            </dd>
                        </>
                    )}
                    {stored.sources.length > 0 && (
                        <>
                            <dt>Sources</dt>
                            <dd className="tabular-nums">
                                {stored.sources.length}
                            </dd>
                        </>
                    )}
                    {chosen && (
                        <>
                            <dt>
                                {stored.categories.length > 1
                                    ? 'Categories'
                                    : 'Category'}
                            </dt>
                            <dd>{chosen}</dd>
                        </>
                    )}
                </dl>
            ) : (
                <p className="text-pretty text-muted-foreground">
                    For a page that somebody wrote: say who, when, and where its
                    facts come from.
                </p>
            )}

            <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                <DetailSheet
                    open={open}
                    onOpenChange={setOpen}
                    title="Article"
                    description="Visitors and search engines can read all of this. It is saved apart from the page, and on a public page it changes at once."
                    trigger={
                        <Button type="button" variant="outline" size="sm">
                            {isArticle
                                ? 'Edit the article'
                                : 'Make it an article'}
                        </Button>
                    }
                    footer={
                        <>
                            {isArticle && (
                                <div>
                                    <ConfirmDialog
                                        trigger={
                                            <Button
                                                variant="ghost"
                                                className="text-danger hover:bg-danger-soft hover:text-danger"
                                            >
                                                Not an article
                                            </Button>
                                        }
                                        title="Turn it back into a page?"
                                        description="The page and its text stay. Its author, its dates, its sources and its categories are deleted for good."
                                        confirmLabel="Delete them"
                                        data={{ revision: stored.revision }}
                                        form={{
                                            action: address,
                                            method: 'delete',
                                            onSuccess: () => {
                                                setStored(none);
                                                setData(none);
                                                setOpen(false);
                                            },
                                        }}
                                    />
                                </div>
                            )}
                            <Button
                                className="ml-auto"
                                form="article-form"
                                disabled={saving.processing}
                            >
                                Save article
                            </Button>
                        </>
                    }
                >
                    <form
                        id="article-form"
                        // The builder saves it with Ctrl+S, in place of the page.
                        data-save
                        noValidate
                        className="space-y-5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <SaveErrors errors={errors} />

                        {person(
                            'author_id',
                            'Author',
                            'Nobody yet',
                            'Who wrote it: a real person, or your organization when nobody signs.',
                        )}
                        <p className="text-xs/5 text-muted-foreground">
                            <TextLink href={authorsUrl}>Authors</TextLink> are
                            not users of this panel. Add them there first.
                        </p>
                        {day(
                            'published_on',
                            'Published on',
                            'Leave it empty for the day the page becomes public.',
                        )}
                        {day(
                            'updated_on',
                            'Updated on',
                            'Change it only when what the article says has changed. Saving the page never changes it.',
                        )}

                        <fieldset className="space-y-2">
                            <legend className="text-sm/5 font-medium">
                                Categories
                            </legend>
                            {categories.map(({ id, name }) => (
                                <Label
                                    key={id}
                                    className="flex min-h-6 items-center gap-2 font-normal wrap-anywhere"
                                >
                                    <Checkbox
                                        checked={data.categories.includes(id)}
                                        onCheckedChange={(on) =>
                                            change({
                                                // In the order of the list, so that a change and its opposite leave nothing to save.
                                                categories: categories
                                                    .map(({ id }) => id)
                                                    .filter((other) =>
                                                        other === id
                                                            ? on === true
                                                            : data.categories.includes(
                                                                  other,
                                                              ),
                                                    ),
                                            })
                                        }
                                    />
                                    {name}
                                </Label>
                            ))}
                            <p className="text-xs/5 text-muted-foreground">
                                <TextLink href={categoriesUrl}>
                                    {categories.length === 0
                                        ? 'Add the first category'
                                        : 'Change the categories'}
                                </TextLink>
                            </p>
                            <InputError
                                message={
                                    Object.entries(errors).find(([key]) =>
                                        key.startsWith('categories'),
                                    )?.[1]
                                }
                            />
                        </fieldset>

                        {person(
                            'reviewer_id',
                            'Reviewed by',
                            'Nobody',
                            'Another author who checked the facts, for subjects such as health, money or safety.',
                        )}
                        {data.reviewer_id !== null &&
                            day(
                                'reviewed_on',
                                'Reviewed on',
                                'The day they checked it.',
                            )}

                        <fieldset className="space-y-3">
                            <legend className="text-sm/5 font-medium">
                                Sources
                            </legend>
                            <p className="text-xs/5 text-muted-foreground">
                                Where the facts come from, in the order in which
                                visitors read them.
                            </p>
                            {data.sources.map((source, index) => (
                                <div
                                    // A source has nothing that names it, and all of what it shows is in the props.
                                    key={index}
                                    role="group"
                                    aria-label={`Source ${index + 1}`}
                                    className="space-y-4 rounded-lg border p-4"
                                >
                                    {(['title', 'url'] as const).map((name) => (
                                        <FieldRow
                                            key={name}
                                            id={`article-source-${index}-${name}`}
                                            label={
                                                name === 'title'
                                                    ? 'Title'
                                                    : 'Address'
                                            }
                                            error={
                                                errors[
                                                    `sources.${index}.${name}`
                                                ]
                                            }
                                        >
                                            {(control) => (
                                                <Input
                                                    {...control}
                                                    maxLength={
                                                        name === 'title'
                                                            ? 255
                                                            : 2048
                                                    }
                                                    {...(name === 'url' && {
                                                        type: 'url',
                                                        placeholder: 'https://',
                                                    })}
                                                    value={source[name]}
                                                    onChange={({ target }) =>
                                                        setSource(index, {
                                                            [name]: target.value,
                                                        })
                                                    }
                                                />
                                            )}
                                        </FieldRow>
                                    ))}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => removeSource(index)}
                                    >
                                        <X aria-hidden="true" />
                                        Remove
                                        <span className="sr-only">
                                            {' '}
                                            source {index + 1}
                                        </span>
                                    </Button>
                                </div>
                            ))}
                            <InputError message={errors.sources} />
                            <Button
                                ref={add}
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    change({
                                        sources: [
                                            ...data.sources,
                                            { title: '', url: '' },
                                        ],
                                    })
                                }
                            >
                                <Plus aria-hidden="true" />
                                Add source
                            </Button>
                        </fieldset>
                    </form>
                </DetailSheet>
                <span className="text-xs/4 text-muted-foreground">
                    Saved apart from the page
                </span>
            </div>
        </Group>
    );
}
