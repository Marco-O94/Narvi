import { ConfirmDialog } from '@/components/confirm-dialog';
import { t, tn } from '@/lib/t';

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
            title={t('Delete :name?', { name })}
            description={
                articles > 0
                    ? tn(
                          'One article names them as author or reviewer. Choose another one there first.|:count articles name them as author or reviewer. Choose another one there first.',
                          articles,
                      )
                    : t(
                          'No article names them. What is written here is deleted for good.',
                      )
            }
            confirmLabel={t('Delete author')}
            disabled={articles > 0}
            form={{
                action: `/admin/articles/authors/${id}`,
                method: 'delete',
            }}
        />
    );
}
