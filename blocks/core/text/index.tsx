import { own } from '@/lib/own';

const sizes = {
    sm: 'space-y-3 text-sm',
    md: 'space-y-4 text-base',
    lg: 'space-y-5 text-lg sm:text-xl',
};

const aligns = {
    start: 'text-start',
    center: 'text-center',
    end: 'text-end',
};

const tones = {
    default: '',
    // Derived from the inherited colour, so it stays readable on every section background.
    muted: 'text-current/80',
};

type Props = {
    text: string;
    size?: keyof typeof sizes;
    align?: keyof typeof aligns;
    tone?: keyof typeof tones;
};

export default function Text({
    text,
    size = 'md',
    align = 'start',
    tone = 'default',
}: Props) {
    return (
        <div
            className={`wrap-break-word ${own(sizes, size)} ${own(aligns, align)} ${own(tones, tone)}`}
        >
            {text
                .trim()
                .split(/\n\s*\n/)
                .map((paragraph, index) => (
                    // Paragraphs have no identity of their own, and they hold no state.
                    // eslint-disable-next-line react/no-array-index-key
                    <p key={index}>{paragraph}</p>
                ))}
        </div>
    );
}
