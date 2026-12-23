import { Check } from 'lucide-react';
import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const styles = {
    unordered: 'list-disc ps-6 marker:font-semibold marker:text-current/70',
    ordered: 'list-decimal marker:font-semibold marker:text-current/70',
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
            className={`space-y-3 leading-7 ${own(styles, style)} ${style === 'ordered' ? (items.length > 9 ? 'ps-7' : 'ps-5') : ''}`}
        >
            {items.map((item, index) =>
                style === 'check' ? (
                    // The points hold no state. With the text as the key, the builder would lose the one being written at each letter.
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index} className="flex gap-3">
                        <span className="mt-1 grid size-5 shrink-0 place-items-center rounded-full bg-success-soft text-success">
                            <Check
                                aria-hidden="true"
                                strokeWidth={3}
                                className="size-3"
                            />
                        </span>
                        <span className="min-w-0 wrap-break-word">
                            <BlockText
                                at={`items/${index}`}
                                value={item}
                                format="inline"
                            />
                        </span>
                    </li>
                ) : (
                    // eslint-disable-next-line react/no-array-index-key
                    <li key={index} className="wrap-break-word">
                        <BlockText
                            at={`items/${index}`}
                            value={item}
                            format="inline"
                        />
                    </li>
                ),
            )}
        </Tag>
    );
}
