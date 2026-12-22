import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const layouts = {
    horizontal: 'flex-wrap gap-x-6',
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
                {links.map((link) => (
                    <li key={`${link.label} ${link.href}`} className="min-w-0">
                        <a
                            href={safeUrl(link.href)}
                            className="inline-block max-w-full rounded-sm py-2 font-medium wrap-break-word underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-current"
                        >
                            {link.label}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
