import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { AuthorPreview } from '@/pages/modules/articles/author-preview';

const nobody = {
    kind: 'person' as const,
    name: '',
    role: '',
    about: '',
    picture: '',
    page: '',
    qualifications: [],
    subjects: [],
    profiles: [],
};
const text = (author: typeof nobody) =>
    renderToStaticMarkup(<AuthorPreview author={author} />)
        .replace(/<[^>]+>/g, '|')
        .replace(/\|+/g, '|');

test('the preview shows what is written, and says what is missing where it would be', () => {
    expect(text(nobody)).toContain(
        '|Their name|Nothing on what they know|Qualifications|None written|Subjects|None written|Elsewhere|No public profile|',
    );

    const written = text({
        ...nobody,
        name: 'Anna',
        role: 'Potter',
        about: 'Clay.',
        qualifications: ['Diploma'],
        subjects: ['Vases'],
        profiles: ['https://www.example.com/anna/'],
    } as unknown as typeof nobody);
    expect(written).toContain('|By| |Anna|Potter|');
    // As the block writes the address.
    expect(written).toContain('|Elsewhere|example.com/anna|');
    expect(written).not.toMatch(/None written|No role|No public profile/);
});
