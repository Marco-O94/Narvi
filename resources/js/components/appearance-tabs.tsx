import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { msg, t } from '@/lib/t';

// The colours of app.css, written out: each theme is drawn whatever the current one is.
const light = { ground: '#faf8f5', side: '#e4dccf', line: '#a49d91' };
const dark = { ground: '#131211', side: '#35312c', line: '#7d766a' };

const choices: {
    value: Appearance;
    label: string;
    halves: (typeof light)[];
}[] = [
    { value: 'light', label: msg('Light'), halves: [light] },
    { value: 'dark', label: msg('Dark'), halves: [dark] },
    { value: 'system', label: msg('System'), halves: [light, dark] },
];

export default function AppearanceTabs() {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <fieldset className="grid gap-4 sm:grid-cols-3">
            <legend className="sr-only">{t('Theme')}</legend>
            {choices.map(({ value, label, halves }) => (
                <label
                    key={value}
                    className="group cursor-pointer space-y-3 rounded-lg outline-none has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                >
                    <Drawing halves={halves} />
                    <span className="flex items-center gap-2 text-sm/5 font-medium">
                        <input
                            type="radio"
                            name="appearance"
                            value={value}
                            checked={appearance === value}
                            onChange={() => updateAppearance(value)}
                            className="size-4 accent-foreground outline-none"
                        />
                        {t(label)}
                    </span>
                </label>
            ))}
        </fieldset>
    );
}

/** A small panel: a sidebar, a title, a button and two rows. Of two themes each draws its half. */
function Drawing({ halves }: { halves: (typeof light)[] }) {
    return (
        <span className="flex overflow-hidden rounded-md border transition-[border-color,box-shadow] group-hover:border-foreground/25 group-has-checked:border-foreground group-has-checked:ring-1 group-has-checked:ring-foreground">
            {halves.map(({ ground, side, line }, index) => {
                const width = 160 / halves.length;

                return (
                    <svg
                        key={ground}
                        viewBox={`${index * width} 0 ${width} 90`}
                        className="min-w-0 flex-1"
                        aria-hidden="true"
                    >
                        <rect width="160" height="90" fill={ground} />
                        <rect width="36" height="90" fill={side} />
                        <rect x="8" y="12" width="20" height="4" fill={line} />
                        <rect x="8" y="22" width="14" height="4" fill={line} />
                        <rect x="48" y="12" width="28" height="6" fill={line} />
                        <rect
                            x="122"
                            y="10"
                            width="26"
                            height="10"
                            rx="2"
                            fill="#fd9401"
                        />
                        <rect
                            x="48"
                            y="34"
                            width="100"
                            height="16"
                            fill={side}
                        />
                        <rect
                            x="48"
                            y="56"
                            width="100"
                            height="16"
                            fill={side}
                        />
                    </svg>
                );
            })}
        </span>
    );
}
