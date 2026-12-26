import { Button } from '@/components/ui/button';
import { reloadAnyway } from '@/hooks/use-unsaved-changes';

/** Beside the button, where something may not be saved. */
export const reloadHint =
    'Reload to see the current version. That discards what you have not saved: copy what you want to keep first.';

/** For a screen that is behind the server. */
export const ReloadButton = () => (
    <Button type="button" size="sm" variant="outline" onClick={reloadAnyway}>
        Reload
    </Button>
);
