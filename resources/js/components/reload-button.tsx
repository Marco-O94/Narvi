import { Button } from '@/components/ui/button';
import { reloadAnyway } from '@/hooks/use-unsaved-changes';

/** Beside the button, where something may not be saved. */
export const reloadHint =
    'Copy what you want to keep first: reloading discards what you have not saved.';

/** For a screen that is behind the server. */
export const ReloadButton = () => (
    <Button type="button" size="sm" variant="outline" onClick={reloadAnyway}>
        Reload
    </Button>
);
