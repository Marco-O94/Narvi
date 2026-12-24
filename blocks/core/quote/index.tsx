import { Quote as QuoteMark } from 'lucide-react';
import { BlockText } from '@/lib/block-text';
import { safeUrl } from '@/lib/safe-url';

type Props = {
    text: string;
    author?: string;
    role?: string;
    source?: string;
};

export default function Quote({ text, author, role, source }: Props) {
    return (
        <figure className="max-w-[36rem] wrap-break-word">
            <QuoteMark aria-hidden="true" className="size-7 text-primary" />
            <blockquote className="mt-4 text-xl/8 font-medium text-pretty @2xl:text-2xl/9">
                <p>
                    <BlockText at="text" value={text} format="inline" />
                </p>
            </blockquote>
            {(author || source) && (
                <figcaption className="mt-5 text-base/6">
                    {author && (
                        <span className="block font-semibold">
                            <BlockText at="author" value={author} />
                        </span>
                    )}
                    {author && role && (
                        <span className="block text-current/80">
                            <BlockText at="role" value={role} />
                        </span>
                    )}
                    {source && (
                        <a
                            href={safeUrl(source)}
                            className="text-sm/6 underline underline-offset-4"
                        >
                            {/* The site is the name of the source in every language. */}
                            {source.replace(
                                /^https:\/\/(www\.)?([^/?#]+).*$/,
                                '$2',
                            )}
                        </a>
                    )}
                </figcaption>
            )}
        </figure>
    );
}
