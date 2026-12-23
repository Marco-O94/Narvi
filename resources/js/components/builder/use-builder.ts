import { useCallback, useReducer } from 'react';
import { trail } from '@/components/blocks/tree';
import { same } from '@/components/builder/document';
import type { PageDocument } from '@/components/builder/document';

/** How many changes can be undone. */
const STEPS = 30;

/** Changes of the same thing that follow each other this fast are one step, such as the letters of a word. In milliseconds. */
const PAUSE = 1200;

/** One change: what it was, and what the page and the selection were before it. */
export type Step = {
    label: string;
    doc: PageDocument;
    selected: string | null;
};

export type BuilderState = {
    doc: PageDocument;
    /** The page as the server has it. */
    saved: PageDocument;
    selected: string | null;
    past: Step[];
    future: Step[];
    /** What the last change was about, and when. */
    last: { key: string; at: number } | null;
};

export type Edit = (doc: PageDocument) => PageDocument;

export type BuilderAction =
    | {
          type: 'change';
          label: string;
          edit: Edit;
          key?: string;
          at: number;
          /** What is selected after it. Left out, the selection stays. */
          select?: string | null;
      }
    | { type: 'select'; id: string | null }
    | { type: 'undo' }
    | { type: 'redo' }
    /** Several steps at once: back when it is less than zero. */
    | { type: 'jump'; by: number }
    /** The server has this document. */
    | { type: 'saved'; doc: PageDocument };

const isThere = (doc: PageDocument, id: string | null) =>
    id !== null && trail(doc.blocks, id).length > 0 ? id : null;

export function reduce(
    state: BuilderState,
    action: BuilderAction,
): BuilderState {
    switch (action.type) {
        case 'change': {
            const { label, edit, key, at, select } = action;
            const doc = edit(state.doc);
            const selected = isThere(
                doc,
                select === undefined ? state.selected : select,
            );

            if (same(doc, state.doc)) {
                return { ...state, selected };
            }

            const joins =
                key !== undefined &&
                state.last?.key === key &&
                at - state.last.at < PAUSE;

            return {
                ...state,
                doc,
                selected,
                past: joins
                    ? state.past
                    : [
                          ...state.past,
                          { label, doc: state.doc, selected: state.selected },
                      ].slice(-STEPS),
                future: [],
                last: key === undefined ? null : { key, at },
            };
        }
        case 'select':
            return {
                ...state,
                selected: isThere(state.doc, action.id),
                last: null,
            };
        case 'undo':
        case 'redo': {
            const [from, to] =
                action.type === 'undo'
                    ? (['past', 'future'] as const)
                    : (['future', 'past'] as const);
            const step = state[from].at(-1);

            return step
                ? {
                      ...state,
                      doc: step.doc,
                      selected: isThere(step.doc, step.selected),
                      [from]: state[from].slice(0, -1),
                      [to]: [
                          ...state[to],
                          {
                              label: step.label,
                              doc: state.doc,
                              selected: state.selected,
                          },
                      ],
                      last: null,
                  }
                : state;
        }
        case 'jump':
            return Array.from({
                length: Math.abs(action.by),
            }).reduce<BuilderState>(
                (state) =>
                    reduce(state, { type: action.by < 0 ? 'undo' : 'redo' }),
                state,
            );
        case 'saved':
            return { ...state, saved: action.doc };
    }
}

export const startState = (doc: PageDocument, saved = doc): BuilderState => ({
    doc,
    saved,
    selected: null,
    past: [],
    future: [],
    last: null,
});

export type Change = (
    label: string,
    edit: Edit,
    options?: {
        key?: string;
        select?: string | null;
        /** Changes with the same key and the same time are one step, however long the pause between them. */
        at?: number;
    },
) => void;

/** The page that is open. Every change goes through change(), so none can forget the history or what is not saved. */
export function useBuilder(
    initial: PageDocument,
    /** The page as the server has it, which can need a change to be shown. */
    saved: PageDocument,
) {
    const [state, dispatch] = useReducer(reduce, null, () =>
        startState(initial, saved),
    );
    // The same function at every render: the canvas depends on it.
    const change: Change = useCallback(
        (label, edit, options) =>
            dispatch({
                type: 'change',
                label,
                edit,
                at: Date.now(),
                ...options,
            }),
        [],
    );

    return {
        ...state,
        dirty: !same(state.doc, state.saved),
        change,
        select: (id: string | null) => dispatch({ type: 'select', id }),
        jump: (by: number) => dispatch({ type: 'jump', by }),
        markSaved: (doc: PageDocument) => dispatch({ type: 'saved', doc }),
    };
}
