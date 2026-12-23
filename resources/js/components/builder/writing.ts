/** Where the author writes on the page. */
export type Spot = {
    id: string;
    /** Of the text in the props of the block. */
    path: string;
    /** Of the element: a composite can show the same prop twice. */
    element: string;
    /** Where the caret goes: where the click was, or the end. */
    point?: { x: number; y: number; word: boolean };
    /** One text written once is one step of the history. */
    session: number;
};

/** What is being written, outside of React's state so that only the text that opens or closes is drawn again. */
export function createWriting() {
    let current: Spot | null = null;
    let sessions = 0;
    const listeners = new Set<() => void>();
    const tell = () => listeners.forEach((listener) => listener());

    return {
        subscribe: (listener: () => void) => {
            listeners.add(listener);

            return () => void listeners.delete(listener);
        },
        current: () => current,
        /** Write in an element that EditableText has drawn. */
        open(target: HTMLElement, id: string, point?: Spot['point']) {
            current = {
                id,
                path: target.dataset.text!,
                element: target.dataset.spot!,
                point,
                session: ++sessions,
            };
            tell();
        },
        close() {
            if (current) {
                current = null;
                tell();
            }
        },
    };
}

export type Writing = ReturnType<typeof createWriting>;
