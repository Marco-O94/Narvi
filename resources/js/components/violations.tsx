import InputError from '@/components/input-error';
import { UsedAt } from '@/components/used-at';

/** Every reason why the server refused a change. */
export function Violations({
    id,
    title,
    errors,
}: {
    id?: string;
    title?: string;
    errors: Record<string, string>;
}) {
    const messages = Object.entries(errors);

    return (
        <div id={id} role="alert" className="empty:hidden">
            {messages.length > 0 && title && (
                <InputError message={title} className="mb-1 font-medium" />
            )}
            {messages.length === 1 && !title && (
                <InputError message={messages[0][1]}>
                    <UsedAt reason={messages[0][0]} />
                </InputError>
            )}
            {messages.length > (title ? 0 : 1) && (
                <ul className="max-h-80 list-disc space-y-1 overflow-auto pl-5 wrap-anywhere text-danger">
                    {messages.map(([key, message]) => (
                        <li key={key}>
                            <InputError message={message}>
                                <UsedAt reason={key} />
                            </InputError>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
