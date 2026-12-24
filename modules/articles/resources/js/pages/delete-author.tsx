import { ConfirmDialog } from '@/components/confirm-dialog';

/** Asks before an author is deleted, or says why they stay. */
export function DeleteAuthor({
    id,
    name,
    articles,
    open,
    onOpenChange,
}: {
    id: number;
    name: string;
    /** How many name them, drafts included. */
    articles: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Delete ${name}?`}
            description={
                articles > 0
                    ? `${articles === 1 ? 'One article names' : `${articles} articles name`} them as author or reviewer. Choose another one there first.`
                    : 'No article names them. What is written here is deleted for good.'
            }
            confirmLabel="Delete author"
            disabled={articles > 0}
            form={{
                action: `/admin/articles/authors/${id}`,
                method: 'delete',
            }}
        />
    );
}
