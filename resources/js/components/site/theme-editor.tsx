import { useHttp } from '@inertiajs/react';
import { Palette } from 'lucide-react';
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
import { FontsAlert } from '@/components/fonts-alert';
import type { Fonts } from '@/components/fonts-alert';
import { SectionCard } from '@/components/section-card';
import {
    ColourPair,
    colourOf,
    modes,
    ownColours,
    TilePair,
} from '@/components/site/theme-fields';
import type { Colours, Mode, Own } from '@/components/site/theme-fields';
import { themeSample } from '@/components/site/theme-sample';
import { Button } from '@/components/ui/button';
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
import { msg, t } from '@/lib/t';

/** As schemas/theme.json describes it. */
export type Theme = {
    primary: Colours;
    band: Colours;
    neutral: string;
    background: Own;
    text: Own;
    font_heading: string;
    font_body: string;
    radius: string;
    density: string;
    texture: string;
    texture_image: Own;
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
    fonts,
    onChange,
}: {
    theme: Theme;
    options: ThemeOptions;
    defaults: Theme;
    preview: ReturnType<typeof useThemePreview>;
    /** Null when the site serves them. */
    fonts?: Fonts | null;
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
                                    background: {
                                        ...theme.background,
                                        ...defaults.background,
                                    },
                                    text: { ...theme.text, ...defaults.text },
                                    texture_image: {
                                        ...theme.texture_image,
                                        ...defaults.texture_image,
                                    },
                                })
                            }
                        >
                            {t('Back to the default')}
                        </Button>
                    }
                >
                    <div className="space-y-6">
                        {fonts && <FontsAlert {...fonts} />}
                        {colours.map(({ name, label, hint }) => (
                            <ColourPair
                                key={name}
                                name={name}
                                label={t(label)}
                                hint={t(hint)}
                                value={theme[name]}
                                errors={errors}
                                onChange={(colour) =>
                                    onChange({ ...theme, [name]: colour })
                                }
                            />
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
                        <TilePair
                            value={theme.texture_image}
                            errors={errors}
                            onChange={(image) =>
                                onChange({ ...theme, texture_image: image })
                            }
                        />
                        {ownColours.map(({ name, label, hint, token }) => (
                            <ColourPair
                                key={name}
                                name={name}
                                label={t(label)}
                                hint={t(hint)}
                                value={theme[name]}
                                derived={{
                                    light: colourOf(
                                        preview.tokens,
                                        'light',
                                        token,
                                    ),
                                    dark: colourOf(
                                        preview.tokens,
                                        'dark',
                                        token,
                                    ),
                                }}
                                errors={errors}
                                onChange={(colour) =>
                                    onChange({ ...theme, [name]: colour })
                                }
                            />
                        ))}
                    </div>
                </SectionCard>
            </div>
            <ThemePreview preview={preview} />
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
