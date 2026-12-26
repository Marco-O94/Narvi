/** A section of the dashboard, as App\Dashboard stores it: the names of its components, by column. */
export type Section = {
    columns: string[][];
    /** Of two columns, the first is twice as wide. */
    wide?: boolean;
};

/** While it is changed. The id keeps it the same one wherever it goes. */
export type Draft = Section & { id: number };

/** A position in a column, among the other components of it. */
export type Place = { section: number; column: number; index: number };

export type Shape = { columns: 1 | 2 | 3; wide: boolean };

/** The components that are on the dashboard. */
export const placed = (sections: Section[]) =>
    sections.flatMap(({ columns }) => columns.flat());

export const placeOf = (sections: Section[], name: string): Place | null => {
    for (const [section, { columns }] of sections.entries()) {
        for (const [column, names] of columns.entries()) {
            const index = names.indexOf(name);

            if (index >= 0) {
                return { section, column, index };
            }
        }
    }

    return null;
};

export const without = <S extends Section>(sections: S[], name: string): S[] =>
    sections.map((section) => ({
        ...section,
        columns: section.columns.map((names) =>
            names.filter((other) => other !== name),
        ),
    }));

/** Move a component to a place, or add one that was not on the dashboard. */
export const put = <S extends Section>(
    sections: S[],
    name: string,
    { section, column, index }: Place,
): S[] =>
    without(sections, name).map((other, at) =>
        at === section
            ? {
                  ...other,
                  columns: other.columns.map((names, position) =>
                      position === column
                          ? names.toSpliced(index, 0, name)
                          : names,
                  ),
              }
            : other,
    );

/**
 * Where one step takes a component: past the end of a column it goes to the next one, and past the last column to the next section.
 * So two buttons reach every place. Null at the ends of the dashboard.
 */
export const step = (
    sections: Section[],
    name: string,
    by: -1 | 1,
): Place | null => {
    const from = placeOf(sections, name);

    if (!from) {
        return null;
    }

    const { section, column, index } = from;

    if (index + by in sections[section].columns[column]) {
        return { section, column, index: index + by };
    }

    const all = sections.flatMap(({ columns }, section) =>
        columns.map((names, column) => ({
            section,
            column,
            index: by > 0 ? 0 : names.length,
        })),
    );
    const at = all.findIndex(
        (place) => place.section === section && place.column === column,
    );

    return all[at + by] ?? null;
};

/** Another number of columns. What was in a column that goes away moves to the last one left. */
export const reshape = <S extends Section>(
    section: S,
    { columns: count, wide }: Shape,
): S => {
    const { columns } = section;
    const kept = [
        ...columns.slice(0, count - 1),
        columns.slice(count - 1).flat(),
    ];

    return {
        ...section,
        columns: Array.from({ length: count }, (_, at) => kept[at] ?? []),
        wide,
    };
};
