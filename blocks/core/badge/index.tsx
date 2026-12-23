import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';

const tones = {
    primary: 'bg-primary text-primary-foreground',
    muted: 'bg-muted text-foreground',
    outline: 'inset-ring inset-ring-current/40',
};

type Props = {
    text: string;
    tone?: keyof typeof tones;
};

export default function Badge({ text, tone = 'muted' }: Props) {
    return (
        <p
            className={`w-fit max-w-full rounded-full px-3 py-1 text-sm/5 font-semibold wrap-break-word ${own(tones, tone)}`}
        >
            <BlockText at="text" value={text} />
        </p>
    );
}
