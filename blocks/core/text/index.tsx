import { own } from '@/lib/own';

const sizes = {
    sm: 'space-y-3 text-sm/6',
    md: 'space-y-4 text-base/7',
    lg: 'space-y-5 text-lg/8 @2xl:text-xl/8',
};

const aligns = {
    start: 'text-start',
    center: 'mx-auto text-center',
    end: 'ms-auto text-end',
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
            className={`w-full max-w-prose text-pretty wrap-break-word ${own(sizes, size)} ${own(aligns, align)} ${own(tones, tone)}`}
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
