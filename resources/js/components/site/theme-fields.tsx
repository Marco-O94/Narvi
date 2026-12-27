import { Moon, Sun } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import type { SiteTokens } from '@/components/blocks/site-theme';
import { wordOf } from '@/components/blocks/schema';
import { ImageInput } from '@/components/blocks/image-input';
import { FieldRow } from '@/components/field-row';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { inWords } from '@/lib/error-words';
import { msg, t, tx } from '@/lib/t';

export type Mode = keyof SiteTokens;
export type Colours = Record<Mode, string>;
/** What a design has of its own, or null where the rest of the theme says it. */
export type Own = Record<Mode, string | null>;

export const modes = [
    {
        mode: 'light',
        label: msg('Light'),
        theme: msg('Light theme'),
        of: msg(':colour, light theme'),
        icon: Sun,
    },
    {
        mode: 'dark',
        label: msg('Dark'),
        theme: msg('Dark theme'),
        of: msg(':colour, dark theme'),
        icon: Moon,
    },
] as const;

/** What a site or a page has in place of the family of backgrounds and texts. */
export const ownColours = [
    {
        name: 'background',
        label: msg('Page colour'),
        hint: msg(
            'Only for a design with its own. Cards, borders and muted texts follow it. Leave it empty for that of “Backgrounds and texts”.',
        ),
        token: '--background',
    },
    {
        name: 'text',
        label: msg('Text colour'),
        hint: msg('Leave it empty for that of “Backgrounds and texts”.'),
        token: '--foreground',
    },
] as const;

export const colours = [
    {
        name: 'primary',
        label: msg('Main colour'),
        hint: msg('Buttons and links.'),
    },
    {
        name: 'band',
        label: msg('Band colour'),
        hint: msg(
            'Background of highlighted sections and cards. Choose a dark or very light colour, or text cannot be read.',
        ),
    },
] as const;

/** The names of the lists in App\Theme::options(). */
export const choices = [
    {
        name: 'neutral',
        options: 'neutral',
        label: msg('Backgrounds and texts'),
    },
    { name: 'font_heading', options: 'font', label: msg('Font of titles') },
    { name: 'font_body', options: 'font', label: msg('Font of texts') },
    { name: 'radius', options: 'radius', label: msg('Corners') },
    { name: 'density', options: 'density', label: msg('Space') },
    { name: 'texture', options: 'texture', label: msg('Texture') },
] as const;

const none: Own = { light: null, dark: null };

type Shared = {
    name: string;
    label: string;
    hint: string;
    errors: Record<string, string>;
};

const Pair = ({
    name,
    label,
    hint,
    children,
}: Omit<Shared, 'errors'> & { children: ReactNode }) => (
    <fieldset aria-describedby={`theme-${name}-hint`} className="min-w-0">
        <legend className="text-sm/5 font-medium">{label}</legend>
        <p
            id={`theme-${name}-hint`}
            className="mt-1 text-xs/5 text-pretty text-muted-foreground"
        >
            {hint}
        </p>
        <div className="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] items-start gap-4">
            {children}
        </div>
    </fieldset>
);

/** A colour of the light theme and one of the dark theme. */
export function ColourPair<Value extends Colours | Own>({
    value,
    derived,
    onChange,
    errors,
    ...pair
}: Shared & {
    value: Value;
    /** For a colour that can be left out: the one that the site has then. */
    derived?: Partial<Colours>;
    onChange: (value: Value) => void;
}) {
    return (
        <Pair {...pair}>
            {modes.map(({ mode, of, theme }) => (
                <ColourField
                    key={mode}
                    id={`theme-${pair.name}-${mode}`}
                    name={t(of, { colour: pair.label })}
                    label={t(theme)}
                    value={value[mode] ?? ''}
                    derived={derived && (derived[mode] ?? '')}
                    error={errors[`theme/${pair.name}/${mode}`]}
                    onChange={(colour) =>
                        onChange({
                            ...value,
                            [mode]: derived && colour === '' ? null : colour,
                        })
                    }
                />
            ))}
        </Pair>
    );
}

/** The image that repeats behind the pages. */
export const TilePair = ({
    value = none,
    errors,
    onChange,
}: {
    value: Own | undefined;
    errors: Record<string, string>;
    onChange: (value: Own) => void;
}) => (
    <Pair
        name="texture_image"
        label={t('Image behind the pages')}
        hint={t(
            'It repeats at its own size, such as a paper whose edges fit each other. It takes the place of the texture.',
        )}
    >
        {modes.map(({ mode, theme, of }) => (
            <FieldRow
                key={mode}
                id={`theme-texture_image-${mode}`}
                label={t(theme)}
                error={errors[`theme/texture_image/${mode}`]}
            >
                {(control) => (
                    <ImageInput
                        {...control}
                        label={t(of, { colour: t('Image behind the pages') })}
                        spellCheck={false}
                        value={value[mode] ?? ''}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                [mode]: event.target.value || null,
                            })
                        }
                        onPick={(src) => onChange({ ...value, [mode]: src })}
                    />
                )}
            </FieldRow>
        ))}
    </Pair>
);

/** The choices of a theme that a page has of its own. */
export type PageTheme = Partial<
    Record<'background' | 'text' | 'texture_image', Own>
> &
    Record<string, unknown>;

