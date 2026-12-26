import { CalendarSearch, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { PageHeader } from '@/components/page';
import { RowMenu } from '@/components/row-menu';
import { SectionCard } from '@/components/section-card';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { t } from '@/lib/t';
import type { OfferHead } from '@/pages/modules/booking/offers';
import { askedOf, Trial } from '@/pages/modules/booking/trial';
import type { TrialOffer } from '@/pages/modules/booking/trial';

const address = '/admin/booking/offers';

/** What the two screens of an offer have in common. */
export function OfferHeader({
    offer,
    part,
    menu,
    actions,
}: {
    offer: OfferHead;
    part: 'offer' | 'terms';
    /** More items of the menu, before the one that deletes. */
    menu?: ReactNode;
    actions?: ReactNode;
}) {
    const [deleting, setDeleting] = useState(false);
    const own = `${address}/${offer.id}`;

    return (
        <div className="contents [&>[data-bar]]:border-transparent [&>nav]:mt-2 [&>nav]:mb-6">
            <PageHeader
                sticky
                title={offer.title}
                status={
                    <StatusBadge state={offer.published ? 'done' : 'draft'}>
                        {offer.published
                            ? t('Published', {}, 'offers')
                            : t('Draft')}
                    </StatusBadge>
                }
                actions={
                    <>
                        <RowMenu
                            label={t('More actions for :name', {
                                name: offer.title,
                            })}
                            boxed
                        >
                            {menu}
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => setDeleting(true)}
                            >
                                <Trash2 aria-hidden="true" />
                                {t('Delete offer')}
                            </DropdownMenuItem>
                        </RowMenu>
                        {actions}
                    </>
                }
            />
            <SectionNav
                label={t('Parts of the offer')}
                value={part}
                items={[
                    { id: 'offer', title: t('Offer'), href: own },
                    {
                        id: 'terms',
                        title: t('Prices and conditions'),
                        href: `${own}/terms`,
                        badge: !offer.has_price && (
                            <StatusBadge state="improve">
                                {t('No price')}
                            </StatusBadge>
                        ),
                    },
                ]}
            />
            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={t('Delete :name?', { name: offer.title })}
                description={t(
                    'Nobody can book it any more, and it does not come back. The bookings that are there stay as they are. To stop for a while, unpublish it.',
                )}
                confirmLabel={t('Delete offer')}
                data={{ revision: offer.revision }}
                conflictHint={t('Reload to see it as it is.')}
                form={{ action: own, method: 'delete' }}
            />
        </div>
    );
}

/** What visitors would get, by what is saved. */
export function TryCard({ offer }: { offer: TrialOffer }) {
    const [asked, setAsked] = useState(() => askedOf(offer));

    return (
        <SectionCard
            icon={CalendarSearch}
            title={t('Try a date')}
            description={t('What a visitor is offered with what is saved.')}
        >
            <Trial offer={offer} asked={asked} onAsk={setAsked} />
        </SectionCard>
    );
}

export const offerBreadcrumbs = (offer: OfferHead | null, part?: string) => [
    { title: t('Offers'), href: address },
    {
        title: offer?.title ?? t('New offer'),
        href: offer ? `${address}/${offer.id}` : address,
    },
    ...(part && offer
        ? [{ title: part, href: `${address}/${offer.id}/terms` }]
        : []),
];
