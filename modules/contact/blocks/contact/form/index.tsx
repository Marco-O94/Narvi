import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { BlockForm } from '@/lib/block-form';

type Props = {
    nameLabel?: string;
    emailLabel?: string;
    messageLabel?: string;
    submitLabel?: string;
    successMessage?: string;
};

export default function ContactForm({
    nameLabel = 'Name',
    emailLabel = 'Email',
    messageLabel = 'Message',
    submitLabel = 'Send message',
    successMessage = 'Thank you. Your message was sent.',
}: Props) {
    const id = useId();

    const field = (name: string, error?: string) => ({
        id: `${id}-${name}`,
        name,
        required: true,
        'aria-invalid': Boolean(error),
        'aria-describedby': error ? `${id}-${name}-error` : undefined,
    });

    return (
        <BlockForm action="/contact/messages" className="space-y-4">
            {({ processing, sent, errors }) => (
                <>
                    <div className="space-y-2">
                        <Label htmlFor={`${id}-name`}>{nameLabel}</Label>
                        <Input
                            {...field('name', errors.name)}
                            maxLength={255}
                            autoComplete="name"
                        />
                        <FieldError
                            id={`${id}-name-error`}
                            message={errors.name}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${id}-email`}>{emailLabel}</Label>
                        <Input
                            {...field('email', errors.email)}
                            type="email"
                            maxLength={255}
                            autoComplete="email"
                        />
                        <FieldError
                            id={`${id}-email-error`}
                            message={errors.email}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${id}-message`}>{messageLabel}</Label>
                        <Textarea
                            {...field('message', errors.message)}
                            maxLength={5000}
                            className="min-h-32"
                        />
                        <FieldError
                            id={`${id}-message-error`}
                            message={errors.message}
                        />
                    </div>
                    {/* Out of sight and of the tab order: only a program fills it in. The server drops what it sends. */}
                    <div aria-hidden="true" className="absolute -left-[9999px]">
                        <input
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                        />
                    </div>
                    <Button disabled={processing}>{submitLabel}</Button>
                    <p role="status">{sent && successMessage}</p>
                </>
            )}
        </BlockForm>
    );
}

function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p
            id={id}
            role="alert"
            className="text-sm text-red-600 dark:text-red-400"
        >
            {message}
        </p>
    ) : null;
}
