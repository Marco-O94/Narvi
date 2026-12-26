import { blockButtonVariants } from '@/components/ui/block-button';
import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';

type Props = {
    label: string;
    href: string;
    variant?: 'primary' | 'secondary' | 'outline' | 'link';
    size?: 'sm' | 'md' | 'lg';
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
            className={blockButtonVariants({ variant, size })}
        >
            <span className="min-w-0 wrap-break-word">
                <BlockText at="label" value={label} />
            </span>
        </a>
    );
}
