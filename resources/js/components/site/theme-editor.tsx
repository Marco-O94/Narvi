import { useHttp } from '@inertiajs/react';
import { Moon, Palette, Sun } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import SiteController from '@/actions/App/Http/Controllers/Admin/SiteController';
import {
    DeviceSwitch,
    PreviewFrame,
    usePreviewWidth,
} from '@/components/blocks/preview';
import { SiteThemeProvider } from '@/components/blocks/site-theme';
import type { SiteTokens } from '@/components/blocks/site-theme';
import { FieldRow } from '@/components/field-row';
import { SectionCard } from '@/components/section-card';
import { themeSample } from '@/components/site/theme-sample';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useAppearance } from '@/hooks/use-appearance';
import { useFreshErrors } from '@/hooks/use-form';
import { inWords } from '@/lib/error-words';
import { msg, t, tx } from '@/lib/t';

type Mode = keyof SiteTokens;
type Colours = Record<Mode, string>;

/** As schemas/theme.json describes it. */
export type Theme = {
    primary: Colours;
    band: Colours;
    neutral: string;
    font_heading: string;
    font_body: string;
    radius: string;
    density: string;
    texture: string;
};

/** The values of each choice, with what each one means. */
export type ThemeOptions = Record<
    'neutral' | 'font' | 'radius' | 'density' | 'texture',
    Record<string, string>
>;

