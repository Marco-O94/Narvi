import { Link, router, usePage } from '@inertiajs/react';
import { CornerDownRight } from 'lucide-react';
import { useState } from 'react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import { CheckboxField } from '@/components/checkbox-field';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { EmptyState } from '@/components/empty-state';
import { FieldRow } from '@/components/field-row';
import { Form } from '@/components/form';
import { ListSearch, Pagination } from '@/components/pagination';
import { TitleIcon } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import TextLink from '@/components/text-link';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { t, tx } from '@/lib/t';
import { edit as editPage } from '@/routes/admin/pages';
import { edit } from '@/routes/admin/site';
import type { Paginated } from '@/types';

export type Redirect = {
    id: number;
    path: string;
    /** Null for an address that is gone for good. */
    page: { id: number; path: string; title: string } | null;
    published: boolean;
};

/** The paths that send visitors to a page. A page adds one when its path changes. */
export function Redirects({ redirects }: { redirects: Paginated<Redirect> }) {
    return (
        <section aria-labelledby="redirects-title" className="space-y-4">
            <div className="space-y-1">
                <h2
                    id="redirects-title"
                    className="flex items-start gap-2 text-base/6 font-semibold"
                >
                    <TitleIcon icon={CornerDownRight} />
                    {t('Redirects')}
                </h2>
                <p className="max-w-prose text-sm/6 text-muted-foreground">
                    {t(
                        'Old paths that send visitors to a page, or say that a page is gone for good.',
                    )}
                </p>
            </div>
            <Toolbar end={<AddRedirect />}>
                <ListSearch
                    list={redirects}
                    label={t('Search redirects by path')}
                    name="redirects_search"
                />
            </Toolbar>
            {redirects.data.length === 0 ? (
                redirects.search ? (
                    <EmptyState
                        icon={CornerDownRight}
                        title={t('No redirect matches the search')}
                        action={
                            <Button variant="outline" asChild>
                                <Link
                                    href={edit()}
                                    preserveScroll
                                    preserveState
                                >
                                    {t('Clear search')}
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <EmptyState
                        icon={CornerDownRight}
                        title={t('No redirects yet')}
                    >
                        {t(
                            'Add one when an address that people still use has no page any more.',
                        )}
                    </EmptyState>
                )
            ) : (
                <DataList>
                    {redirects.data.map(({ id, path, page, published }) => (
                        <DataRow
                            key={id}
                            title={
                                <span className="inline-block wrap-anywhere whitespace-normal">
                                    {path}
                                </span>
                            }
                            meta={
                                <span className="flex flex-wrap items-center gap-x-3 gap-y-1 wrap-anywhere whitespace-normal">
                                    {page ? (
                                        <span>
                                            {tx('to <a>:path</a>', {
                                                a: (words) => (
                                                    <TextLink
                                                        href={editPage(page.id)}
                                                    >
                                                        {words}
                                                    </TextLink>
                                                ),
                                                path: page.path,
                                            })}
                                        </span>
                                    ) : (
                                        <span>{t('gone for good')}</span>
                                    )}
                                    {page && !published && (
                                        <span className="flex flex-wrap items-center gap-x-2">
                                            <StatusBadge state="draft">
                                                {t('Draft page')}
                                            </StatusBadge>
                                            {t('visitors get “not found”')}
                                        </span>
                                    )}
                                </span>
                            }
                            actions={
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            aria-label={t(
                                                'Delete the redirect from :path',
                                                { path },
                                            )}
                                        >
                                            {t('Delete')}
                                        </Button>
                                    }
                                    title={t('Delete this redirect?')}
                                    description={t(
                                        page
                                            ? 'Visitors who open :path will get “not found”.'
                                            : 'Search engines will no longer be told that :path is gone for good. Visitors still get “not found”.',
                                        { path },
                                    )}
                                    confirmLabel={t('Delete')}
                                    form={SiteController.destroyRedirect.form(
                                        id,
                                    )}
                                />
                            }
                        />
                    ))}
                </DataList>
            )}
            <Pagination
                list={redirects}
                label={t('Redirects')}
                // Not links: they would discard what is not saved in the other sections.
                onSelect={(url) =>
                    router.get(
                        url,
                        {},
                        { preserveScroll: true, preserveState: true },
                    )
                }
            />
        </section>
    );
}

const path = {
    maxLength: 255,
    autoCapitalize: 'none',
    spellCheck: false,
} as const;

/** With "?redirect_from=/old" in the address the form is open, and the old path is filled in. */
function AddRedirect() {
    const from = new URLSearchParams(
        usePage().url.split('#')[0].split('?')[1],
    ).get('redirect_from');
    const [open, setOpen] = useState(from !== null);
    const [gone, setGone] = useState(false);

    const close = () => {
        setOpen(false);
        setGone(false);

        if (from !== null) {
            // It was for this one redirect: not for the next one, and not for a reload.
            const url = new URL(window.location.href);
            url.searchParams.delete('redirect_from');
            router.replace({
                url: url.pathname + url.search + url.hash,
                preserveScroll: true,
                preserveState: true,
            });
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(open) => (open ? setOpen(true) : close())}
        >
            <DialogTrigger asChild>
                <Button variant="outline" className="text-foreground">
                    {t('Add redirect')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('Add a redirect')}</DialogTitle>
                <DialogDescription>
                    {t('It works as soon as you add it.')}
                </DialogDescription>
                <Form
                    {...SiteController.storeRedirect.form()}
                    transform={(data) => ({ ...data, gone })}
                    options={{ preserveScroll: true }}
                    onSuccess={close}
                    noValidate
                    // As in every field. The box is a button, and does nothing at Enter.
                    onKeyDown={(event) => {
                        if (
                            event.key === 'Enter' &&
                            (event.target as Element).matches('[role=checkbox]')
                        ) {
                            event.currentTarget
                                .querySelector<HTMLElement>('[type=submit]')
                                ?.click();
                        }
                    }}
                    className="space-y-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <FieldRow
                                id="redirect-path"
                                label={t('From', {}, 'redirect')}
                                hint={t(
                                    'The old path, as it was: capital letters count.',
                                )}
                                error={errors.path}
                                required
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        {...path}
                                        name="path"
                                        placeholder="/old-offer"
                                        defaultValue={from ?? undefined}
                                    />
                                )}
                            </FieldRow>
                            <CheckboxField
                                label={t('Gone for good')}
                                hint={t(
                                    'Nothing replaces the old page, and search engines are told so.',
                                )}
                                checked={gone}
                                onChange={setGone}
                            />
                            {!gone && (
                                <FieldRow
                                    id="redirect-target"
                                    label={t('To', {}, 'redirect')}
                                    hint={t('The path of a page of this site.')}
                                    error={errors.target}
                                    required
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            {...path}
                                            name="target"
                                            placeholder="/offers"
                                        />
                                    )}
                                </FieldRow>
                            )}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        {t('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {t('Add redirect')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
