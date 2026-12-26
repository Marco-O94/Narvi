import { ImageInput } from '@/components/blocks/image-input';
import { FieldRow } from '@/components/field-row';
import { t } from '@/lib/t';

/** The image that social networks and chats show with a link to the site. */
export function ShareImageField({
    value,
    hint,
    error,
    onChange,
}: {
    value: string;
    hint: string;
    error: string | undefined;
    onChange: (src: string) => void;
}) {
    return (
        <FieldRow
            id="share-image"
            label={t('Share image')}
            hint={hint}
            error={error}
        >
            {(control) => (
                <ImageInput
                    {...control}
                    label={t('the share image')}
                    spellCheck={false}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    onPick={onChange}
                />
            )}
        </FieldRow>
    );
}
