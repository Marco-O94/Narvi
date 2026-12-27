import type { ComponentProps } from 'react';
import { SearchSelect } from '@/components/search-select';
import { languageName } from '@/lib/language';
import { language, t } from '@/lib/t';

/** One language of a closed list. */
export function LanguageSelect({
    tags,
    ...select
}: Omit<
    ComponentProps<typeof SearchSelect>,
    'options' | 'name' | 'label' | 'placeholder' | 'empty'
> & {
    /** Those to choose from. */
    tags: string[];
}) {
    return (
        <SearchSelect
            {...select}
            options={tags
                .map((tag) => ({ value: tag, name: languageName(tag) }))
                .sort((one, other) =>
                    one.name.localeCompare(other.name, language()),
                )}
            name={languageName(select.value)}
            label={t('Languages')}
            placeholder={t('Choose a language')}
            empty={t('No language has this name or tag.')}
        />
    );
}
