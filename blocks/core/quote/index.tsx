import { Quote as QuoteMark } from 'lucide-react';

type Props = {
    text: string;
    author?: string;
    role?: string;
};

export default function Quote({ text, author, role }: Props) {
    return (
        <figure className="max-w-[36rem] wrap-break-word">
            <QuoteMark aria-hidden="true" className="size-7 text-primary" />
            <blockquote className="mt-4 text-xl/8 font-medium text-pretty @2xl:text-2xl/9">
                <p>{text}</p>
            </blockquote>
            {author && (
                <figcaption className="mt-5 text-base/6">
                    <span className="block font-semibold">{author}</span>
                    {role && (
                        <span className="block text-current/80">{role}</span>
                    )}
                </figcaption>
            )}
        </figure>
    );
}
