import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Token } from '@/types/auth';
import type { RouteFormDefinition } from '@/wayfinder';

type Props = {
    /** With the owner, in the list of the tokens of everyone. */
    tokens: (Token & { owner?: string })[];
    revoke: { form: (id: number) => RouteFormDefinition<'post'> };
};

export default function TokenList({ tokens, revoke }: Props) {
    return (
        <DataList>
            {tokens.map((token) => (
                <DataRow
                    key={token.id}
                    title={
                        <span className="flex items-center gap-2">
                            <span className="truncate">{token.name}</span>
                            <Badge variant="secondary">{token.scope}</Badge>
                            {token.expired && (
                                <StatusBadge tone="neutral">
                                    Expired
                                </StatusBadge>
                            )}
                        </span>
                    }
                    meta={
                        <span className="block wrap-anywhere whitespace-normal">
                            {token.owner && (
                                <span className="block">{token.owner}</span>
                            )}
                            {token.lastUsedAt
                                ? `Last used ${token.lastUsedAt}`
                                : 'Never used'}
                            {', '}
                            {token.expiresAt
                                ? `valid through ${token.expiresAt}`
                                : 'never expires'}
                        </span>
                    }
                    actions={
                        <ConfirmDialog
                            trigger={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    aria-label={`Revoke the token ${token.name}`}
                                >
                                    Revoke
                                </Button>
                            }
                            title={`Revoke “${token.name}”?`}
                            description="Every agent that uses this token loses access at once. It cannot be restored."
                            confirmLabel="Revoke token"
                            form={revoke.form(token.id)}
                        />
                    }
                />
            ))}
        </DataList>
    );
}