/** What a page with a design of its own has in place of the theme of the site. An agent can have set more of it: that is listed, to be taken away. */
export function PageThemeFields({
    value,
    tokens,
    errors,
    onChange,
}: {
    value: PageTheme | null;
    /** Of the page as it is now. */
    tokens: SiteTokens | undefined;
    errors: Record<string, string>;
    onChange: (value: PageTheme | null) => void;
}) {
    const change = (name: string, own?: Own) => {
        const { [name]: _, ...rest } = value ?? {};
        const next =
            !own || (own.light === null && own.dark === null)
                ? rest
                : { ...rest, [name]: own };

        onChange(Object.keys(next).length > 0 ? next : null);
    };
    // A button that goes away would take the focus with it.
    const focusFirst = () =>
        document.getElementById(`theme-${ownColours[0].name}-light`)?.focus();
    const others = [...colours, ...choices].filter(
        ({ name }) => value?.[name] !== undefined,
    );

    return (
        <>
            {ownColours.map(({ name, label, token }) => (
                <ColourPair
                    key={name}
                    name={name}
                    label={t(label)}
                    hint={t('Leave it empty for that of the site.')}
                    value={value?.[name] ?? none}
                    derived={{
                        light: colourOf(tokens, 'light', token),
                        dark: colourOf(tokens, 'dark', token),
                    }}
                    errors={errors}
                    onChange={(own) => change(name, own)}
                />
            ))}
            <TilePair
                value={value?.texture_image}
                errors={errors}
                onChange={(own) => change('texture_image', own)}
            />
            {others.length > 0 && (
                <div className="min-w-0">
                    <h3 className="text-sm/5 font-medium">
                        {t('Also of this page alone')}
                    </h3>
                    <p className="mt-1 text-xs/5 text-pretty text-muted-foreground">
                        {t(
                            'An agent set these for the design. Take one away and the page has that of the site.',
                        )}
                    </p>
                    <ul className="mt-2 divide-y">
                        {others.map(({ name, label }) => (
                            <li
                                key={name}
                                className="flex items-center gap-3 py-1.5 text-sm/5"
                            >
                                <div className="min-w-0 flex-1 wrap-anywhere">
                                    {t(label)}
                                    <span className="block text-xs/5 text-muted-foreground">
                                        {written(value![name])}
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={t('Take away: :name', {
                                        name: t(label),
                                    })}
                                    onClick={() => {
                                        change(name);
                                        focusFirst();
                                    }}
                                >
                                    {t('Take away')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {value && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        onChange(null);
                        focusFirst();
                    }}
                >
                    {t('Use the theme of the site')}
                </Button>
            )}
        </>
    );
}

/** A choice of a theme as it is stored: a colour for each mode, or a name such as "source-serif-4". */
const written = (choice: unknown) => {
    if (typeof choice !== 'object') {
        return wordOf(choice, [choice]);
    }

    const { light, dark } = choice as Own;

    return [...new Set([light, dark])].join(' / ');
};

export const colourOf = (
    tokens: SiteTokens | undefined,
    mode: Mode,
    token: string,
) => (tokens?.[mode] as Record<string, string> | undefined)?.[token];

/** The picker of the browser beside the code, for who has one to paste. */
function ColourField({
    id,
    name,
    label,
    value,
    derived,
    error,
    onChange,
}: {
    id: string;
    /** What the picker is for, for who does not see where it is. */
    name: string;
    label: string;
    value: string;
    /** The colour that the site has while this one is empty. Without it the field cannot be. */
    derived?: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    const picker = useRef<HTMLInputElement>(null);
    // As App\Theme says it in any language: after the contrast, such as "4.5:1.", the only colour is the shade that passes.
    const shade = error?.match(/:1\..*(#\w{6})/)?.[1];

    return (
        <div className="grid min-w-0 gap-2">
            <FieldRow
                id={id}
                label={label}
                error={
                    error &&
                    inWords(error, t('Write a colour such as #1d4ed8.'))
                }
            >
                {(control) => (
                    <div className="flex gap-2">
                        <input
                            ref={picker}
                            type="color"
                            aria-label={t('Pick: :name', { name })}
                            // It takes only a whole colour, and while someone types there is none.
                            value={
                                /^#[0-9a-f]{6}$/i.test(value)
                                    ? value.toLowerCase()
                                    : /^#[0-9a-f]{6}$/i.test(derived ?? '')
                                      ? derived
                                      : '#000000'
                            }
                            onChange={(event) => onChange(event.target.value)}
                            className="h-10 w-12 shrink-0 cursor-pointer rounded-md border border-input bg-card p-1 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 md:h-9"
                        />
                        <Input
                            {...control}
                            value={value}
                            maxLength={7}
                            autoCapitalize="none"
                            autoComplete="off"
                            spellCheck={false}
                            placeholder={derived ?? '#1d4ed8'}
                            className="font-mono"
                            onChange={(event) => onChange(event.target.value)}
                        />
                    </div>
                )}
            </FieldRow>
            {shade && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="justify-self-start"
                    onClick={() => {
                        onChange(shade);
                        // This button goes away with the error, and the focus would go with it.
                        picker.current?.focus();
                    }}
                >
                    {tx('Use :shade<sr> for :name</sr>', {
                        shade,
                        sr: (words) => <span className="sr-only">{words}</span>,
                        name,
                    })}
                </Button>
            )}
        </div>
    );
}
