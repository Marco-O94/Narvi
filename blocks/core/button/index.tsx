import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const variants = {
    primary: 'bg-primary text-primary-foreground hover:bg-primary/90',
    secondary: 'bg-secondary text-secondary-foreground hover:bg-secondary/80',
    outline:
        'bg-background text-foreground inset-ring inset-ring-input hover:bg-accent hover:text-accent-foreground',
    link: 'underline underline-offset-4 hover:no-underline',
};

const sizes = {
    sm: 'px-3 py-1.5 text-sm',
    md: 'px-4 py-2 text-base',
    lg: 'px-6 py-3 text-lg',
};

type Props = {
    label: string;
    href: string;
    variant?: keyof typeof variants;
    size?: keyof typeof sizes;
    newTab?: boolean;
};

export default function Button({
    label,
    href,
    variant = 'primary',
    size = 'md',
    newTab = false,
}: Props) {
    return (
        <a
            href={safeUrl(href)}
            target={newTab ? '_blank' : undefined}
            rel={newTab ? 'noopener noreferrer' : undefined}
            // The focus outline is inside the button, where its text colour always contrasts.
            className={`inline-block max-w-full self-start rounded-md text-center font-medium wrap-break-word transition-colors focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-current ${own(variants, variant)} ${own(sizes, size)}`}
        >
            {label}
        </a>
    );
}
