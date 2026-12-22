import { Plus } from 'lucide-react';

type Props = {
    items: { question: string; answer: string }[];
};

export default function Faq({ items }: Props) {
    return (
        <div className="divide-y divide-current/20 border-y border-current/20 wrap-break-word not-first:mt-2">
            {items.map(({ question, answer }) => (
                <details key={`${question} ${answer}`} className="group">
                    <summary className="flex cursor-pointer list-none items-center justify-between gap-4 rounded-sm py-5 text-lg/7 font-medium underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-current [&::-webkit-details-marker]:hidden">
                        <span className="min-w-0">{question}</span>
                        <Plus
                            aria-hidden="true"
                            className="size-5 shrink-0 text-current/70 transition-transform duration-150 group-open:rotate-45"
                        />
                    </summary>
                    <p className="max-w-prose pb-6 text-base/7 text-current/80">
                        {answer}
                    </p>
                </details>
            ))}
        </div>
    );
}
