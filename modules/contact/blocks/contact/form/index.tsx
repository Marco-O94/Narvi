import { Check } from 'lucide-react';
import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { BlockForm } from '@/lib/block-form';

const control = 'h-11 text-base md:h-11 md:text-base';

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
        <BlockForm
            action="/contact/messages"
            className="space-y-5 not-first:mt-2"
        >
            {({ processing, sent, errors }) => (
                <>
                    {/* Side by side only where both have room, also in a narrow column of a wide page. */}
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,14rem),1fr))] gap-5">
                        <div className="grid gap-2">
                            <Label className="text-base" htmlFor={`${id}-name`}>
                                {nameLabel}
                            </Label>
                            <Input
                                {...field('name', errors.name)}
                                maxLength={255}
                                autoComplete="name"
                                className={control}
                            />
                            <FieldError
                                id={`${id}-name-error`}
                                message={errors.name}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label
                                className="text-base"
                                htmlFor={`${id}-email`}
                            >
                                {emailLabel}
                            </Label>
                            <Input
                                {...field('email', errors.email)}
                                type="email"
                                maxLength={255}
                                autoComplete="email"
                                className={control}
                            />
                            <FieldError
                                id={`${id}-email-error`}
                                message={errors.email}
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label className="text-base" htmlFor={`${id}-message`}>
                            {messageLabel}
                        </Label>
                        <Textarea
                            {...field('message', errors.message)}
                            maxLength={5000}
                            className="min-h-40 md:text-base/6"
                        />
                        <FieldError
                            id={`${id}-message-error`}
                            message={errors.message}
                        />
                    </div>
                    {/* Out of sight and of the tab order: who fills it in is mostly a program. The server keeps that apart. */}
                    <div aria-hidden="true" className="absolute -left-[9999px]">
                        <input
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                        />
                    </div>
                    <div>
                        <Button
                            disabled={processing}
                            className="h-11 w-full px-5 text-base font-semibold @2xl:w-fit"
                        >
                            {submitLabel}
                        </Button>
                        <div role="status">
                            {sent && (
                                <p className="mt-5 flex gap-3 rounded-lg bg-success-soft p-4 wrap-anywhere text-success">
                                    <Check
                                        aria-hidden="true"
                                        className="mt-0.5 size-5 shrink-0"
                                    />
                                    {successMessage}
                                </p>
                            )}
                        </div>
                    </div>
                </>
            )}
        </BlockForm>
    );
}

function FieldError({ id, message }: { id: string; message?: string }) {
    return message ? (
        <p id={id} role="alert" className="text-sm text-danger">
            {message}
        </p>
    ) : null;
}
