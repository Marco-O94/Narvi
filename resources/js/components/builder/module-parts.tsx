import { lazy, Suspense, useCallback } from 'react';
import type { ComponentType, Dispatch, SetStateAction } from 'react';

/** What a module shows in the Page tab, with the props that the module sends. */
export type ModulePart = {
    name: string;
    props: Record<string, unknown>;
    /** Under all that a person can change. */
    last?: boolean;
};

/** What the builder adds to the props of the module. */
export type ModulePartProps = {
    /** Says whether something is not saved, so that the builder asks before it is left. Its identity never changes. */
    onDirty: (isDirty: boolean) => void;
};

const files = import.meta.glob<{
    default: ComponentType<Record<string, unknown> & ModulePartProps>;
}>('/resources/js/pages/modules/*/builder/*.tsx');

const components = Object.fromEntries(
    Object.entries(files).map(([path, load]) => [
        path.replace(/^.*\/modules\/([^/]+)\/builder\/(.+)\.tsx$/, '$1/$2'),
        lazy(load),
    ]),
);

/** What the modules keep about the page. Each part saves on its own, apart from the page. */
export function ModuleParts({
    parts,
    onDirty,
}: {
    parts: ModulePart[];
    onDirty: Dispatch<SetStateAction<Record<string, boolean>>>;
}) {
    return parts.map((part) => (
        <Part
            key={part.name}
            name={part.name}
            props={part.props}
            onDirty={onDirty}
        />
    ));
}

function Part({
    name,
    props,
    onDirty,
}: Pick<ModulePart, 'name' | 'props'> & {
    onDirty: Dispatch<SetStateAction<Record<string, boolean>>>;
}) {
    const Component = components[name];
    const report = useCallback(
        (isDirty: boolean) =>
            onDirty((parts) => ({ ...parts, [name]: isDirty })),
        [name, onDirty],
    );

    return (
        Component && (
            <Suspense fallback={null}>
                <Component {...props} onDirty={report} />
            </Suspense>
        )
    );
}
