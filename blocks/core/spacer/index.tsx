import { own } from '@/lib/own';

const sizes = {
    xs: 'h-[calc(--spacing(6)*var(--density))]',
    sm: 'h-[calc(--spacing(10)*var(--density))]',
    md: 'h-[calc(--spacing(16)*var(--density))]',
    lg: 'h-[calc(--spacing(24)*var(--density))]',
    xl: 'h-[calc(--spacing(36)*var(--density))]',
};

type Props = { size?: keyof typeof sizes };

export default function Spacer({ size = 'md' }: Props) {
    return (
        <div aria-hidden="true" className={`shrink-0 ${own(sizes, size)}`} />
    );
}
