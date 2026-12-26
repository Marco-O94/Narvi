import { Building2, Eye, UserRound } from 'lucide-react';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { SectionCard } from '@/components/section-card';
import { language, t } from '@/lib/t';
import { cn } from '@/lib/utils';

export type PreviewedAuthor = {
    kind: 'person' | 'organization';
    name: string;
    role: string;
    about: string;
    picture: string;
    page: string;
    qualifications: string[];
    subjects: string[];
    profiles: string[];
};

/** Their picture, or a place for it. */
export function Face({
    kind,
    picture,
    className,
}: Pick<PreviewedAuthor, 'kind' | 'picture'> & { className: string }) {
    const Icon = kind === 'organization' ? Building2 : UserRound;

    return picture ? (
        <img
            // Another picture may load where the last one did not.
            key={picture}
            src={picture}
            alt=""
            className={cn(
                'shrink-0 rounded-full bg-muted object-cover',
                className,
            )}
        />
    ) : (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center rounded-full border border-dashed border-input text-muted-foreground',
                className,
            )}
        >
            <Icon aria-hidden="true" className="size-1/4 min-h-4 min-w-4" />
        </span>
    );
}

/** What nobody wrote yet, in the place where visitors would read it. They see nothing there. */
const Gap = ({ children }: { children: ReactNode }) => (
    <span className="text-xs/4.5 text-muted-foreground">{children}</span>
);

/**
 * How the byline and the author block show what is written in the form. Drawn here and not with the blocks, which take what the
 * server found and leave no place for what is missing: when those blocks change, change this too.
 */
export function AuthorPreview({ author }: { author: PreviewedAuthor }) {
    const { kind, picture, role, about, page } = author;
    const name = author.name.trim() || t('Their name');
    // Not links: nothing is to be opened from here.
    const link = 'underline underline-offset-4';

    const list = (title: string, items: string[], empty: string, of = '') => (
        <div className="min-w-0">
            <dt className="text-muted-foreground">{title}</dt>
            <dd>
                {items.length > 0 ? (
                    items.map((item, index) => (
                        // Two lines may be the same until they are saved.
                        // eslint-disable-next-line react/no-array-index-key
                        <Fragment key={index}>
                            {index > 0 && ', '}
                            <span className={of}>{item}</span>
                        </Fragment>
                    ))
                ) : (
                    <Gap>{empty}</Gap>
                )}
            </dd>
        </div>
    );

    return (
        <SectionCard icon={Eye} title={t('What visitors see')} flush>
            <div className="divide-y bg-background text-sm/6 wrap-anywhere">
                <div className="space-y-3 px-5 pt-4 pb-6 md:px-6">
                    <p className="text-xs/4 font-medium text-muted-foreground">
                        {t('Under the title of an article')}
                    </p>
                    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-y py-4 text-sm/5">
                        <div className="flex min-w-0 items-center gap-3">
                            <Face
                                kind={kind}
                                picture={picture}
                                className="size-12"
                            />
                            <div className="min-w-0">
                                <p className="text-base/6">
                                    <span className="text-muted-foreground">
                                        {t('By')}
                                    </span>{' '}
                                    <strong
                                        className={cn(
                                            'font-semibold',
                                            page.trim() && link,
                                        )}
                                    >
                                        {name}
                                    </strong>
                                </p>
                                <p className="text-muted-foreground">
                                    {role.trim() || <Gap>{t('No role')}</Gap>}
                                </p>
                            </div>
                        </div>
                        <p>
                            <span className="text-muted-foreground">
                                {t('Published', {}, 'article')}
                            </span>{' '}
                            {new Date().toLocaleDateString(language(), {
                                dateStyle: 'long',
                            })}
                        </p>
                    </div>
                </div>
                <div className="space-y-4 px-5 pt-4 pb-6 md:px-6">
                    <p className="text-xs/4 font-medium text-muted-foreground">
                        {t('On the page about them')}
                    </p>
                    <div className="rounded-lg bg-muted p-5">
                        <div className="flex items-center gap-4">
                            <Face
                                kind={kind}
                                picture={picture}
                                className="size-18"
                            />
                            <div className="min-w-0">
                                <p className="text-xl/7 font-semibold tracking-tight">
                                    {name}
                                </p>
                                {role.trim() && (
                                    <p className="text-sm/5 text-muted-foreground">
                                        {role}
                                    </p>
                                )}
                            </div>
                        </div>
                        {about.trim() ? (
                            <p className="mt-4 text-base/7 whitespace-pre-line">
                                {about.trim()}
                            </p>
                        ) : (
                            <p className="mt-4">
                                <Gap>{t('Nothing on what they know')}</Gap>
                            </p>
                        )}
                        <dl className="mt-4 grid grid-cols-[repeat(auto-fit,minmax(min(11rem,100%),1fr))] gap-x-3 gap-y-4">
                            {list(
                                t('Qualifications'),
                                author.qualifications,
                                t('None written'),
                            )}
                            {list(
                                t('Subjects'),
                                author.subjects,
                                t('None written'),
                            )}
                            {list(
                                t('Elsewhere'),
                                // As Blocks::authors() writes them.
                                author.profiles.map((address) =>
                                    address
                                        .replace(/^https:\/\/(www\.)?/i, '')
                                        .replace(/\/+$/, ''),
                                ),
                                t('No public profile'),
                                link,
                            )}
                        </dl>
                    </div>
                </div>
            </div>
        </SectionCard>
    );
}
