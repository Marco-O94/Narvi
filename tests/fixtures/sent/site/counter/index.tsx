import clsx from 'clsx';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTarget } from '@/blocks/actions';
import { Canvas } from '@/blocks/canvas';
import { useMovement } from '@/blocks/movement';
import { Button } from '@/components/ui/button';
import { BlockText } from '@/lib/block-text';

type Props = { title: string; children?: ReactNode };

export default function Counter({ title, children }: Props) {
    const [count, setCount] = useState(0);
    const { isMoving } = useMovement();
    useTarget(() => setCount(count + 10));

    if (count === 3) {
        throw new Error('Three is too many');
    }

    return (
        <div className={clsx('grid gap-4', count > 0 && 'min-h-[237px]')}>
            <Canvas
                className="h-32 text-highlight"
                draw={(pen, { width, height, time, color }) => {
                    pen.set({ fillStyle: color });
                    pen.fillRect(0, 0, width * (1 - (time % 5) / 5), height);
                }}
            />
            <Button onClick={() => setCount(count + 1)}>
                <BlockText at="title" value={title} /> {count}
            </Button>
            <p role="status">{isMoving ? 'moves' : 'stands'}</p>
            {children}
        </div>
    );
}
