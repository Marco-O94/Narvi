import { usePage } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { t } from '@/lib/t';

/** What uses a block or an image. */
export type Use = {
    /** Such as 'page "Team" (/team)'. */
    name: string;
    /** The screen that changes it. */
    href: string | null;
};

const openIt = (href: string) => {
    if (href.startsWith('/admin/pages/')) {
        return t('Open the page');
    }

    return href.startsWith('/admin/blocks/')
        ? t('Open the block')
        : t('Open it');
};

/**
 * Beside a reason why something in use was refused, the link to what uses it. The server sends the addresses as "usedAt", by the
 * keys of the reasons, because an error holds only text.
 */
export function UsedAt({ reason }: { reason: string }) {
    const { usedAt } = usePage().flash as {
        usedAt?: Record<string, string>;
    };
    const href = usedAt?.[reason];

    return href ? (
        <>
            {' '}
            <TextLink href={href} className="text-inherit">
                {openIt(href)}
            </TextLink>
        </>
    ) : null;
}

/** Everything that uses a block or an image, for the part "Used in" of its details. */
export function UsedIn({ uses }: { uses: Use[] }) {
    return (
        <ul className="max-h-80 overflow-y-auto">
            {uses.map(({ name, href }, index) => {
                const words = name[0].toUpperCase() + name.slice(1);

                return (
                    // Two products can have one title.
                    <li key={index} className="wrap-anywhere">
                        {href ? (
                            <TextLink href={href}>{words}</TextLink>
                        ) : (
                            words
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
