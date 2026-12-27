// What runs in the frame that shows a block with code before anybody approved it. vite.config.ts makes one file of it, with React and every block
// of the build, because the frame has no network and nothing of the panel. See components/blocks/code-preview.tsx.
import { Component, StrictMode } from 'react';
import type { ReactNode } from 'react';
import { flushSync } from 'react-dom';
import { createRoot } from 'react-dom/client';
import { ActionScope } from '@/blocks/actions';
import { components } from '@/blocks/components';
import { MovementScope } from '@/blocks/movement';
import { RenderBlock } from '@/blocks/render';
import type { BlockNode } from '@/blocks/render';
import { assemble } from '@/blocks/sent';
import type { Built } from '@/blocks/sent';

export type Example = { name: string; tree: BlockNode };

/** What the frame says to the panel: how tall it is, and which examples do not render. Null is all of them. */
export type PreviewReport = {
    narvi: 'preview';
    height: number;
    failures: { example: string | null; message: string }[];
};

type Work = { type: string; built: string; examples: Example[] };

const failures: PreviewReport['failures'] = [];

const tell = () =>
    window.parent.postMessage(
        {
            narvi: 'preview',
            height: document.documentElement.offsetHeight,
            failures,
        } satisfies PreviewReport,
        // The origin of this document is no origin, so it cannot know the one around it. Nothing here is a secret.
        '*',
    );

const fail = (example: string | null, error: unknown) => {
    failures.push({
        example,
        message: error instanceof Error ? error.message : String(error),
    });
    tell();
};

class ExampleBoundary extends Component<
    { name: string; children: ReactNode },
    { failed: boolean }
> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    componentDidCatch(error: unknown) {
        fail(this.props.name, error);
    }

    render() {
        return this.state.failed ? null : this.props.children;
    }
}

async function start({ type, built, examples }: Work) {
    const file = URL.createObjectURL(
        new Blob([built], { type: 'text/javascript' }),
    );
    components[type] = await assemble(
        (await import(/* @vite-ignore */ file)) as Built,
    );

    const root = createRoot(document.getElementById('app')!);
    // At once: what the frame says first is after every example was tried.
    flushSync(() =>
        root.render(
            <StrictMode>
                <MovementScope isStill={false}>
                    {examples.map(({ name, tree }) => (
                        <section
                            key={name}
                            aria-label={name}
                            className="@container p-6 text-foreground"
                        >
                            <ExampleBoundary name={name}>
                                <ActionScope>
                                    <RenderBlock
                                        node={tree}
                                        components={components}
                                    />
                                </ActionScope>
                            </ExampleBoundary>
                        </section>
                    ))}
                </MovementScope>
            </StrictMode>,
        ),
    );

    new ResizeObserver(tell).observe(document.documentElement);
}

// A link would put another page in the frame.
document.addEventListener('click', (event) => {
    if ((event.target as Element).closest('a')) {
        event.preventDefault();
    }
});

start(JSON.parse(document.getElementById('work')!.textContent) as Work).catch(
    (error: unknown) => fail(null, error),
);
