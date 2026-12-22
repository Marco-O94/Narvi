type Props = {
    text: string;
    author?: string;
    role?: string;
};

export default function Quote({ text, author, role }: Props) {
    return (
        <figure className="border-s-4 border-current/20 ps-6 wrap-break-word">
            <blockquote className="text-lg sm:text-xl">
                <p>{text}</p>
            </blockquote>
            {author && (
                <figcaption className="mt-3 text-sm">
                    <span className="font-medium">{author}</span>
                    {role && <span className="text-current/80">, {role}</span>}
                </figcaption>
            )}
        </figure>
    );
}
