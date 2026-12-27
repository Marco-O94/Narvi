import { ActionButton } from '@/blocks/actions';
import type { Action } from '@/blocks/actions';
import { blockButtonVariants } from '@/components/ui/block-button';
import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';

type Props = {
    label: string;
    href?: string;
    action?: Action;
    variant?: 'primary' | 'secondary' | 'outline' | 'link';
    size?: 'sm' | 'md' | 'lg';
    newTab?: boolean;
};

export default function Button({
    label,
    href,
    action,
    variant = 'primary',
    size = 'md',
    newTab = false,
}: Props) {
    const look = blockButtonVariants({ variant, size });
    const words = (
        <span className="min-w-0 wrap-break-word">
            <BlockText at="label" value={label} />
        </span>
    );

    return action ? (
        <ActionButton does={action} className={look}>
            {words}
        </ActionButton>
    ) : (
        <a
            href={href && safeUrl(href)}
            target={newTab ? '_blank' : undefined}
            rel={newTab ? 'noopener noreferrer' : undefined}
            className={look}
        >
            {words}
        </a>
    );
}
