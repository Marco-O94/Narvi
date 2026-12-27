import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTarget } from '@/blocks/actions';

export default function TurningRow({ children }: { children?: ReactNode }) {
    const [first, setFirst] = useState(0);
    const [touched, setTouched] = useState({ x: 0, y: 0 });
    const cards = Array.isArray(children) ? children : [children];
    const start = first % cards.length;
    const turn = (isNext: boolean) =>
        setFirst(start + (isNext ? 1 : cards.length - 1));

    useTarget((what) => turn(what === 'next'));

    return (
        <div
            aria-live="polite"
            className="flex touch-pan-y gap-[1vw] px-[2vw] max-[760px]:gap-[3vw] max-[760px]:px-[6vw]"
            onPointerDown={(event) =>
                setTouched({ x: event.clientX, y: event.clientY })
            }
            onPointerUp={(event) => {
                const across = event.clientX - touched.x;
                const along = Math.abs(event.clientY - touched.y);

                if (
                    event.pointerType === 'touch' &&
                    Math.abs(across) > Math.max(50, along)
                ) {
                    turn(across < 0);
                }
            }}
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
