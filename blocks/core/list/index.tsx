import { Check } from 'lucide-react';
import { own } from '@/lib/own';

const styles = {
    unordered: 'list-disc ps-6 marker:text-current/60',
    ordered: 'list-decimal ps-6 marker:text-current/60',
    check: '',
};

type Props = {
    items: string[];
    style?: keyof typeof styles;
};

export default function List({ items, style = 'unordered' }: Props) {
    const Tag = style === 'ordered' ? 'ol' : 'ul';

    return (
        // Safari drops the list semantics of a list without markers unless it has the role.
        <Tag
            role={style === 'check' ? 'list' : undefined}
            className={`space-y-2 ${own(styles, style)}`}
        >
            {items.map((item) =>
                style === 'check' ? (
                    <li key={item} className="flex gap-3">
                        <Check
                            aria-hidden="true"
                            className="mt-1 size-4 shrink-0"
                        />
                        <span className="min-w-0 wrap-break-word">{item}</span>
                    </li>
                ) : (
                    <li key={item} className="wrap-break-word">
                        {item}
                    </li>
                ),
            )}
        </Tag>
    );
}
