import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTarget } from '@/blocks/actions';

export default function TurningRow({ children }: { children?: ReactNode }) {
    const [first, setFirst] = useState(0);
    const cards = Array.isArray(children) ? children : [children];
    const start = first % cards.length;

    useTarget((what) =>
        setFirst(start + (what === 'next' ? 1 : cards.length - 1)),
    );

    return (
        <div
            aria-live="polite"
            className="flex gap-[1vw] px-[2vw] max-[760px]:gap-[3vw] max-[760px]:px-[6vw]"
        >
            {[...cards.slice(start), ...cards.slice(0, start)].map(
                (card, place) => (
                    <div
                        key={place}
                        className={`min-w-0 flex-1 ${place > 1 ? 'max-[760px]:hidden' : place === 1 ? 'max-[540px]:hidden' : ''}`}
                    >
                        {card}
                    </div>
                ),
            )}
        </div>
    );
}
