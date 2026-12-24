import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { LinkInput } from '@/components/blocks/link-input';
import type { PageDocument } from '@/components/builder/document';
import type { StoredPage } from '@/components/builder/save';
import { FieldRow } from '@/components/field-row';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { languageName } from '@/lib/language';
import { edit } from '@/routes/admin/pages';

/** The language of the page and its versions in the others, for a site with more than one. */
export function Languages({
    doc,
    page,
    languages,
    isDirty,
    errors,
    onChange,
}: {
    doc: PageDocument;
    page: StoredPage | null;
    languages: string[];
    isDirty: boolean;
    errors: Record<string, string>;
    onChange: (values: Partial<PageDocument>) => void;
}) {
    const versions = page?.versions ?? [];
    const others = languages.filter((language) => language !== page?.language);

    return (
        <>
            <FieldRow
                id="language"
                label="Language"
                hint="Visitors see the header and the footer of this language, or those of the site when it has none."
                error={errors.language}
            >
                {(control) => (
                    <Select
                        value={doc.language}
                        onValueChange={(language) => onChange({ language })}
                    >
                        <SelectTrigger {...control} className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {languages.map((language) => (
                                <SelectItem key={language} value={language}>
                                    {languageName(language)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
            </FieldRow>

            <FieldRow
                id="translation-of"
                label="The same page in another language"
                hint="Its path, when it exists already. Search engines then show each visitor the right one. Leave it empty for a page on its own."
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

            {page && (
                <section
                    aria-labelledby="versions-title"
                    className="space-y-2 rounded-md border p-3"
                >
                    <h3 id="versions-title" className="text-sm/5 font-medium">
                        Other languages
                    </h3>
                    <ul className="space-y-2">
                        {others.map((language) => {
                            const version = versions.find(
                                (version) => version.language === language,
                            );

                            return (
                                <li
                                    key={language}
                                    className="flex min-h-8 items-center justify-between gap-3 text-sm/5"
                                >
                                    <span>{languageName(language)}</span>
                                    {version ? (
                                        <span className="min-w-0 truncate text-muted-foreground">
                                            <TextLink href={edit(version.id)}>
                                                {version.path}
                                            </TextLink>
                                            {!version.published && ', draft'}
                                        </span>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={isDirty}
                                            onClick={() =>
                                                router.visit(
                                                    PageController.translate(
                                                        page.id,
                                                    ),
                                                    {
                                                        data: { language },
                                                        preserveState: 'errors',
                                                        onError: (errors) =>
                                                            toast.error(
                                                                Object.values(
                                                                    errors,
                                                                )[0],
                                                            ),
                                                    },
                                                )
                                            }
                                        >
                                            Translate
                                            <span className="sr-only">
                                                {' '}
                                                into {languageName(language)}
                                            </span>
                                        </Button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    <p className="text-xs/5 text-pretty text-muted-foreground">
                        {isDirty
                            ? 'Save your changes first: a translation starts from what is saved.'
                            : 'Translate makes a draft with a copy of this page. You, or an agent, then write its texts in the other language.'}
                    </p>
                </section>
            )}
        </>
    );
}
