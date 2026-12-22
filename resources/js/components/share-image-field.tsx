import { ImageInput } from '@/components/blocks/image-input';
import { FieldRow } from '@/components/field-row';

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
            label="Share image"
            hint={`Shown with a link on social networks and in chats. Choose a JPEG or PNG from the library, about 1200 × 630 pixels. ${hint}`}
            error={error}
        >
            {(control) => (
                <ImageInput
                    {...control}
                    label="the share image"
                    spellCheck={false}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    onPick={onChange}
                />
            )}
        </FieldRow>
    );
}
