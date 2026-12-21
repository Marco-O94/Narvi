import InputError from '@/components/input-error';

/** Every reason why the server refused a change. */
export function Violations({
    id,
    title,
    errors,
}: {
    id?: string;
    title: string;
    errors: Record<string, string>;
}) {
    const messages = Object.entries(errors);

    return (
        <div id={id} role="alert">
            {messages.length > 0 && (
                <>
                    <InputError message={title} className="font-medium" />
                    <ul className="mt-1 max-h-80 list-disc space-y-1 overflow-auto pl-5 wrap-anywhere">
                        {messages.map(([key, message]) => (
                            <li key={key}>
                                <InputError message={message} />
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}
