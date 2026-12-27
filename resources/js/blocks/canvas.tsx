import { useEffect, useRef, useState } from 'react';
import { useMovement, watch } from '@/blocks/movement';
import { cn } from '@/lib/utils';

const methods = [
    'arc',
    'arcTo',
    'beginPath',
    'bezierCurveTo',
    'clearRect',
    'clip',
    'closePath',
    'createConicGradient',
    'createLinearGradient',
    'createRadialGradient',
    'ellipse',
    'fill',
    'fillRect',
    'fillText',
    'lineTo',
    'measureText',
    'moveTo',
    'quadraticCurveTo',
    'rect',
    'restore',
    'rotate',
    'roundRect',
    'save',
    'scale',
    'setLineDash',
    'stroke',
    'strokeRect',
    'strokeText',
    'transform',
    'translate',
] as const;

const looks = [
    'fillStyle',
    'font',
    'globalAlpha',
    'globalCompositeOperation',
    'lineCap',
    'lineDashOffset',
    'lineJoin',
    'lineWidth',
    'miterLimit',
    'shadowBlur',
    'shadowColor',
    'shadowOffsetX',
    'shadowOffsetY',
    'strokeStyle',
    'textAlign',
    'textBaseline',
] as const;

type Context = CanvasRenderingContext2D;

/**
 * What a block draws with: the context of a canvas without the way from it to the page, and without images. A block changes no object, so it
 * gives a colour or a width with "set": pen.set({ fillStyle: color }).
 */
export type Pen = Pick<Context, (typeof methods)[number]> & {
    set: (look: Partial<Pick<Context, (typeof looks)[number]>>) => void;
};

const penOf = (context: Context) =>
    ({
        ...Object.fromEntries(
            methods.map((name) => [
                name,
                (context[name] as () => void).bind(context),
            ]),
        ),
        set: (look) =>
            looks.forEach((name) => {
                if (look[name] !== undefined) {
                    Object.assign(context, { [name]: look[name] });
                }
            }),
    }) as Pen;

/**
 * A drawing that changes with the time. "draw" starts each time from an empty canvas, in the pixels of the page. The time is in seconds, and
 * goes on only while the canvas is in view and the page moves: for who asked for less movement there is one picture, that of the time 0.
 */
export function Canvas({
    draw,
    label,
    className,
}: {
    draw: (
        pen: Pen,
        frame: {
            width: number;
            height: number;
            time: number;
            /** That of the text here, such as from "text-highlight", so that the drawing follows the theme. */
            color: string;
        },
    ) => void;
    /** What it shows, for who does not see it. Without one it is a decoration. */
    label?: string;
    /** Its size too, such as "h-64" or "aspect-video": a drawing has none of its own. */
    className?: string;
}) {
    const element = useRef<HTMLCanvasElement>(null);
    const time = useRef(0);
    const [failure, setFailure] = useState<{ error: unknown } | null>(null);
    const { isMoving } = useMovement();

    useEffect(() => {
        const canvas = element.current!;
        const context = canvas.getContext('2d');

        if (!context) {
            return;
        }

        const pen = penOf(context);
        let frame = 0;
        let before = 0;

        const paint = () => {
            const { clientWidth: width, clientHeight: height } = canvas;
            const scale = window.devicePixelRatio;

            // This also empties it, and forgets every colour and every move of the last picture.
            canvas.width = Math.round(width * scale);
            canvas.height = Math.round(height * scale);
            context.scale(scale, scale);

            try {
                draw(pen, {
                    width,
                    height,
                    time: time.current / 1000,
                    // "currentColor" is black in the canvas of Chrome.
                    color: getComputedStyle(canvas).color,
                });
            } catch (error) {
                // Thrown again while React draws, where what is around the block catches it.
                setFailure({ error });
                stop();
            }
        };
        const move = (now: number) => {
            frame = requestAnimationFrame(move);
            time.current += now - before;
            before = now;
            paint();
        };
        const stop = () => cancelAnimationFrame(frame);

        const size = new ResizeObserver(paint);
        size.observe(canvas);

        const leave = isMoving
            ? watch(canvas, (isInView) => {
                  stop();

                  if (isInView) {
                      before = performance.now();
                      frame = requestAnimationFrame(move);
                  }
              })
            : undefined;

        return () => {
            stop();
            size.disconnect();
            leave?.();
        };
    }, [draw, isMoving]);

    if (failure) {
        throw failure.error;
    }

    return (
        <div className={cn('relative', className)}>
            <canvas
                ref={element}
                role={label ? 'img' : undefined}
                aria-label={label}
                aria-hidden={label ? undefined : true}
                className="absolute inset-0 size-full"
            />
        </div>
    );
}
