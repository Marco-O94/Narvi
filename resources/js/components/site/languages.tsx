import { Languages, Trash2, Undo2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import { DataCell, DataTable, NameCell } from '@/components/data-table';
import { FieldRow } from '@/components/field-row';
import InputError from '@/components/input-error';
import { RowMenu } from '@/components/row-menu';
import { SectionCard } from '@/components/section-card';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { languageName } from '@/lib/language';
import { edit as editPart } from '@/routes/admin/site/part';

const parts = ['header', 'footer'] as const;

/** The other languages of the site, and whether each has a header and a footer of its own. */
export type SiteLanguages = Record<
    string,
    { header: boolean; footer: boolean }
>;

/** What a save sends, as save_site of the MCP server takes it: null removes. */
export const changeOf = (saved: SiteLanguages, languages: SiteLanguages) => ({
    ...Object.fromEntries(Object.keys(saved).map((tag) => [tag, null])),
    ...Object.fromEntries(
        Object.entries(languages).map(([tag, own]) => [
            tag,
            Object.fromEntries(
                parts
                    .filter((part) => saved[tag]?.[part] && !own[part])
                    .map((part) => [part, null]),
            ),
        ]),
    ),
});

/** These languages and some more that the site has: as it has them, so that they keep their own header and footer, and in its order. */
export const withSaved = (
    saved: SiteLanguages,
    languages: SiteLanguages,
    tags: string[],
): SiteLanguages => ({
    ...Object.fromEntries(
        Object.entries(saved).filter(
            ([tag]) => tag in languages || tags.includes(tag),
        ),
    ),
    ...languages,
});

export function LanguagesCard({
    main,
    saved,
    languages,
    errors,
    onChange,
}: {
    /** The language of the site. */
    main: string;
    /** Those that the site has now: only these have a header to open. */
    saved: SiteLanguages;
    languages: SiteLanguages;
    errors: Record<string, string>;
    onChange: (languages: SiteLanguages) => void;
}) {
    const [tag, setTag] = useState('');
    const field = useRef<HTMLInputElement>(null);
    const isKnown = [main, ...Object.keys(languages)].some(
        (known) => known.toLowerCase() === tag.trim().toLowerCase(),
    );
    const add = () => {
        const added = tag.trim();

        if (added !== '' && !isKnown) {
            const removed = Object.keys(saved).find(
                (known) => known.toLowerCase() === added.toLowerCase(),
            );
            onChange(
                removed
                    ? withSaved(saved, languages, [removed])
                    : {
                          ...languages,
                          [added]: { header: false, footer: false },
                      },
            );
            setTag('');
        }
    };
    const remove = (language: string) => {
        const { [language]: _, ...others } = languages;
        // The menu goes away with its row, and the focus would go with it.
        flushSync(() => onChange(others));
        field.current?.focus();
    };
    const errorOf = (language: string) =>
        Object.entries(errors).find(([key]) =>
            `${key}/`.startsWith(`languages/${language}/`),
        )?.[1];

    return (
        <SectionCard
            icon={Languages}
            title="Other languages"
            description="A page can be in one of these in place of the language of the site, and tied to the same page in the others. Its header and footer are those of the site until the language has its own."
        >
            <div className="space-y-5">
                {Object.keys(languages).length > 0 && (
                    <div className="overflow-hidden rounded-md border">
                        <DataTable
                            className="min-w-0"
                            columns={[
                                { title: 'Language', width: '40%' },
                                { title: 'Header', width: '27%' },
                                { title: 'Footer', width: '27%' },
                                {
                                    title: 'Actions',
                                    width: '6%',
                                    hidden: true,
                                },
                            ]}
                        >
                            {Object.entries(languages).map(
                                ([language, own]) => (
                                    // Not a DataTableRow: it would keep the menu that took it away, and with it the focus.
                                    <tr
                                        key={language}
                                        className="border-b last:border-0"
                                    >
                                        <NameCell
                                            title={
                                                <>
                                                    {languageName(language)}{' '}
                                                    <span className="font-normal text-muted-foreground">
                                                        {language}
                                                    </span>
                                                </>
                                            }
                                            meta={
                                                <InputError
                                                    message={errorOf(language)}
                                                />
                                            }
                                        />
                                        {parts.map((part) => {
                                            const whose = own[part]
                                                ? 'Its own'
                                                : 'That of the site';

                                            return (
                                                <DataCell key={part}>
                                                    {saved[language] ? (
                                                        <TextLink
                                                            href={editPart(
                                                                part,
                                                                {
                                                                    query: {
                                                                        language,
                                                                    },
                                                                },
                                                            )}
                                                        >
                                                            {whose}
                                                            <span className="sr-only">
                                                                {`, ${part} in ${languageName(language)}`}
                                                            </span>
                                                        </TextLink>
                                                    ) : (
                                                        whose
                                                    )}
                                                </DataCell>
                                            );
                                        })}
                                        <DataCell className="text-right">
                                            <RowMenu
                                                label={`Actions for ${languageName(language)}`}
                                            >
                                                {parts
                                                    .filter((part) => own[part])
                                                    .map((part) => (
                                                        <DropdownMenuItem
                                                            key={part}
                                                            onSelect={() =>
                                                                onChange({
                                                                    ...languages,
                                                                    [language]:
                                                                        {
                                                                            ...own,
                                                                            [part]: false,
                                                                        },
                                                                })
                                                            }
                                                        >
                                                            <Undo2 aria-hidden="true" />
                                                            Use the {part} of
                                                            the site
                                                        </DropdownMenuItem>
                                                    ))}
                                                <DropdownMenuItem
                                                    variant="destructive"
                                                    onSelect={() =>
                                                        remove(language)
                                                    }
                                                >
                                                    <Trash2 aria-hidden="true" />
                                                    Remove
                                                    <span className="sr-only">
                                                        {' '}
                                                        {languageName(language)}
                                                    </span>
                                                </DropdownMenuItem>
                                            </RowMenu>
                                        </DataCell>
                                    </tr>
                                ),
                            )}
                        </DataTable>
                    </div>
                )}
                <FieldRow
                    id="new-language"
                    label="Add a language"
                    hint="A tag such as en, de or pt-BR. Press Add, then save."
                    error={
                        isKnown
                            ? 'The site already has this language.'
                            : Object.entries(errors).find(
                                  ([key]) =>
                                      /^languages(\/|$)/.test(key) &&
                                      !(key.split('/')[1] in languages),
                              )?.[1]
                    }
                >
                    {(control) => (
                        <div className="flex gap-2">
                            <Input
                                {...control}
                                ref={field}
                                maxLength={35}
                                autoCapitalize="none"
                                spellCheck={false}
                                value={tag}
                                onChange={(event) => setTag(event.target.value)}
                                onKeyDown={(event) => {
                                    // Enter would save the site without it.
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        add();
                                    }
                                }}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                onClick={add}
                            >
                                Add
                            </Button>
                        </div>
                    )}
                </FieldRow>
            </div>
        </SectionCard>
    );
}
