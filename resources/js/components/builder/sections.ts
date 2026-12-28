import { typeOf, walk } from '@/components/blocks/tree';
import type { BlockInstance, BlockType } from '@/components/blocks/tree';
import type { Root } from '@/components/builder/root';

const SECTION = 'core/section';

/** The place of the content of a page in a template, which never goes in a section. */
export const CONTENT = 'core/page-content';

/** The primitive that a block starts with, through composites. Undefined when one of them is not installed. */
function startOf(type: string, catalogue: BlockType[]): string | undefined {
    const seen = new Set<string>();

    // A composite that contains itself has no end. The server refuses it.
    while (type !== SECTION && !seen.has(type)) {
        seen.add(type);
        const definition = typeOf(catalogue, type);

        if (!definition?.tree) {
            return definition?.type;
        }

        type = definition.tree.type;
    }

    return type === SECTION ? type : undefined;
}

/** Whether a block is a band across the page by itself: a section, a composite that starts with one, or the place of the content in a template. */
export const isSection = (type: string, catalogue: BlockType[]) =>
    [SECTION, CONTENT].includes(startOf(type, catalogue) ?? '');

/**
 * Give a section to the blocks of a page that stand outside one, as src/Pages/Sections.php does when it stores the page:
 * tests/fixtures/sections.json holds the two together. A page that needs nothing comes back as the same list, and
 * so do the blocks of a header or a footer, which the server stores as they are.
 */
export function inSections(
    blocks: BlockInstance[],
    catalogue: BlockType[],
    root: Root = 'page',
    /** Whether the page has the layout "blank": there the blocks that draw a design get a section that adds nothing. */
    isBlank = false,
): BlockInstance[] {
    const section = typeOf(catalogue, SECTION);
    const isLoose = ({ type }: BlockInstance) =>
        // An unknown block may be a section.
        startOf(type, catalogue) !== undefined && !isSection(type, catalogue);

    if (root !== 'page' || !section || !blocks.some(isLoose)) {
        return blocks;
    }

    const taken = new Set(walk(blocks).map(({ id }) => id));
    const wrapped: BlockInstance[] = [];
    let current: BlockInstance | null = null;
    let bleeds = false;

    for (const block of blocks) {
        if (!isLoose(block)) {
            wrapped.push(block);
            current = null;
            continue;
        }

        const start = startOf(block.type, catalogue)!;
        const isDrawn =
            isBlank &&
            (typeOf(catalogue, start)?.kind === 'markup' ||
                start.startsWith('site/'));

        if (!current || isDrawn !== bleeds) {
            bleeds = isDrawn;
            current = {
                id: freeId(block.id, taken),
                type: SECTION,
                version: section.version,
                props: bleeds ? { width: 'bleed' } : {},
                children: [],
            };
            taken.add(current.id);
            wrapped.push(current);
        }

        current.children.push(block);
    }

    return wrapped;
}

function freeId(first: string, taken: Set<string>): string {
    let id = `section-${first}`.slice(0, 64);

    for (let number = 2; taken.has(id); number++) {
        id = `${`section-${first}`.slice(0, 64 - `-${number}`.length)}-${number}`;
    }

    return id;
}
