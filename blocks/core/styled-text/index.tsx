import { BlockText } from '@/lib/block-text';
import { own } from '@/lib/own';
import { safeUrl } from '@/lib/safe-url';

const sizes = {
    xs: 'text-xs/5',
    sm: 'text-sm/6',
    md: 'text-base/7',
    lg: 'text-lg/7',
    xl: 'text-xl/7',
    '2xl': 'text-2xl/8 @2xl:text-3xl/9',
    '3xl': 'text-4xl/[1.1] @2xl:text-5xl/[1.08]',
    '4xl': 'text-5xl/[1.05] @2xl:text-6xl/[1.03] @5xl:text-7xl/[1.02]',
};

const weights = {
    regular: 'font-normal',
    medium: 'font-medium',
    semibold: 'font-semibold',
};

const tones = {
    default: '',
    // Derived from the inherited colour, so it stays readable on every background.
    muted: 'text-current/80',
    highlight: 'text-highlight',
};

const fonts = { body: 'font-sans', heading: 'font-heading' };

const spacings = {
    normal: '',
    tight: 'tracking-tight',
    wide: 'tracking-wide',
};

const aligns = {
    start: 'text-start',
    center: 'text-center',
    end: 'text-end',
};

type Props = {
    text: string;
    level?: 1 | 2 | 3 | 4 | 5 | 6;
    size?: keyof typeof sizes;
    weight?: keyof typeof weights;
    tone?: keyof typeof tones;
    font?: keyof typeof fonts;
    spacing?: keyof typeof spacings;
    align?: keyof typeof aligns;
    href?: string;
};

export default function StyledText({
    text,
    level,
    size = 'md',
    weight = 'regular',
    tone = 'default',
    font,
    spacing = 'normal',
    align = 'start',
    href,
}: Props) {
    const Tag = level ? (`h${level}` as const) : 'p';
    const family = font ?? (level ? 'heading' : 'body');

    return (
        <Tag
            className={`text-balance wrap-break-word ${own(sizes, size)} ${own(weights, weight)} ${own(tones, tone)} ${own(fonts, family)} ${own(spacings, spacing)} ${own(aligns, align)}`}
        >
            {href ? (
                <a
                    href={
                        href.startsWith('mailto:')
                            ? `mailto:${href.slice(7)}`
                            : href.startsWith('tel:')
                              ? `tel:${href.slice(4)}`
                              : safeUrl(href)
                    }
                    className={`inline-flex min-h-11 max-w-full items-center rounded-sm underline-offset-4 hover:underline hover:decoration-2 focus-visible:outline-2 focus-visible:outline-current ${family === 'body' ? 'underline decoration-1' : ''}`}
                >
                    <span className="min-w-0 wrap-break-word">
                        <BlockText at="text" value={text} />
                    </span>
                </a>
            ) : (
                <BlockText at="text" value={text} />
            )}
        </Tag>
    );
}
