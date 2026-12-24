import { Head, useForm } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { ImageInput } from '@/components/blocks/image-input';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { FieldRow } from '@/components/field-row';
import { Page, PageHeader } from '@/components/page';
import { SaveErrors } from '@/components/save-errors';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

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
        label: string,
        hint?: string,
        input?: ComponentProps<typeof Input>,
    ) => (
        <FieldRow
            id={name}
            label={label}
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
        label: string,
        hint: string,
        rows: number,
        textarea?: ComponentProps<typeof Textarea>,
    ) => (
        <FieldRow
            id={name}
            label={label}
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
                    rows={rows}
                    value={form.data[name]}
                    onChange={({ target }) => form.setData(name, target.value)}
                />
            )}
        </FieldRow>
    );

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
                            {author.id !== null && (
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            variant="ghost"
                                            className="text-danger hover:bg-danger-soft hover:text-danger"
                                        >
                                            Delete
                                        </Button>
                                    }
                                    title={`Delete ${title}?`}
                                    description={
                                        articles > 0
                                            ? `${articles === 1 ? 'One article names' : `${articles} articles name`} them as author or reviewer. Choose another one there first.`
                                            : 'No article names them. What is written here is deleted for good.'
                                    }
                                    confirmLabel="Delete author"
                                    disabled={articles > 0}
                                    form={{
                                        action: `${address}/${author.id}`,
                                        method: 'delete',
                                    }}
                                />
                            )}
                            <Button form="author" disabled={form.processing}>
                                Save
                            </Button>
                        </>
                    }
                />

                <SaveErrors errors={errors} />

                <form
                    id="author"
                    noValidate
                    className="max-w-3xl space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SectionCard title="Who they are">
                        <div className="space-y-5">
                            <FieldRow
                                id="kind"
                                label="Kind"
                                hint="Never sign with a person who does not exist: when nobody signs, use your organization."
                                error={errors.kind}
                            >
                                {(control) => (
                                    <Select
                                        value={form.data.kind}
                                        onValueChange={(kind) =>
                                            form.setData(
                                                'kind',
                                                kind as StoredAuthor['kind'],
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            {...control}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="person">
                                                A person
                                            </SelectItem>
                                            <SelectItem value="organization">
                                                An organization
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                            {field('name', 'Name')}
                            {field(
                                'role',
                                'Role',
                                'What they do, such as Head gardener.',
                            )}
                            <FieldRow
                                id="picture"
                                label="Picture"
                                hint="Of them, from the library."
                                error={errors.picture}
                            >
                                {(control) => (
                                    <ImageInput
                                        {...control}
                                        label="the picture"
                                        spellCheck={false}
                                        value={form.data.picture}
                                        onChange={({ target }) =>
                                            form.setData(
                                                'picture',
                                                target.value,
                                            )
                                        }
                                        onPick={(src) =>
                                            form.setData('picture', src)
                                        }
                                    />
                                )}
                            </FieldRow>
                        </div>
                    </SectionCard>

                    <SectionCard title="Why to trust them">
                        <div className="space-y-5">
                            {area(
                                'about',
                                'What they know',
                                'A few sentences on what they know, and how they know it.',
                                4,
                                { maxLength: 2000 },
                            )}
                            {area(
                                'qualifications',
                                'Qualifications',
                                'Degrees, licences and the like. One on each line.',
                                3,
                            )}
                            {area(
                                'subjects',
                                'Subjects',
                                'What they write about, such as Roses. One on each line.',
                                3,
                            )}
                        </div>
                    </SectionCard>

                    <SectionCard title="Where to read more">
                        <div className="space-y-5">
                            {field(
                                'page',
                                'Page about them',
                                'The path of the page of this site about them.',
                                {
                                    autoCapitalize: 'none',
                                    spellCheck: false,
                                    placeholder: '/team/anna',
                                },
                            )}
                            {area(
                                'profiles',
                                'Public profiles',
                                'Their pages on other sites. One address on each line, starting with https://.',
                                3,
                                { autoCapitalize: 'none', spellCheck: false },
                            )}
                        </div>
                    </SectionCard>
                </form>
            </Page>
        </>
    );
}

Author.layout = {
    breadcrumbs: [
        { title: 'Authors', href: address },
        { title: 'Author', href: address },
    ],
};
