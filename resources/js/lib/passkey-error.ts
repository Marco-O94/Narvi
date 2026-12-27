import { t } from '@/lib/t';

/** An error of the package of the passkeys in the language of the panel. It puts the domain and the status into the English. */
export function passkeyError(error: string) {
    const domain = /^Passkeys can't be used on (.+?)\. For local/.exec(
        error,
    )?.[1];
    const status = /^Request failed with status (\d+)$/.exec(error)?.[1];

    if (domain) {
        return t(
            "Passkeys can't be used on :domain. For local development, use localhost.",
            { domain },
        );
    }

    return status
        ? t('Request failed with status :status', { status })
        : t(error);
}
