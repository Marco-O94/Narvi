/** Says what has changed to who does not see the page. The count makes the same words be said again. */
export const Announcer = ({
    said: { text, count },
}: {
    said: { text: string; count: number };
}) => (
    <div aria-live="polite" className="sr-only">
        <p key={count}>{text}</p>
    </div>
);
