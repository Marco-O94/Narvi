import { Form, Head, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import TokensController from '@/actions/App/Http/Controllers/Settings/TokensController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
import TokenList from '@/components/token-list';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useClipboard } from '@/hooks/use-clipboard';
import { index } from '@/routes/tokens';
import type { Paginated, Token } from '@/types';

type Props = {
    tokens: Paginated<Token>;
    endpoint: string;
};

export default function Tokens({ tokens, endpoint }: Props) {
    const { flash, props } = usePage();
    const secret = flash.secret as string | undefined;

    return (
        <>
            <Head title="Access tokens" />

            <h1 className="sr-only">Access tokens</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Create a token"
                    description="An AI agent uses a token to work on this site in your name, without your password."
                />

                <p className="text-sm text-muted-foreground">
                    The agent connects to{' '}
                    <code className="wrap-anywhere">{endpoint}</code> and sends
                    the token in the <code>Authorization</code> header.
                </p>

                {secret && <Secret secret={secret} />}

                <Form
                    {...TokensController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                    placeholder="The agent that will use it"
                                    aria-invalid={Boolean(errors.name)}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="scope">Scope</Label>
                                <Select name="scope" defaultValue="read">
                                    <SelectTrigger
                                        id="scope"
                                        className="w-full"
                                        aria-invalid={Boolean(errors.scope)}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="read">
                                            Read: see pages, media and blocks
                                        </SelectItem>
                                        <SelectItem value="write">
                                            Write: also change, publish and
                                            delete pages
                                        </SelectItem>
                                        {props.auth.user.is_admin && (
                                            <SelectItem value="admin">
                                                Admin: also change the site and
                                                its blocks
                                            </SelectItem>
                                        )}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.scope} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="expires_on">
                                    Last day it works (optional)
                                </Label>
                                <Input
                                    id="expires_on"
                                    name="expires_on"
                                    type="date"
                                    aria-invalid={Boolean(errors.expires_on)}
                                />
                                <InputError message={errors.expires_on} />
                            </div>

                            <Button disabled={processing}>Create token</Button>
                        </>
                    )}
                </Form>
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Your tokens"
                    description="Revoke a token that you no longer use, or that someone else may have seen."
                />

                {tokens.data.length > 0 ? (
                    <TokenList
                        tokens={tokens.data}
                        revoke={TokensController.destroy}
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        You have no tokens.
                    </p>
                )}

                <Pagination list={tokens} label="Access tokens" />
            </div>
        </>
    );
}

function Secret({ secret }: { secret: string }) {
    const [copied, copy] = useClipboard();

    return (
        <Alert>
            <AlertTitle>Copy your token now</AlertTitle>
            <AlertDescription>
                <p>It is not shown again. Keep it like a password.</p>
                <div className="flex w-full flex-wrap items-center gap-2">
                    <Input
                        readOnly
                        value={secret}
                        aria-label="New token"
                        className="min-w-0 flex-1 font-mono"
                        onFocus={(event) => event.target.select()}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        onClick={async () => {
                            if (!(await copy(secret))) {
                                // The clipboard needs HTTPS.
                                toast.error(
                                    'Could not copy. Select the token and copy it.',
                                );
                            }
                        }}
                    >
                        {copied === secret ? 'Copied' : 'Copy'}
                    </Button>
                </div>
            </AlertDescription>
        </Alert>
    );
}

Tokens.layout = {
    breadcrumbs: [
        {
            title: 'Access tokens',
            href: index(),
        },
    ],
};
