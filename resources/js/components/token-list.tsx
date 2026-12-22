import { Form } from '@inertiajs/react';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Token } from '@/types/auth';
import type { RouteFormDefinition } from '@/wayfinder';

type Props = {
    /** With the owner, in the list of the tokens of everyone. */
    tokens: (Token & { owner?: string })[];
    revoke: { form: (id: number) => RouteFormDefinition<'post'> };
};

export default function TokenList({ tokens, revoke }: Props) {
    return (
        <AnimatedList className="divide-y rounded-lg border">
            {tokens.map((token) => (
                <AnimatedItem
                    key={token.id}
                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                >
                    <div className="min-w-0">
                        <p className="flex flex-wrap items-center gap-2 font-medium">
                            <span className="wrap-anywhere">{token.name}</span>
                            <Badge variant="secondary">{token.scope}</Badge>
                            {token.expired && (
                                <Badge variant="outline">Expired</Badge>
                            )}
                        </p>
                        {token.owner && (
                            <p className="text-sm wrap-anywhere">
                                {token.owner}
                            </p>
                        )}
                        <p className="text-sm text-muted-foreground">
                            {token.lastUsedAt
                                ? `Last used ${token.lastUsedAt}`
                                : 'Never used'}
                            {', '}
                            {token.expiresAt
                                ? `valid through ${token.expiresAt}`
                                : 'never expires'}
                        </p>
                    </div>

                    <Dialog>
                        <DialogTrigger asChild>
                            <Button
                                size="sm"
                                variant="outline"
                                aria-label={`Revoke the token ${token.name}`}
                            >
                                Revoke
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle className="wrap-anywhere">
                                Revoke “{token.name}”?
                            </DialogTitle>
                            <DialogDescription>
                                Every agent that uses this token loses access at
                                once. It cannot be restored.
                            </DialogDescription>
                            <Form
                                {...revoke.form(token.id)}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            Revoke token
                                        </Button>
                                    </DialogFooter>
                                )}
                            </Form>
                        </DialogContent>
                    </Dialog>
                </AnimatedItem>
            ))}
        </AnimatedList>
    );
}
