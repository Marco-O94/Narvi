import type { PageDocument } from '@/components/builder/document';
import { Languages } from '@/components/builder/languages';
import type { StoredPage } from '@/components/builder/save';
import { CheckboxField } from '@/components/checkbox-field';
import { FieldRow } from '@/components/field-row';
import { ShareImageField } from '@/components/share-image-field';
import { LinkPreview } from '@/components/site/link-preview';
import TextLink from '@/components/text-link';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { edit } from '@/routes/admin/site';

/** What the public site uses for a page that says nothing else. */
export type SiteDefaults = {
    url: string;
    name: string;
    description: string | null;
    share_image: string | null;
    discourage_search: boolean;
    /** That of the site first. */
    languages?: string[];
};

/** About what a search engine shows. It cuts by width, so this is only a hint. */
const shownTitle = 60;

/** What the page is, apart from its blocks. */
export function PageTab({
    doc,
    page,
    isDirty,
    errors,
    redirect,
    site,
    canEditSite,
    onChange,
    onSave,
}: {
    doc: PageDocument;
    page: StoredPage | null;
    isDirty: boolean;
    errors: Record<string, string>;
    /** The question about the path that visitors know. Null while there is none. */
    redirect: {
        from: string;
        keep: boolean;
        onKeep: (keep: boolean) => void;
    } | null;
    site: SiteDefaults | undefined;
    canEditSite: boolean;
    onChange: (values: Partial<PageDocument>) => void;
    onSave: () => void;
}) {
    const named =
        doc.path === '/' && doc.title === site?.name
            ? doc.title
            : `${doc.title} · ${site?.name}`;
    const title = doc.seo_title.trim() || named;

    return (
        <form
            noValidate
            className="space-y-5 p-4"
            onSubmit={(event) => {
                event.preventDefault();
                onSave();
            }}
        >
            {/* Enter in a field saves. */}
            <button type="submit" hidden />
            <FieldRow
                id="title"
                label="Title"
                required
                hint="The name of the page. The browser tab shows it, unless there is a title for search engines. The page itself does not."
                error={errors.title}
            >
                {(control) => (
                    <Input
                        {...control}
                        maxLength={255}
                        value={doc.title}
                        onChange={(event) =>
                            onChange({ title: event.target.value })
                        }
                    />
                )}
            </FieldRow>

            <div className="space-y-3">
                <FieldRow
                    id="path"
                    label="Path"
                    required
                    hint="Where the page is, such as /about/team. / is the home page."
                    error={errors.path}
                >
                    {(control) => (
                        <Input
                            {...control}
                            maxLength={255}
                            autoCapitalize="none"
                            spellCheck={false}
                            value={doc.path}
                            onChange={(event) =>
                                onChange({ path: event.target.value })
                            }
                        />
                    )}
                </FieldRow>
                {redirect && (
                    <CheckboxField
                        label={`Redirect ${redirect.from} to the new path`}
                        hint="Links and search results that lead to the old path keep working."
                        checked={redirect.keep}
                        onChange={redirect.onKeep}
                    />
                )}
            </div>

            {doc.language !== undefined && (
                <Languages
                    doc={doc}
                    page={page}
                    languages={site?.languages ?? []}
                    isDirty={isDirty}
                    errors={errors}
                    onChange={onChange}
                />
            )}

            <FieldRow
                id="layout"
                label="Layout"
                hint="A blank page holds everything: visitors see no header and no footer of the site."
                error={errors.layout}
            >
                {(control) => (
                    <Select
                        value={doc.layout}
                        onValueChange={(layout) =>
                            onChange({
                                layout: layout as PageDocument['layout'],
                            })
                        }
                    >
                        <SelectTrigger {...control} className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="template">
                                Header and footer of the site
                            </SelectItem>
                            <SelectItem value="blank">Blank page</SelectItem>
                        </SelectContent>
                    </Select>
                )}
            </FieldRow>

            <FieldRow
                id="description"
                label="Description"
                hint="One or two sentences for search engines."
                error={errors.description}
            >
                {(control) => (
                    <Textarea
                        {...control}
                        rows={3}
                        value={doc.description}
                        onChange={(event) =>
                            onChange({ description: event.target.value })
                        }
                    />
                )}
            </FieldRow>

            <FieldRow
                id="seo-title"
                label="Title for search engines"
                hint={`It takes the place of the title in the browser tab too. Leave it empty to use the title and the name of the site. Search engines show about ${shownTitle} characters, and this one has ${title.length}.`}
                error={errors.seo_title}
            >
                {(control) => (
                    <Input
                        {...control}
                        maxLength={255}
                        value={doc.seo_title}
                        onChange={(event) =>
                            onChange({ seo_title: event.target.value })
                        }
                    />
                )}
            </FieldRow>

            <ShareImageField
                value={doc.share_image}
                hint="Leave it empty to use the one of the site."
                error={errors.share_image}
                onChange={(src) => onChange({ share_image: src })}
            />

            <CheckboxField
                label="Hide from search engines"
                hint="Asks them to leave this page out of their results. Anyone with the link can still open it."
                checked={doc.noindex}
                onChange={(noindex) => onChange({ noindex })}
            />

            {site && (
                <LinkPreview
                    address={`${site.url.replace(/^https?:\/\//, '')}${doc.path === '/' ? '' : doc.path}`}
                    name={title}
                    shared={doc.seo_title.trim() || doc.title}
                    description={
                        doc.description.trim() || (site.description ?? '')
                    }
                    image={doc.share_image || (site.share_image ?? '')}
                    hidden={doc.noindex || site.discourage_search}
                />
            )}

            <p className="border-t pt-4 text-xs/5 text-muted-foreground">
                The header, the footer and the theme are shared by every page.{' '}
                {canEditSite ? (
                    <TextLink href={edit()}>Change them under Site</TextLink>
                ) : (
                    'An administrator changes them under Site.'
                )}
            </p>
        </form>
    );
}
