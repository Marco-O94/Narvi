import { Canvas } from '@/blocks/canvas';

const tau = Math.PI * 2;
const colours = ['#f69a9e', '#f6a4ae', '#feccce', '#ee8288', '#ffb7bb'];
/** Where each twig starts and ends, in parts of the tree. */
const twigs = [
    [0.193, 0.22, 0.076, 0.327],
    [0.278, 0.26, 0.23, 0.34],
    [0.39, 0.32, 0.334, 0.416],
    [0.539, 0.305, 0.455, 0.481],
    [0.697, 0.546, 0.56, 0.717],
    [0.815, 0.528, 0.754, 0.648],
    [0.1, 0.15, 0.013, 0.26],
    [0.638, 0.13, 0.569, 0.193],
    [0.805, 0.254, 0.739, 0.367],
];

/** The same number for the same petal in each picture. */
const chance = (petal: number, turn: number) => {
    const value = Math.sin(petal * 127.1 + turn * 311.7) * 43758.5453;

    return value - Math.floor(value);
};

/** The width, the height and the left edge of the tree, as the block around draws it. */
const treeIn = (width: number) =>
    width > 1000
        ? { wide: 0.65, high: 0.91, left: 0.38 }
        : width > 760
          ? { wide: 0.63, high: 0.87, left: 0.44 }
          : width > 540
            ? { wide: 1, high: 0.9, left: 0.17 }
            : { wide: 1.05, high: 0.89, left: 0.13 };

export default function DriftingPetals() {
    return (
        <Canvas
            className="pointer-events-none absolute inset-0 -z-1"
            draw={(pen, { width, height, time }) => {
                const tree = treeIn(width);
                const scale = Math.max(0.74, (tree.wide * width) / 1050);
                const wind =
                    0.085 * Math.sin(time * 1.48) +
                    0.032 * Math.cos(time * 2.7);

                const bloom = (
                    x: number,
                    y: number,
                    size: number,
                    angle: number,
                ) => {
                    pen.save();
                    pen.translate(x, y);
                    pen.rotate(angle);

                    for (let leaf = 0; leaf < 5; leaf++) {
                        pen.rotate(tau / 5);
                        pen.set({ fillStyle: colours.at((leaf + 2) % 5) });
                        pen.beginPath();
                        pen.ellipse(
                            0,
                            -size * 0.55,
                            size * 0.35,
                            size * 0.54,
                            0,
                            0,
                            tau,
                        );
                        pen.fill();
                    }

                    pen.set({ fillStyle: '#b93142' });
                    pen.beginPath();
                    pen.arc(0, 0, size * 0.22, 0, tau);
                    pen.fill();
                    pen.restore();
                };

                twigs.forEach(([fromX, fromY, toX, toY], index) => {
                    const startX = (tree.left + fromX * tree.wide) * width;
                    const startY = (1 - tree.high + fromY * tree.high) * height;
                    const acrossX = (toX - fromX) * tree.wide * width;
                    const acrossY = (toY - fromY) * tree.high * height;
                    const phase = index * 1.72;
                    let x = startX;
                    let y = startY;

                    for (let step = 1; step <= 9; step++) {
                        const part = step / 9;
                        const bend =
                            (wind + Math.sin(2 * time + phase - part) * 0.05) *
                            part *
                            part;
                        const nextX = startX + acrossX * part + acrossY * bend;
                        const nextY =
                            startY +
                            acrossY * (0.6 * part + 0.4 * part * part) -
                            acrossX * bend +
                            scale * Math.sin(step * 1.8);
                        pen.set({
                            strokeStyle: '#492a24',
                            lineWidth: (2.3 - 1.6 * part) * scale,
                        });
                        pen.beginPath();
                        pen.moveTo(x, y);
                        pen.lineTo(nextX, nextY);
                        pen.stroke();

                        if (step % 2 === 1 || step === 8) {
                            bloom(
                                nextX,
                                nextY,
                                (5 + 2 * Math.cos(step + phase)) * scale,
                                phase + bend * 3,
                            );
                            bloom(
                                nextX + scale * 6,
                                nextY + scale * 5,
                                3.8 * scale,
                                step + bend,
                            );
                        }

                        x = nextX;
                        y = nextY;
                    }
                });

                for (let petal = 0; petal < (width < 760 ? 22 : 47); petal++) {
                    const part =
                        (chance(petal, 1) + time / (8 + chance(petal, 2) * 9)) %
                        1;
                    const phase = chance(petal, 3) * tau;
                    const angle = phase + part * tau * 2.1;
                    const size = scale * (4 + chance(petal, 4) * 7);
                    const top = height * (0.13 + chance(petal, 5) * 0.19);
                    pen.save();
                    pen.translate(
                        width * (0.23 + chance(petal, 6) * 0.95) -
                            width * 0.53 * part +
                            scale * (32 * Math.sin(angle) + wind * 185),
                        top +
                            (height - top) * part +
                            scale * 9 * Math.cos(angle * 1.5),
                    );
                    pen.rotate(angle * 0.8 + Math.sin(phase + time));
                    pen.scale(
                        size,
                        size * (0.18 + 0.82 * Math.abs(Math.cos(angle * 1.35))),
                    );
                    pen.set({
                        globalAlpha: Math.min(0.91, part * 12, (1 - part) * 10),
                        fillStyle: colours.at(petal % 5),
                        strokeStyle: '#b7364c66',
                        lineWidth: 0.055,
                    });
                    pen.beginPath();
                    pen.moveTo(-1, 0);
                    pen.bezierCurveTo(-0.4, -0.54, 0.72, -0.78, 1, -0.14);
                    pen.lineTo(0.79, 0);
                    pen.bezierCurveTo(1, 0.42, 0.14, 0.84, -1, 0);
                    pen.fill();
                    pen.stroke();
                    pen.restore();
                }
            }}
        />
    );
}
