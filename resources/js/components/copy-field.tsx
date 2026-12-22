import { Check, Copy } from 'lucide-react';
import { useId, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';

/** A value to take elsewhere, such as an address or a secret. */
export function CopyField({ label, value }: { label: string; value: string }) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [copied, copy] = useClipboard();
    const done = copied === value;

    return (
        <div className="grid min-w-0 gap-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex gap-2">
                <Input
                    id={id}
                    ref={input}
                    readOnly
                    value={value}
                    onFocus={(event) => event.target.select()}
                    className="font-mono md:text-[0.8125rem]"
                />
                <Button
                    type="button"
                    variant="outline"
                    aria-label={`Copy: ${label}`}
                    onClick={() =>
                        void copy(value).then(
                            // Without HTTPS a browser has no clipboard: the text is then ready to copy by hand.
                            (worked) => worked || input.current?.focus(),
                        )
                    }
                >
                    {done ? <Check /> : <Copy />}
                    Copy
                </Button>
            </div>
            <p role="status" className="text-xs/5 text-success empty:sr-only">
                {done && 'Copied'}
            </p>
        </div>
    );
}
