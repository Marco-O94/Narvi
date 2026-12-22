import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export function StorageLinkAlert() {
    return (
        <Alert>
            <TriangleAlert />
            <AlertTitle>Images cannot be shown</AlertTitle>
            <AlertDescription>
                <p>
                    The link from public/storage to the uploaded files is
                    missing or wrong. Run{' '}
                    <code>php artisan storage:link --force</code> on the server.
                </p>
            </AlertDescription>
        </Alert>
    );
}
