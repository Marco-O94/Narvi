type Props = {
    items: { question: string; answer: string }[];
};

export default function Faq({ items }: Props) {
    return (
        <div className="divide-y divide-current/20 border-y border-current/20 wrap-break-word">
            {items.map(({ question, answer }) => (
                <details key={`${question} ${answer}`}>
                    <summary className="cursor-pointer rounded-sm py-4 font-medium focus-visible:outline-2 focus-visible:outline-current">
                        {question}
                    </summary>
                    <p className="pb-4 text-current/80">{answer}</p>
                </details>
            ))}
        </div>
    );
}
