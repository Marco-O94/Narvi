import { useForm } from '@inertiajs/react';
import { Newspaper, Plus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { Group } from '@/components/builder/group';
import type { ModulePartProps } from '@/components/builder/module-parts';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DateField } from '@/components/date-field';
import { DetailSheet } from '@/components/detail-sheet';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { SaveErrors } from '@/components/save-errors';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useFreshErrors } from '@/hooks/use-form';
import { t, tx } from '@/lib/t';
import { CategoriesField, PersonField, written } from '../article-fields';
import type { Named } from '../article-fields';

type Fields = {
    /** "default": the template of the site goes around the content of the page. */
    template: 'default' | 'custom';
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
    /** Null for who cannot change the template. */
    templateUrl: string | null;
    authorsUrl: string;
    categoriesUrl: string;
};

const none: Fields = {
    // The page has a title of its own already.
    template: 'custom',
    author_id: null,
    published_on: null,
    updated_on: null,
    reviewed_on: null,
    reviewer_id: null,
    sources: [],
    categories: [],
    revision: 0,
};

/** In the Page tab of the builder: what the page has more when it is an article. */
export default function Article({
    article,
    authors,
    categories,
    address,
    templateUrl,
    authorsUrl,
    categoriesUrl,
    onDirty,
}: ArticleProps & ModulePartProps) {
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    // Not the prop: a refused save brings the article as it is now, and what is open here is still based on the old one.
    const [stored, setStored] = useState(article ?? none);
    const [data, setData] = useState(stored);
    const saving = useForm({});
    const add = useRef<HTMLButtonElement>(null);
    const edit = useRef<HTMLButtonElement>(null);
    const errors = useFreshErrors(saving.errors, data);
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
        hint?: string,
    ) => (
        <FieldRow
            id={`article-${name}`}
            label={label}
            hint={hint}
            error={errors[name]}
        >
            {(control) => (
                <DateField
                    {...control}
                    value={data[name] ?? ''}
                    onChange={(day) => change({ [name]: day || null })}
                />
            )}
        </FieldRow>
    );

    const person = (
        name: 'author_id' | 'reviewer_id',
        label: string,
        empty: string,
        hint: ReactNode,
    ) => (
        <PersonField
            id={`article-${name}`}
            label={label}
            empty={empty}
            hint={hint}
            error={errors[name]}
            authors={authors}
            value={data[name]}
            onChange={(id) =>
                change({
                    [name]: id,
                    // Nobody reviewed it on that day.
                    ...(name === 'reviewer_id' &&
                        id === null && { reviewed_on: null }),
                })
            }
        />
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
            icon={Newspaper}
            title={t('Article')}
            summary={
                isArticle
                    ? [author?.name ?? t('No author yet'), chosen]
                          .filter(Boolean)
                          .join(', ')
                    : t('Not an article')
            }
            note={isDirty && t('You have changes here that are not saved.')}
        >
            {isArticle ? (
                <dl className="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-x-3 gap-y-2 wrap-anywhere [&>dt]:text-muted-foreground">
                    <dt>{t('Layout')}</dt>
                    <dd>
                        {t(
                            stored.template === 'default'
                                ? 'Template of the site'
                                : 'Custom',
                        )}
                    </dd>
                    <dt>{t('Author')}</dt>
                    <dd className="flex items-center gap-2">
                        {author?.picture && (
                            <img
                                src={author.picture}
                                alt=""
                                className="size-5 shrink-0 rounded-full object-cover"
                            />
                        )}
                        {author?.name ?? t('Nobody yet')}
                    </dd>
                    <dt>{t('Published', {}, 'article')}</dt>
                    <dd>
                        {stored.published_on
                            ? written(stored.published_on)
                            : t('Not yet')}
                    </dd>
                    {stored.updated_on && (
                        <>
                            <dt>{t('Updated', {}, 'article')}</dt>
                            <dd>{written(stored.updated_on)}</dd>
                        </>
                    )}
                    {(stored.reviewed_on || reviewer) && (
                        <>
                            <dt>{t('Reviewed')}</dt>
                            <dd>
                                {stored.reviewed_on &&
                                    written(stored.reviewed_on)}{' '}
                                {reviewer && (
                                    <span className="text-muted-foreground">
                                        {t('by :name', { name: reviewer.name })}
                                    </span>
                                )}
                            </dd>
                        </>
                    )}
                    {stored.sources.length > 0 && (
                        <>
                            <dt>{t('Sources')}</dt>
                            <dd className="tabular-nums">
                                {stored.sources.length}
                            </dd>
                        </>
                    )}
                    {chosen && (
                        <>
                            <dt>
                                {t(
                                    stored.categories.length > 1
                                        ? 'Categories'
                                        : 'Category',
                                )}
                            </dt>
                            <dd>{chosen}</dd>
                        </>
                    )}
                </dl>
            ) : (
                <p className="text-pretty text-muted-foreground">
                    {t(
                        'For a page that somebody wrote: say who, when, and where its facts come from.',
                    )}
                </p>
            )}

            <DetailSheet
                open={open}
                onOpenChange={setOpen}
                title={t('Article')}
                description={t(
                    'Visitors and search engines can read all of this. It is saved apart from the page, and on a public page it changes at once.',
                )}
                trigger={
                    <Button
                        ref={edit}
                        type="button"
                        variant="outline"
                        size="sm"
                    >
                        {t(
                            isArticle
                                ? 'Edit the article'
                                : 'Make it an article',
                        )}
                    </Button>
                }
                // The dialog that comes in its place keeps the focus.
                onCloseAutoFocus={(event) => deleting && event.preventDefault()}
                footer={
                    <>
                        {isArticle && (
                            <Button
                                variant="ghost"
                                className="text-danger hover:bg-danger-soft hover:text-danger"
                                onClick={() => {
                                    setOpen(false);
                                    setDeleting(true);
                                }}
                            >
                                {t('Not an article')}
                            </Button>
                        )}
                        <Button
                            className="ml-auto"
                            form="article-form"
                            disabled={saving.processing}
                        >
                            {t('Save article')}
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

                    <FieldRow
                        id="article-template"
                        label={t('Layout')}
                        hint={
                            <>
                                {t(
                                    data.template === 'default'
                                        ? 'The title, the author, the days and the sources come from the template: the page holds only the text. A page without the header and the footer of the site never shows it.'
                                        : 'The page holds everything, also its title and its author. Nothing is copied from the template.',
                                )}
                                {templateUrl && (
                                    <>
                                        {' '}
                                        <TextLink href={templateUrl}>
                                            {t('Edit the template')}
                                        </TextLink>
                                    </>
                                )}
                            </>
                        }
                        error={errors.template}
                    >
                        {(control) => (
                            <Select
                                value={data.template}
                                onValueChange={(template) =>
                                    change({
                                        template:
                                            template as Fields['template'],
                                    })
                                }
                            >
                                <SelectTrigger {...control} className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="default">
                                        {t('Template of the site')}
                                    </SelectItem>
                                    <SelectItem value="custom">
                                        {t('Custom')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        )}
                    </FieldRow>
                    {person(
                        'author_id',
                        t('Author'),
                        t('Nobody yet'),
                        <TextLink href={authorsUrl}>
                            {t(
                                authors.length === 0
                                    ? 'Add the first author'
                                    : 'Change the authors',
                            )}
                        </TextLink>,
                    )}
                    {day(
                        'published_on',
                        t('Published on'),
                        t(
                            'Leave it empty for the day the page becomes public.',
                        ),
                    )}
                    {day(
                        'updated_on',
                        t('Updated on'),
                        t('Saving the page does not change it.'),
                    )}

                    <CategoriesField
                        categories={categories}
                        chosen={data.categories}
                        errors={errors}
                        onChange={(categories) => change({ categories })}
                    >
                        <p className="text-xs/5 text-muted-foreground">
                            <TextLink href={categoriesUrl}>
                                {t(
                                    categories.length === 0
                                        ? 'Add the first category'
                                        : 'Change the categories',
                                )}
                            </TextLink>
                        </p>
                    </CategoriesField>

                    {person(
                        'reviewer_id',
                        t('Reviewed by'),
                        t('Nobody'),
                        t('Another author who checked the facts.'),
                    )}
                    {data.reviewer_id !== null &&
                        day('reviewed_on', t('Reviewed on'))}

                    <fieldset className="space-y-3">
                        <legend className="text-sm/5 font-medium">
                            {t('Sources')}
                        </legend>
                        <p className="text-xs/5 text-muted-foreground">
                            {t('Visitors read them in this order.')}
                        </p>
                        {data.sources.map((source, index) => (
                            <div
                                // A source has nothing that names it, and all of what it shows is in the props.
                                key={index}
                                role="group"
                                aria-label={t('Source :number', {
                                    number: index + 1,
                                })}
                                className="space-y-4 border-b pb-4"
                            >
                                {(['title', 'url'] as const).map((name) => (
                                    <FieldRow
                                        key={name}
                                        id={`article-source-${index}-${name}`}
                                        label={t(
                                            name === 'title'
                                                ? 'Title'
                                                : 'Address',
                                        )}
                                        error={
                                            errors[`sources.${index}.${name}`]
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
                                    {tx('Remove<rest> source :number</rest>', {
                                        rest: (words) => (
                                            <span className="sr-only">
                                                {words}
                                            </span>
                                        ),
                                        number: index + 1,
                                    })}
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
                            {t('Add source')}
                        </Button>
                    </fieldset>
                </form>
            </DetailSheet>
            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={t('Turn it back into a page?')}
                description={t(
                    stored.template === 'default'
                        ? 'The page and its text stay. Its author, its dates, its sources and its categories are deleted for good. The template around it goes too, so the page then needs a title of its own.'
                        : 'The page and its text stay. Its author, its dates, its sources and its categories are deleted for good.',
                )}
                confirmLabel={t('Delete article details')}
                data={{ revision: stored.revision }}
                form={{
                    action: address,
                    method: 'delete',
                    onSuccess: () => {
                        setStored(none);
                        setData(none);
                    },
                }}
                focusAfter={edit}
            />
        </Group>
    );
}
