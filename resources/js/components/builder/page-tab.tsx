import { FileText, LayoutTemplate, Share2 } from 'lucide-react';
import type { ComponentProps, SubmitEvent } from 'react';
import type { PageDocument } from '@/components/builder/document';
import { Group } from '@/components/builder/group';
import { Languages } from '@/components/builder/languages';
import { ModuleParts } from '@/components/builder/module-parts';
import type { ModulePart } from '@/components/builder/module-parts';
import type { StoredPage } from '@/components/builder/save';
import { CheckboxField } from '@/components/checkbox-field';
import { FieldRow } from '@/components/field-row';
import { ShareImageField } from '@/components/share-image-field';
import type { SiteTokens } from '@/components/blocks/site-theme';
import { PageThemeFields } from '@/components/site/theme-fields';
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
import { t, tx } from '@/lib/t';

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
    tokens,
    redirect,
    site,
    canEditSite,
    parts,
    onChange,
    onSave,
    onDirtyParts,
}: {
    doc: PageDocument;
    page: StoredPage | null;
    isDirty: boolean;
    errors: Record<string, string>;
    /** The colours of the page as it is now. */
    tokens?: SiteTokens;
    /** The question about the path that visitors know. Null while there is none. */
    redirect: {
        from: string;
        keep: boolean;
        onKeep: (keep: boolean) => void;
    } | null;
    site: SiteDefaults | undefined;
    canEditSite: boolean;
    parts: ModulePart[];
    onChange: (values: Partial<PageDocument>) => void;
    onSave: () => void;
    onDirtyParts: ComponentProps<typeof ModuleParts>['onDirty'];
}) {
    const named =
        doc.path === '/' && doc.title === site?.name
            ? doc.title
            : `${doc.title} · ${site?.name}`;
    const title = doc.seo_title.trim() || named;

    const isHidden = doc.noindex || site?.discourage_search === true;
    const problem = (...names: string[]) =>
        names
            .map((name) => errors[name])
            .filter(Boolean)
            .join(' ');
    // Two, because the parts of the modules between them have forms of their own.
    const form = {
        noValidate: true,
        onSubmit: (event: SubmitEvent) => {
            event.preventDefault();
            onSave();
        },
    };

    return (
        <>
            <form {...form}>
                {/* Enter in a field saves. */}
                <button type="submit" hidden />
                <Group
                    icon={FileText}
                    title={t('General')}
                    summary={doc.path}
                    problem={problem('title', 'path')}
                    startsOpen
                >
                    <FieldRow
                        id="title"
                        label={t('Title')}
                        required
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
                            label={t('Path')}
                            required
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
                            <div className="rounded-md bg-muted p-3">
                                <CheckboxField
                                    label={t(
                                        'Redirect :path here, so old links keep working',
                                        { path: redirect.from },
                                    )}
                                    checked={redirect.keep}
                                    onChange={redirect.onKeep}
                                />
                            </div>
                        )}
                    </div>
                </Group>

                {doc.language !== undefined && (
                    <Languages
                        doc={doc}
                        page={page}
                        languages={site?.languages ?? []}
                        isDirty={isDirty}
                        errors={errors}
                        problem={problem('language', 'translation_of')}
                        onChange={onChange}
                    />
                )}
            </form>

            <ModuleParts
                parts={parts.filter(({ last }) => !last)}
                onDirty={onDirtyParts}
            />

            <form {...form}>
                <button type="submit" hidden />
                <Group
                    icon={Share2}
                    title={t('Search and sharing')}
                    summary={isHidden ? t('Hidden from search') : ''}
                    problem={problem(
                        'description',
                        'seo_title',
                        'share_image',
                        'noindex',
                    )}
                >
                    {site && (
                        <LinkPreview
                            compact
                            address={`${site.url.replace(/^https?:\/\//, '')}${doc.path === '/' ? '' : doc.path}`}
                            name={title}
                            shared={doc.seo_title.trim() || doc.title}
                            description={
                                doc.description.trim() ||
                                (site.description ?? '')
                            }
                            image={doc.share_image || (site.share_image ?? '')}
                            hidden={isHidden}
                        />
                    )}

                    <FieldRow
                        id="description"
                        label={t('Description')}
                        error={errors.description}
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                rows={3}
                                value={doc.description}
                                onChange={(event) =>
                                    onChange({
                                        description: event.target.value,
                                    })
                                }
                            />
                        )}
                    </FieldRow>

                    <div className="relative">
                        <FieldRow
                            id="seo-title"
                            label={t('Title for search engines')}
                            error={errors.seo_title}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    maxLength={255}
                                    // What is shown for as long as it is empty.
                                    placeholder={doc.title ? named : undefined}
                                    value={doc.seo_title}
                                    onChange={(event) =>
                                        onChange({
                                            seo_title: event.target.value,
                                        })
                                    }
                                />
                            )}
                        </FieldRow>
                        {title.length > shownTitle && (
                            <span className="absolute top-0 right-0 text-xs/4 text-muted-foreground tabular-nums">
                                {tx(
                                    ':count<rest> characters</rest> of about :most',
                                    {
                                        count: title.length,
                                        most: shownTitle,
                                        rest: (words) => (
                                            <span className="sr-only">
                                                {words}
                                            </span>
                                        ),
                                    },
                                )}
                            </span>
                        )}
                    </div>

                    <ShareImageField
                        value={doc.share_image}
                        hint={t('About 1200 × 630 pixels.')}
                        error={errors.share_image}
                        onChange={(src) => onChange({ share_image: src })}
                    />

                    <CheckboxField
                        label={t('Hide from search engines')}
                        hint={t('Anyone with the link can still open it.')}
                        checked={doc.noindex}
                        onChange={(noindex) => onChange({ noindex })}
                    />
                </Group>

                <Group
                    icon={LayoutTemplate}
                    title={t('Layout')}
                    summary={doc.layout === 'blank' ? t('Blank page') : ''}
                    problem={problem(
                        'layout',
                        'appearance',
                        ...Object.keys(errors).filter((name) =>
                            name.startsWith('theme'),
                        ),
                    )}
                >
                    <FieldRow
                        id="layout"
                        label={t('Header and footer')}
                        error={errors.layout}
                    >
                        {(control) => (
                            <Select
                                value={doc.layout}
                                onValueChange={(layout) =>
                                    onChange({
                                        layout: layout as PageDocument['layout'],
                                        // Next to the header of the site there is no other look.
                                        ...(layout !== 'blank' && {
                                            theme: null,
                                        }),
                                    })
                                }
                            >
                                <SelectTrigger {...control} className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="template">
                                        {t('Those of the site')}
                                    </SelectItem>
                                    <SelectItem value="blank">
                                        {t('None (blank page)')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        )}
                    </FieldRow>
                    {canEditSite && (
                        <TextLink href={edit()}>
                            {t('Change the header and the footer')}
                        </TextLink>
                    )}
                    <FieldRow
                        id="appearance"
                        label={t('Colours')}
                        hint={t(
                            'Light and dark are for a page with a design of its own. Next to the other pages of the site it stands out.',
                        )}
                        error={errors.appearance}
                    >
                        {(control) => (
                            <Select
                                value={doc.appearance}
                                onValueChange={(appearance) =>
                                    onChange({
                                        appearance:
                                            appearance as PageDocument['appearance'],
                                    })
                                }
                            >
                                <SelectTrigger {...control} className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="auto">
                                        {t('As the visitor prefers')}
                                    </SelectItem>
                                    <SelectItem value="light">
                                        {t('Always light')}
                                    </SelectItem>
                                    <SelectItem value="dark">
                                        {t('Always dark')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        )}
                    </FieldRow>
                    {doc.layout === 'blank' && (
                        <PageThemeFields
                            value={doc.theme}
                            tokens={tokens}
                            errors={errors}
                            onChange={(theme) => onChange({ theme })}
                        />
                    )}
                </Group>
            </form>

            <ModuleParts
                parts={parts.filter(({ last }) => last)}
                onDirty={onDirtyParts}
            />
        </>
    );
}
