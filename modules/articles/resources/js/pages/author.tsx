import { Head } from '@inertiajs/react';
import {
    BadgeCheck,
    Building2,
    ExternalLink,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { ImageDialog } from '@/components/blocks/image-input';
import { SegmentButton, Segments } from '@/components/builder/segments';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { Columns, Page, PageHeader } from '@/components/page';
import { RowMenu } from '@/components/row-menu';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@/hooks/use-form';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { AuthorPreview, Face } from './author-preview';
import { DeleteAuthor } from './delete-author';

export type StoredAuthor = {
    /** Null for a new one. */
    id: number | null;
    kind: 'person' | 'organization';
    name: string | null;
    role: string | null;
    about: string | null;
    qualifications: string[];
    subjects: string[];
    picture: string | null;
    profiles: string[];
    page: string | null;
    revision: number;
};

const lists = ['qualifications', 'subjects', 'profiles'] as const;

/** Their labels, for the notice of a refused save. */
const labels = {
    name: 'Name',
    role: 'Role',
    'choose-picture': 'Picture',
    about: 'What they know',
    qualifications: 'Qualifications',
    subjects: 'Subjects',
    page: 'Page about them',
    profiles: 'Public profiles',
};

const kinds = [
    ['person', 'A person', UserRound],
    ['organization', 'An organization', Building2],
] as const;

const address = '/admin/articles/authors';

const lines = (text: string) =>
    text
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

export default function Author({
    author,
    articles,
}: {
    author: StoredAuthor;
    /** How many name them, drafts included. */
    articles: number;
}) {
    const form = useForm(() => ({
        kind: author.kind,
        name: author.name ?? '',
        role: author.role ?? '',
        about: author.about ?? '',
        qualifications: author.qualifications.join('\n'),
        subjects: author.subjects.join('\n'),
        picture: author.picture ?? '',
        profiles: author.profiles.join('\n'),
        page: author.page ?? '',
        // Not the prop: a refused save brings the author as it is now, and what is open here is still based on the old one.
        revision: author.revision,
    }));
    const leaveDialog = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string>;
    const [deleting, setDeleting] = useState(false);
    const [choosing, setChoosing] = useState(false);
    const title = author.id === null ? 'New author' : (author.name ?? '');

    const save = () => {
        form.transform((data) => ({
            ...data,
            ...Object.fromEntries(
                lists.map((name) => [name, lines(data[name])]),
            ),
        }));
        form.submit(
            author.id === null ? 'post' : 'put',
            author.id === null ? address : `${address}/${author.id}`,
            {
                preserveScroll: true,
                // Where it says why.
                onError: () => window.scrollTo({ top: 0 }),
            },
        );
    };

    const field = (
        name: 'name' | 'role' | 'page',
        hint?: string,
        input?: ComponentProps<typeof Input>,
    ) => (
        <FieldRow
            id={name}
            label={labels[name]}
            hint={hint}
            required={name === 'name'}
            error={errors[name]}
        >
            {(control) => (
                <Input
                    {...control}
                    maxLength={255}
                    {...input}
                    value={form.data[name]}
                    onChange={({ target }) => form.setData(name, target.value)}
                />
            )}
        </FieldRow>
    );

    const area = (
        name: 'about' | (typeof lists)[number],
        hint: string,
        textarea?: ComponentProps<typeof Textarea>,
    ) => (
        <FieldRow
            id={name}
            label={labels[name]}
            hint={hint}
            // Of the list, or of one of its lines.
            error={
                Object.entries(errors).find(
                    ([key]) => key === name || key.startsWith(`${name}.`),
                )?.[1]
            }
        >
            {(control) => (
                <Textarea
                    {...control}
                    {...textarea}
                    rows={3}
                    value={form.data[name]}
                    onChange={({ target }) => form.setData(name, target.value)}
                />
            )}
        </FieldRow>
    );

    const pair = 'grid items-start gap-x-6 gap-y-5 sm:grid-cols-2';

    return (
        <>
            <Head title={title} />
            {leaveDialog}

            <Page>
                <PageHeader
                    sticky
                    title={title}
                    description="Visitors and search engines can read all of this, so write only what is true."
                    actions={
                        <>
                            <span role="status" className="empty:hidden">
                                {form.isDirty && (
                                    <StatusBadge state="draft" quiet>
                                        Not saved yet
                                    </StatusBadge>
                                )}
                            </span>
                            {author.id !== null && (
                                <RowMenu
                                    ofScreen
                                    label={`actions for ${title}`}
                                >
                                    {/^\/(?!\/)/.test(form.data.page) && (
                                        <DropdownMenuItem asChild>
                                            <a
                                                href={form.data.page}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                <ExternalLink aria-hidden="true" />
                                                Open their page
                                            </a>
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onSelect={() => setDeleting(true)}
                                    >
                                        <Trash2 aria-hidden="true" />
                                        Delete author
                                    </DropdownMenuItem>
                                </RowMenu>
                            )}
                            <Button form="author" disabled={form.processing}>
                                Save
                            </Button>
                        </>
                    }
                />
                {author.id !== null && (
                    <DeleteAuthor
                        id={author.id}
                        name={title}
                        articles={articles}
                        open={deleting}
                        onOpenChange={setDeleting}
                    />
                )}

                <SaveErrors
                    // The button that chooses it is the control of the picture.
                    errors={{
                        ...errors,
                        ...(errors.picture && {
                            'choose-picture': errors.picture,
                        }),
                    }}
                    fields={labels}
                />

                <Columns
                    aside={
                        <div className="xl:sticky xl:top-36">
                            <AuthorPreview
                                author={{
                                    ...form.data,
                                    qualifications: lines(
                                        form.data.qualifications,
                                    ),
                                    subjects: lines(form.data.subjects),
                                    profiles: lines(form.data.profiles),
                                }}
                            />
                        </div>
                    }
                >
                    <form
                        id="author"
                        noValidate
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <SectionCard icon={UserRound} title="Who they are">
                            <div className="space-y-5">
                                <div className="space-y-2">
                                    <p
                                        aria-hidden="true"
                                        className="text-sm/4 font-medium"
                                    >
                                        Kind
                                    </p>
                                    <div className="max-w-90">
                                        <Segments label="Kind">
                                            {kinds.map(([kind, text, Icon]) => (
                                                <SegmentButton
                                                    key={kind}
                                                    active={
                                                        form.data.kind === kind
                                                    }
                                                    onClick={() =>
                                                        form.setData(
                                                            'kind',
                                                            kind,
                                                        )
                                                    }
                                                >
                                                    <Icon aria-hidden="true" />
                                                    {text}
                                                </SegmentButton>
                                            ))}
                                        </Segments>
                                    </div>
                                    <p className="text-xs/5 text-pretty text-muted-foreground">
                                        Never sign with a person who does not
                                        exist: when nobody signs, use your
                                        organization.
                                    </p>
                                    <InputError message={errors.kind} />
                                </div>
                                <div className={pair}>
                                    {field('name')}
                                    {field(
                                        'role',
                                        'What they do, such as Head gardener.',
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-4">
                                    <Face
                                        kind={form.data.kind}
                                        picture={form.data.picture}
                                        className="size-16"
                                    />
                                    <div
                                        role="group"
                                        aria-label="Picture"
                                        className="min-w-0 flex-1 basis-60 space-y-2"
                                    >
                                        <p
                                            aria-hidden="true"
                                            className="text-sm/4 font-medium"
                                        >
                                            Picture
                                        </p>
                                        <div className="flex flex-wrap gap-2">
                                            <ImageDialog
                                                open={choosing}
                                                onOpenChange={setChoosing}
                                                onPick={(src) =>
                                                    form.setData('picture', src)
                                                }
                                                trigger={
                                                    <Button
                                                        id="choose-picture"
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        aria-describedby={
                                                            errors.picture &&
                                                            'picture-error'
                                                        }
                                                    >
                                                        {form.data.picture
                                                            ? 'Choose another'
                                                            : 'Choose a picture'}
                                                    </Button>
                                                }
                                            />
                                            {form.data.picture && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => {
                                                        form.setData(
                                                            'picture',
                                                            '',
                                                        );
                                                        // This button goes away with the picture.
                                                        document
                                                            .getElementById(
                                                                'choose-picture',
                                                            )
                                                            ?.focus();
                                                    }}
                                                >
                                                    Remove
                                                </Button>
                                            )}
                                        </div>
                                        <InputError
                                            id="picture-error"
                                            message={errors.picture}
                                        />
                                    </div>
                                </div>
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={BadgeCheck}
                            title="Why to trust them"
                        >
                            <div className="space-y-5">
                                {area(
                                    'about',
                                    'A few sentences on what they know, and how they know it.',
                                    { maxLength: 2000 },
                                )}
                                <div className={pair}>
                                    {area(
                                        'qualifications',
                                        'Degrees, licences and the like. One on each line.',
                                    )}
                                    {area(
                                        'subjects',
                                        'What they write about, such as Roses. One on each line.',
                                    )}
                                </div>
                            </div>
                        </SectionCard>

                        <SectionCard
                            icon={ExternalLink}
                            title="Where to read more"
                        >
                            <div className={pair}>
                                {field(
                                    'page',
                                    'The path of the page of this site about them.',
                                    {
                                        autoCapitalize: 'none',
                                        spellCheck: false,
                                        placeholder: '/team/anna',
                                    },
                                )}
                                {area(
                                    'profiles',
                                    'Their pages on other sites. One address on each line, starting with https://.',
                                    {
                                        autoCapitalize: 'none',
                                        spellCheck: false,
                                    },
                                )}
                            </div>
                        </SectionCard>
                    </form>
                </Columns>
            </Page>
        </>
    );
}

Author.layout = ({ author }: { author: StoredAuthor }) => ({
    breadcrumbs: [
        { title: 'Authors', href: address },
        { title: author.name ?? 'New author', href: address },
    ],
});
