import { ActionButton } from '@/blocks/actions';
import type { Action } from '@/blocks/actions';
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
    // Of the page around it, as the other sizes are, and not of the window.
    '5xl': 'text-[clamp(3.5rem,14cqw,13rem)]/[0.95]',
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
    direction?: 'horizontal' | 'vertical';
    href?: string;
    action?: Action;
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
    direction = 'horizontal',
    href,
    action,
}: Props) {
    const Tag = level ? (`h${level}` as const) : 'p';
    const family = font ?? (level ? 'heading' : 'body');

    const words =
        direction === 'vertical' ? (
            <span className="inline-block text-start align-top [writing-mode:vertical-rl]">
                <BlockText at="text" value={text} />
            </span>
        ) : (
            <BlockText at="text" value={text} />
        );

    const pressed = `inline-flex min-h-11 max-w-full items-center rounded-sm underline-offset-4 hover:underline hover:decoration-2 focus-visible:outline-2 focus-visible:outline-current ${family === 'body' ? 'underline decoration-1' : ''}`;
    const inside = <span className="min-w-0 wrap-break-word">{words}</span>;

    return (
        <Tag
            className={`text-balance wrap-break-word ${own(sizes, size)} ${own(weights, weight)} ${own(tones, tone)} ${own(fonts, family)} ${own(spacings, spacing)} ${own(aligns, align)}`}
        >
            {action ? (
                <ActionButton
                    does={action}
                    className={`[text-align:inherit] text-balance ${pressed}`}
                >
                    {inside}
                </ActionButton>
            ) : href ? (
                <a
                    href={
                        href.startsWith('mailto:')
                            ? `mailto:${href.slice(7)}`
                            : href.startsWith('tel:')
                              ? `tel:${href.slice(4)}`
                              : safeUrl(href)
                    }
                    className={pressed}
                >
                    {inside}
                </a>
            ) : (
                words
            )}
        </Tag>
    );
}
