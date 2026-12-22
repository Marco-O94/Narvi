import { ImageInput } from '@/components/blocks/image-input';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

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
        <div className="grid gap-2">
            <Label htmlFor="share-image">Share image</Label>
            <ImageInput
                id="share-image"
                label="the share image"
                spellCheck={false}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                onPick={onChange}
                aria-invalid={Boolean(error)}
                aria-describedby="share-image-hint share-image-error"
            />
            <p id="share-image-hint" className="text-xs text-muted-foreground">
                Shown with a link on social networks and in chats. Choose a JPEG
                or PNG from the library, about 1200 × 630 pixels. {hint}
            </p>
            <InputError id="share-image-error" message={error} />
        </div>
    );
}
