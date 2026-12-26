import { router } from '@inertiajs/react';
import { Languages as LanguagesIcon, Plus } from 'lucide-react';
import { useRef } from 'react';
import { toast } from 'sonner';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { LinkInput } from '@/components/blocks/link-input';
import type { PageDocument } from '@/components/builder/document';
import { Group, More } from '@/components/builder/group';
import type { StoredPage } from '@/components/builder/save';
import { FieldRow } from '@/components/field-row';
import { LanguageSelect } from '@/components/language-select';
import { StatusBadge } from '@/components/status-badge';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { languageName, usualPath } from '@/lib/language';
import { edit } from '@/routes/admin/pages';

/** The language of the page and its versions in the others, for a site with more than one. */
export function Languages({
    doc,
    page,
    languages,
    isDirty,
    errors,
    problem,
    onChange,
}: {
    doc: PageDocument;
    page: StoredPage | null;
    languages: string[];
    isDirty: boolean;
    errors: Record<string, string>;
    /** The errors of the two fields here, as one text. */
    problem: string;
    onChange: (values: Partial<PageDocument>) => void;
}) {
    const versions = page?.versions ?? [];
    const others = languages.filter((language) => language !== page?.language);
    const select = useRef<HTMLInputElement>(null);

    const language = doc.language ?? '';
    const stored = {
        path: page?.path ?? '/',
        language: page?.language ?? languages[0],
    };
    /** The path in a language for as long as nobody writes another one. */
    const pathIn = (language: string) =>
        language === stored.language
            ? stored.path
            : usualPath(stored.path, language, languages);
    const usual = usualPath(doc.path, language, languages);
    const isOther = language !== stored.language;

    const translate = (page: StoredPage, language: string) =>
        router.visit(PageController.translate(page.id), {
            data: { language },
            preserveState: 'errors',
            onError: (errors) => toast.error(Object.values(errors)[0]),
        });

    const fields = (
        <>
            <div>
                <FieldRow
                    id="language"
                    label="Language of this page"
                    hint="It decides which header and footer visitors see."
                    error={errors.language}
                >
                    {(control) => (
                        <LanguageSelect
                            {...control}
                            ref={select}
                            tags={languages}
                            value={language}
                            onChange={(chosen) =>
                                onChange({
                                    language: chosen,
                                    // One that somebody wrote stays.
                                    ...(doc.path === pathIn(language) && {
                                        path: pathIn(chosen),
                                    }),
                                })
                            }
                        />
                    )}
                </FieldRow>
                <p
                    role="status"
                    className="text-xs/5 wrap-anywhere text-muted-foreground not-empty:mt-2"
                >
                    {isOther &&
                        (doc.path === usual
                            ? `Path: ${usual}. You can change it under General.`
                            : `A page in ${languageName(language)} is usually at ${usual}.`)}
                </p>
                {isOther && doc.path !== usual && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="mt-2"
                        onClick={() => {
                            onChange({ path: usual });
                            // The button goes away with the focus.
                            select.current?.focus();
                        }}
                    >
                        Use this path
                    </Button>
                )}
            </div>

            <FieldRow
                id="translation-of"
                label="The same page in another language"
                hint="Leave it empty for a page on its own."
                error={errors.translation_of}
            >
                {(control) => (
                    <LinkInput
                        {...control}
                        label="The same page in another language"
                        value={doc.translation_of}
                        onChange={(event) =>
                            onChange({ translation_of: event.target.value })
                        }
                        // It may be the anchor of a part of the page.
                        onPick={(address) =>
                            onChange({
                                translation_of: address.replace(/#.*$/, ''),
                            })
                        }
                    />
                )}
            </FieldRow>
        </>
    );

    return (
        <Group
            icon={LanguagesIcon}
            title="Languages"
            summary={[
                doc.language ?? '',
                ...versions.map(({ language }) => language),
            ]
                .map(languageName)
                .join(', ')}
            problem={problem}
        >
            {page ? (
                <>
                    <table className="w-full table-fixed [&_:is(td,th)]:py-2 [&_:is(td,th)]:text-left [&_:is(td,th)]:align-top [&_thead_th]:pt-0 [&_tr]:border-b [&_tr]:last:border-0">
                        <thead>
                            <tr className="border-b! text-xs/4 text-muted-foreground">
                                <th scope="col" className="w-1/3 font-medium">
                                    Language
                                </th>
                                <th scope="col" className="font-medium">
                                    Page
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row" className="font-medium">
                                    {languageName(page.language ?? '')}
                                    <span className="block text-xs/4 font-normal text-muted-foreground">
                                        This page
                                    </span>
                                </th>
                                <td className="space-y-1">
                                    <span className="block wrap-anywhere">
                                        {page.path}
                                    </span>
                                    <div>
                                        <State published={page.published} />
                                    </div>
                                </td>
                            </tr>
                            {others.map((language) => {
                                const version = versions.find(
                                    (version) => version.language === language,
                                );

                                return (
                                    <tr key={language}>
                                        <th scope="row" className="font-medium">
                                            {languageName(language)}
                                        </th>
                                        <td className="space-y-1">
                                            {version ? (
                                                <>
                                                    <TextLink
                                                        href={edit(version.id)}
                                                        className="wrap-anywhere"
                                                    >
                                                        {version.path}
                                                    </TextLink>
                                                    <div>
                                                        <State
                                                            published={
                                                                version.published
                                                            }
                                                        />
                                                    </div>
                                                </>
                                            ) : (
                                                <>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={isDirty}
                                                        onClick={() =>
                                                            translate(
                                                                page,
                                                                language,
                                                            )
                                                        }
                                                    >
                                                        <Plus aria-hidden="true" />
                                                        Translate
                                                        <span className="sr-only">
                                                            {' '}
                                                            into{' '}
                                                            {languageName(
                                                                language,
                                                            )}
                                                        </span>
                                                    </Button>
                                                    <p className="text-xs/4 text-pretty text-muted-foreground">
                                                        {isDirty
                                                            ? 'Save your changes first: a translation starts from what is saved.'
                                                            : 'Makes a draft with a copy of this page.'}
                                                    </p>
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    <More
                        label="Change the language, or tie another page"
                        problem={problem}
                    >
                        {fields}
                    </More>
                </>
            ) : (
                fields
            )}
        </Group>
    );
}

const State = ({ published }: { published: boolean }) => (
    <StatusBadge state={published ? 'done' : 'draft'}>
        {published ? 'Published' : 'Draft'}
    </StatusBadge>
);
