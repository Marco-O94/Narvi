import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { language, t } from '@/lib/t';
import type { Token } from '@/types/auth';
import type { RouteFormDefinition } from '@/wayfinder';

type Props = {
    /** With the owner, in the list of the tokens of everyone. */
    tokens: (Token & { owner?: string })[];
    revoke: { form: (id: number) => RouteFormDefinition<'post'> };
};

const used = ({ lastUsedAt }: Token) =>
    lastUsedAt ? t('last used :when', { when: lastUsedAt }) : t('never used');

const expires = ({ expiresAt, expired }: Token) =>
    expiresAt
        ? t(expired ? 'expired on :date' : 'works until :date', {
              date: new Date(expiresAt).toLocaleDateString(language(), {
                  dateStyle: 'medium',
                  timeZone: 'UTC',
              }),
          })
        : t('never expires');

export default function TokenList({ tokens, revoke }: Props) {
    return (
        <DataList>
            {tokens.map((token) => (
                <DataRow
                    key={token.id}
                    title={
                        <span className="flex items-center gap-2">
                            <span className="truncate">{token.name}</span>
                            {token.expired && (
                                <StatusBadge state="off">
                                    {t('Expired')}
                                </StatusBadge>
                            )}
                        </span>
                    }
                    meta={
                        <span className="block wrap-anywhere whitespace-normal">
                            {token.owner && (
                                <span className="block">{token.owner}</span>
                            )}
                            <span className="capitalize">
                                {t(token.scope, {}, 'scope')}
                            </span>
                            {`, ${used(token)}, ${expires(token)}`}
                        </span>
                    }
                    actions={
                        <ConfirmDialog
                            trigger={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    aria-label={t('Revoke the token :name', {
                                        name: token.name,
                                    })}
                                >
                                    {t('Revoke')}
                                </Button>
                            }
                            title={t('Revoke “:name”?', { name: token.name })}
                            description={t(
                                'Every agent that uses this token loses access at once. It cannot be restored.',
                            )}
                            confirmLabel={t('Revoke token')}
                            form={revoke.form(token.id)}
                        />
                    }
                />
            ))}
        </DataList>
    );
}
