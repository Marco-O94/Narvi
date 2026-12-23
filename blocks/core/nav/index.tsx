import { PageLink } from '@/components/ui/page-link';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const layouts = {
    horizontal: 'flex-wrap gap-x-8',
    vertical: 'flex-col items-start',
};

type Props = {
    label: string;
    links: { label: string; href: string }[];
    layout?: keyof typeof layouts;
};

export default function Nav({ label, links, layout = 'horizontal' }: Props) {
    return (
        <nav aria-label={label}>
            {/* Safari drops the list semantics of an unstyled list without the role. */}
            <ul role="list" className={`flex ${own(layouts, layout)}`}>
                {links.map((link, index) => (
                    // With the text as the key, the builder would lose the one being written at each letter.
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index} className="min-w-0">
                        <PageLink
                            href={safeUrl(link.href)}
                            className="inline-flex min-h-11 max-w-full items-center rounded-sm text-base font-medium text-current/80 underline-offset-4 transition-colors hover:text-current hover:underline focus-visible:outline-2 focus-visible:outline-current aria-[current=page]:text-current aria-[current=page]:underline aria-[current=page]:decoration-2"
                        >
                            <span className="min-w-0 wrap-break-word">
                                <BlockText
                                    at={`links/${index}/label`}
                                    value={link.label}
                                />
                            </span>
                        </PageLink>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
