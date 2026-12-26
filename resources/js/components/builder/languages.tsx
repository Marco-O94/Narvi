import { router } from '@inertiajs/react';
import { CircleHelp, Languages as LanguagesIcon, Plus } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import PageController from '@/actions/App/Http/Controllers/Admin/PageController';
import { LinkInput } from '@/components/blocks/link-input';
import type { PageDocument } from '@/components/builder/document';
import { Group, More } from '@/components/builder/group';
import { IconButton } from '@/components/icon-button';
import type { StoredPage } from '@/components/builder/save';
import { FieldRow } from '@/components/field-row';
import { LanguageSelect } from '@/components/language-select';
import { StatusBadge } from '@/components/status-badge';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { languageInText } from '@/components/builder/in-words';
import { languageName, usualPath } from '@/lib/language';
import { edit } from '@/routes/admin/pages';
import { t, tx } from '@/lib/t';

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
                    label={t('Language of this page')}
                    beside={
                        <IconButton
                            label={t('About the language of this page')}
                            tip={t(
                                'It decides which header and footer visitors see.',
                            )}
                            className="-my-1 text-muted-foreground md:size-6"
                        >
                            <CircleHelp className="size-3.5" />
                        </IconButton>
                    }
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
                            ? t('The path is now :path.', { path: usual })
                            : t('A page in :language is usually at :path.', {
                                  language: languageInText(language),
                                  path: usual,
                              }))}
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
                        {t('Use this path')}
                    </Button>
                )}
            </div>

            <FieldRow
                id="translation-of"
                label={t('This page in another language')}
                error={errors.translation_of}
            >
                {(control) => (
                    <LinkInput
                        {...control}
                        label={t('This page in another language')}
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
            title={t('Languages')}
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
                    <table className="w-full table-fixed [&_:is(td,th)]:text-left [&_tbody_:is(td,th)]:py-2 [&_tr]:border-b [&_tr]:last:border-0">
                        <thead>
                            <tr className="border-0!">
                                <th scope="col" className="w-1/3">
                                    <span className="sr-only">
                                        {t('Language')}
                                    </span>
                                </th>
                                <th scope="col">
                                    <span className="sr-only">{t('Page')}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row" className="font-medium">
                                    {tx(':language<rest>, this page</rest>', {
                                        language: languageName(
                                            page.language ?? '',
                                        ),
                                        rest: (words) => (
                                            <span className="sr-only">
                                                {words}
                                            </span>
                                        ),
                                    })}
                                </th>
                                <td>
                                    <Path published={page.published}>
                                        {page.path}
                                    </Path>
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
                                        <td>
                                            {version ? (
                                                <Path
                                                    published={
                                                        version.published
                                                    }
                                                >
                                                    <TextLink
                                                        href={edit(version.id)}
                                                    >
                                                        {version.path}
                                                    </TextLink>
                                                </Path>
                                            ) : (
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={isDirty}
                                                            {...(isDirty && {
                                                                'aria-describedby':
                                                                    'save-first',
                                                            })}
                                                            onClick={() =>
                                                                translate(
                                                                    page,
                                                                    language,
                                                                )
                                                            }
                                                        >
                                                            <Plus aria-hidden="true" />
                                                            {tx(
                                                                'Translate<rest> into :language</rest>',
                                                                {
                                                                    language:
                                                                        languageInText(
                                                                            language,
                                                                        ),
                                                                    rest: (
                                                                        words,
                                                                    ) => (
                                                                        <span className="sr-only">
                                                                            {
                                                                                words
                                                                            }
                                                                        </span>
                                                                    ),
                                                                },
                                                            )}
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>
                                                        {t(
                                                            'Makes a draft with a copy of this page.',
                                                        )}
                                                    </TooltipContent>
                                                </Tooltip>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    {isDirty && versions.length < others.length && (
                        <p
                            id="save-first"
                            className="text-xs/4 text-pretty text-muted-foreground"
                        >
                            {t(
                                'Save your changes to translate: a translation starts from what is saved.',
                            )}
                        </p>
                    )}
                    <More
                        label={t('Change the language or link a translation')}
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

/** Where a version of the page is, and whether visitors cannot open it yet. */
const Path = ({
    published,
    children,
}: {
    published: boolean;
    children: ReactNode;
}) => (
    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
        <span className="min-w-0 wrap-anywhere">{children}</span>
        {!published && <StatusBadge state="draft">{t('Draft')}</StatusBadge>}
    </div>
);
