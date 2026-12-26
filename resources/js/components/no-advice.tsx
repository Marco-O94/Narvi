import { Alert, AlertDescription } from '@/components/ui/alert';
import { t } from '@/lib/t';

/** On every page of the panel where a person enters a rate or a rule. */
export const NoAdvice = () => (
    <Alert role="note">
        <AlertDescription>
            {t(
                'Narvi computes with the rates and the rules that you enter. This is not tax or legal advice: have them checked by whoever keeps your books.',
            )}
        </AlertDescription>
    </Alert>
);
