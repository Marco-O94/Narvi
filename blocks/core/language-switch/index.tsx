import { ChevronDown } from 'lucide-react';
import { DetailsMenu } from '@/components/ui/details-menu';
import { safeUrl } from '@/lib/safe-url';

type Props = {
    look?: 'names' | 'codes' | 'menu';
    data: {
        label: string;
        labelLanguage: string;
        languages: {
            language: string;
            name: string;
            href: string;
            current: boolean;
        }[];
    };
};

export default function LanguageSwitch({ look = 'names', data }: Props) {
    const { label, labelLanguage, languages } = data;
    const current = languages.find((language) => language.current);
    const links = languages.map(({ language, name, href, current }, index) => (
        <li key={language} className="flex min-w-0 items-center">
            <a
                href={safeUrl(href)}
                lang={language}
                hrefLang={language}
                aria-current={current ? 'true' : undefined}
                className="inline-flex min-h-11 grow items-center rounded-sm text-base font-medium text-current/80 underline-offset-4 transition-colors hover:text-current hover:underline focus-visible:outline-2 focus-visible:outline-current aria-[current=true]:text-current aria-[current=true]:underline aria-[current=true]:decoration-2"
            >
                <span className="min-w-0 wrap-break-word">
                    {look === 'codes' ? (
                        <>
                            {language.toUpperCase()}
                            <span className="sr-only"> {name}</span>
                        </>
                    ) : (
                        name
                    )}
                </span>
            </a>
            {look !== 'menu' && index < languages.length - 1 && (
                <span aria-hidden="true" className="px-2 text-current/50">
                    /
                </span>
            )}
        </li>
    ));

    return (
        <nav aria-label={label} lang={labelLanguage}>
            {look === 'menu' ? (
                <DetailsMenu className="group relative w-48 max-w-full">
                    <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 rounded-md border border-current/50 px-3 text-base font-medium hover:border-current focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current [&::-webkit-details-marker]:hidden">
                        <span className="min-w-0 wrap-break-word">
                            <span className="sr-only">{label}: </span>
                            <span lang={current?.language}>
                                {current?.name}
                            </span>
                        </span>
                        <ChevronDown
                            aria-hidden="true"
                            className="size-4 shrink-0 transition-transform duration-150 group-open:rotate-180"
                        />
                    </summary>
                    {/* Over what comes next, as wide as the button so that it never leaves the page. */}
                    <ul
                        role="list"
                        className="absolute inset-x-0 top-full z-10 mt-1 max-h-80 overflow-y-auto rounded-md border bg-card px-3 py-1 text-card-foreground shadow-raised"
                    >
                        {links}
                    </ul>
                </DetailsMenu>
            ) : (
                // Safari drops the list semantics of an unstyled list without the role.
                <ul role="list" className="flex flex-wrap">
                    {links}
                </ul>
            )}
        </nav>
    );
}