const colours = [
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

const modes = [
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

const choices = [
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

/** Have the server check the theme and derive its colours shortly after each change. */
export function useThemePreview(theme: Theme) {
    const { submit, transform, cancel } = useHttp<
        Record<string, never>,
        { tokens: SiteTokens }
    >({});
    const [tokens, setTokens] = useState<SiteTokens>();
    const [refused, setRefused] = useState<Record<string, string>>({});
    const errors = useFreshErrors(refused, { theme });
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const timer = setTimeout(() => {
            transform(() => ({ theme }));
            submit(SiteController.previewTheme(), {
                onSuccess: (response) => {
                    setTokens(response.tokens);
                    setRefused({});
                    setFailed(false);
                },
                onError: (errors) => {
                    setRefused(errors);
                    setFailed(false);
                },
                onHttpException: () => setFailed(true),
                onNetworkError: () => setFailed(true),
            }).catch(() => {
                // Handled above, or cancelled by a newer change.
            });
        }, 400);

        return () => {
            clearTimeout(timer);
            cancel();
        };
        // The functions of useHttp change on every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [theme]);

    return {
        /** Of the last valid theme. */
        tokens,
        /** By field, such as "theme/band/light". */
        errors,
        failed,
        invalid: Object.keys(errors).length > 0,
        /** Show the errors of a refused save that belong to the theme. */
        report: (errors: Record<string, string>) =>
            setRefused(
                Object.fromEntries(
                    Object.entries(errors).filter(
                        ([key]) => key.split('/')[0] === 'theme',
                    ),
                ),
            ),
    };
}

/** The look of the public site, beside an example page that follows it. */
export function ThemeEditor({
    theme,
    options,
    defaults,
    preview,
    onChange,
}: {
    theme: Theme;
    options: ThemeOptions;
    defaults: Theme;
    preview: ReturnType<typeof useThemePreview>;
    onChange: (theme: Theme) => void;
}) {
    const { errors } = preview;

    return (
        <div className="grid items-start gap-6 @[44rem]:grid-cols-[min(26rem,50%-0.75rem)_minmax(0,1fr)]">
            <div className="min-w-0">
                <SectionCard
                    icon={Palette}
                    title={t('Theme')}
                    footer={
                        <Button
                            type="button"
                            variant="outline"
                            // In the order of the current one, also inside: another order would count as a change.
                            onClick={() =>
                                onChange({
                                    ...theme,
                                    ...defaults,
                                    primary: {
                                        ...theme.primary,
                                        ...defaults.primary,
                                    },
                                    band: { ...theme.band, ...defaults.band },
                                })
                            }
                        >
                            {t('Back to the default')}
                        </Button>
                    }
                >
                    <div className="space-y-6">
                        {colours.map(({ name, label, hint }) => (
                            <fieldset
                                key={name}
                                aria-describedby={`theme-${name}-hint`}
                                className="min-w-0"
                            >
                                <legend className="text-sm/5 font-medium">
                                    {t(label)}
                                </legend>
                                <p
                                    id={`theme-${name}-hint`}
                                    className="mt-1 text-xs/5 text-pretty text-muted-foreground"
                                >
                                    {t(hint)}
                                </p>
                                <div className="mt-3 grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] items-start gap-4">
                                    {modes.map((mode) => (
                                        <ColourField
                                            key={mode.mode}
                                            id={`theme-${name}-${mode.mode}`}
                                            name={t(mode.of, {
                                                colour: t(label),
                                            })}
                                            label={t(mode.theme)}
                                            value={theme[name][mode.mode]}
                                            error={
                                                errors[
                                                    `theme/${name}/${mode.mode}`
                                                ]
                                            }
                                            onChange={(colour) =>
                                                onChange({
                                                    ...theme,
                                                    [name]: {
                                                        ...theme[name],
                                                        [mode.mode]: colour,
                                                    },
                                                })
                                            }
                                        />
                                    ))}
                                </div>
                            </fieldset>
                        ))}
                        {choices.map(({ name, options: list, label }) => (
                            <FieldRow
                                key={name}
                                id={`theme-${name}`}
                                label={t(label)}
                                error={errors[`theme/${name}`]}
                            >
                                {(control) => (
                                    <Select
                                        value={theme[name]}
                                        onValueChange={(value) =>
                                            onChange({
                                                ...theme,
                                                [name]: value,
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            id={control.id}
                                            aria-invalid={
                                                control['aria-invalid']
                                            }
                                            aria-describedby={
                                                control['aria-describedby']
                                            }
                                            className="w-full min-w-0"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent avoidCollisions>
                                            {Object.entries(options[list]).map(
                                                ([value, meaning]) => (
                                                    <SelectItem
                                                        key={value}
                                                        value={value}
                                                    >
                                                        {t(meaning)}
                                                    </SelectItem>
                                                ),
                                            )}
                                        </SelectContent>
                                    </Select>
                                )}
                            </FieldRow>
                        ))}
                    </div>
                </SectionCard>
            </div>
            <ThemePreview preview={preview} />
        </div>
    );
}

/** The picker of the browser beside the code, for who has one to paste. */
function ColourField({
    id,
    name,
    label,
    value,
    error,
    onChange,
}: {
    id: string;
    /** What the picker is for, for who does not see where it is. */
    name: string;
    label: string;
    value: string;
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
                            placeholder="#1d4ed8"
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

function ThemePreview({
    preview: { tokens, failed, invalid },
}: {
    preview: ReturnType<typeof useThemePreview>;
}) {
    const { resolvedAppearance } = useAppearance();
    const [mode, setMode] = useState<Mode>(resolvedAppearance);
    const [width, setWidth] = usePreviewWidth();
    const section = useRef<HTMLElement>(null);
    // A new tree on each render would clear the error of a block that failed, and render it again.
    const [sample] = useState(themeSample);

    // Down, the wheel moves the page to its end before the example: otherwise the choices below the window look missing. Up, the
    // browser already does the contrary.
    useEffect(() => {
        const element = section.current!;
        const movePage = (event: WheelEvent) => {
            const { scrollTop, scrollHeight, clientHeight } =
                document.documentElement;

            // With Ctrl it is a zoom.
            if (
                event.deltaY > 0 &&
                !event.ctrlKey &&
                scrollHeight - clientHeight - scrollTop >= 1
            ) {
                event.preventDefault();
                window.scrollBy(0, event.deltaY);
            }
        };
        // Not onWheel, with which React may not stop it.
        element.addEventListener('wheel', movePage, { passive: false });

        return () => element.removeEventListener('wheel', movePage);
    }, []);

    return (
        <section
            ref={section}
            aria-label={t('Preview of the theme')}
            // What the bars of the screen and the end of the page leave, so that it stays where it is down to there.
            className="flex max-h-[max(24rem,calc(100svh-14.5rem))] min-w-0 flex-col gap-3 @[44rem]:sticky @[44rem]:top-40"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-base/6 font-semibold">{t('Preview')}</h2>
                <div className="flex items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="sm"
                        aria-label={t('Theme of the preview')}
                        value={mode}
                        // Pressing the current one again gives nothing.
                        onValueChange={(value) =>
                            value && setMode(value as Mode)
                        }
                    >
                        {modes.map(({ mode, label, icon: Icon }) => (
                            <ToggleGroupItem
                                key={mode}
                                value={mode}
                                aria-label={t(label)}
                                title={t(label)}
                            >
                                <Icon />
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <DeviceSwitch width={width} onChange={setWidth} />
                </div>
            </div>
            <p
                role="status"
                className="text-sm/6 text-muted-foreground empty:sr-only"
            >
                {failed
                    ? t(
                          'The preview could not be updated. Check your connection and that you are still logged in.',
                      )
                    : invalid
                      ? t(
                            'The preview shows the last valid theme. Fix the marked fields to update it.',
                        )
                      : ''}
            </p>
            <SiteThemeProvider value={tokens?.[mode]}>
                <PreviewFrame tree={sample} width={width} className="min-h-0" />
            </SiteThemeProvider>
        </section>
    );
}
