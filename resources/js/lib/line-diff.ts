export type DiffLine = { change: 'same' | 'added' | 'removed'; text: string };

/** Beyond this many pairs of lines to compare, everything between the first and the last change is shown as replaced. */
const maxPairs = 4_000_000;

/** What changed between two texts, line by line. */
export function lineDiff(before: string, after: string): DiffLine[] {
    const old = before.split('\n');
    const now = after.split('\n');
    let start = 0;
    let end = 0;

    while (
        start < Math.min(old.length, now.length) &&
        old[start] === now[start]
    ) {
        start++;
    }

    while (
        end < Math.min(old.length, now.length) - start &&
        old.at(-1 - end) === now.at(-1 - end)
    ) {
        end++;
    }

    const as = (change: DiffLine['change']) => (text: string) => ({
        change,
        text,
    });

    return [
        ...now.slice(0, start).map(as('same')),
        ...between(
            old.slice(start, old.length - end),
            now.slice(start, now.length - end),
        ),
        ...now.slice(now.length - end).map(as('same')),
    ];
}

/** How many equal lines are shown around a change. */
const near = 3;

/** The lines in parts: those around a change, and those far from any, which a screen can fold. */
export function changedParts(lines: DiffLine[]) {
    const parts: { isFar: boolean; lines: DiffLine[] }[] = [];

    lines.forEach((line, index) => {
        const isFar = lines
            .slice(Math.max(0, index - near), index + near + 1)
            .every(({ change }) => change === 'same');

        if (parts.at(-1)?.isFar !== isFar) {
            parts.push({ isFar, lines: [] });
        }

        parts.at(-1)!.lines.push(line);
    });

    return parts;
}

function between(old: string[], now: string[]): DiffLine[] {
    const width = now.length + 1;
    const isTooLong = old.length * now.length > maxPairs;
    // How many lines the rest of the two texts have in common, from each pair of lines on.
    const common = new Uint16Array(isTooLong ? 0 : (old.length + 1) * width);

    for (let i = isTooLong ? -1 : old.length - 1; i >= 0; i--) {
        for (let j = now.length - 1; j >= 0; j--) {
            common[i * width + j] =
                old[i] === now[j]
                    ? common[(i + 1) * width + j + 1] + 1
                    : Math.max(
                          common[(i + 1) * width + j],
                          common[i * width + j + 1],
                      );
        }
    }

    const lines: DiffLine[] = [];
    let [i, j] = [0, 0];

    while (i < old.length || j < now.length) {
        if (!isTooLong && i < old.length && old[i] === now[j]) {
            lines.push({ change: 'same', text: old[i++] });
            j++;
        } else if (
            i < old.length &&
            (j === now.length ||
                isTooLong ||
                common[(i + 1) * width + j] >= common[i * width + j + 1])
        ) {
            lines.push({ change: 'removed', text: old[i++] });
        } else {
            lines.push({ change: 'added', text: now[j++] });
        }
    }

    return lines;
}
