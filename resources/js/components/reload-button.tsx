import { Button } from '@/components/ui/button';
import { reloadAnyway } from '@/hooks/use-unsaved-changes';
import { msg, t } from '@/lib/t';

/** Beside the button, where something may not be saved. Give it to t(). */
export const reloadHint = msg(
    'Copy what you want to keep first: reloading discards what you have not saved.',
);

/** For a screen that is behind the server. */
export const ReloadButton = () => (
    <Button type="button" size="sm" variant="outline" onClick={reloadAnyway}>
        {t('Reload')}
    </Button>
);
