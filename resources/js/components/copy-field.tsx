import { Check, Copy } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FocusEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { t } from '@/lib/t';
import { cn } from '@/lib/utils';

/** A value to take elsewhere, such as an address or a secret. */
export function CopyField({
    label,
    value,
    kind = 'line',
    compact = false,
}: {
    label: string;
    value: string;
    /** Code and text take the lines they need. */
    kind?: 'line' | 'code' | 'text';
    /** The label, a small field and the button in one row. */
    compact?: boolean;
}) {
    const id = useId();
    // One of the two, by the kind.
    const input = useRef<HTMLInputElement & HTMLTextAreaElement>(null);
    const [, copy] = useClipboard();
    const [done, setDone] = useState(false);

    useEffect(() => {
        if (done) {
            const timer = setTimeout(() => setDone(false), 2000);

            return () => clearTimeout(timer);
        }
    }, [done]);

    const field = {
        id,
        ref: input,
        readOnly: true,
        value,
        onFocus: (event: FocusEvent<HTMLInputElement | HTMLTextAreaElement>) =>
            event.target.select(),
    };

    return (
        <div
            className={cn(
                'min-w-0 gap-2',
                compact ? 'flex items-center' : 'grid',
            )}
        >
            <Label htmlFor={id}>{label}</Label>
            <div
                className={cn(
                    'flex min-w-0 grow gap-2',
                    kind !== 'line' && 'items-start max-sm:flex-col',
                )}
            >
                {kind === 'line' ? (
                    <Input
                        {...field}
                        className={
                            compact
                                ? 'h-8 border-border bg-muted px-2 text-ellipsis text-muted-foreground max-md:h-10 md:text-xs'
                                : 'bg-muted text-ellipsis'
                        }
                    />
                ) : (
                    <Textarea
                        {...field}
                        rows={value.split('\n').length}
                        className={cn(
                            'min-h-0 resize-none',
                            kind === 'code' &&
                                'font-mono wrap-anywhere md:text-[0.8125rem]/6',
                        )}
                    />
                )}
                <Button
                    type="button"
                    variant="outline"
                    size={compact ? 'sm' : 'default'}
                    aria-label={t('Copy: :label', { label })}
                    // As wide for both words.
                    className="min-w-26"
                    onClick={() =>
                        void copy(value).then((worked) => {
                            setDone(worked);

                            // Without HTTPS a browser has no clipboard: the text is then ready to copy by hand.
                            if (!worked) {
                                input.current?.focus();
                            }
                        })
                    }
                >
                    {done ? <Check /> : <Copy />}
                    {t(done ? 'Copied' : 'Copy')}
                </Button>
            </div>
            <p role="status" className="sr-only">
                {done && t('Copied')}
            </p>
        </div>
    );
}
