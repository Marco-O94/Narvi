import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Inbox, SearchX, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { StatusBadge } from '@/components/status-badge';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type Message = {
    id: number;
    name: string;
    email: string;
    message: string;
    read: boolean;
    receivedAt: string;
    /** Only for suspected spam. */
    keepUrl: string | null;
    readUrl: string;
    deleteUrl: string;
};

const address = '/admin/contact/messages';

/** A visitor wrote the address, and one with a "?" could add recipients. */
const mailto = (email: string) =>
    `mailto:${encodeURIComponent(email).replace('%40', '@')}`;

export default function Messages({
    messages,
    isSpam,
    spamDays,
}: {
    messages: Paginated<Message>;
    isSpam: boolean;
    spamDays: number;
}) {
    const title = isSpam ? 'Suspected spam' : 'Messages';

    return (
        <>
            <Head title={title} />

            <Page>
                <PageHeader
                    title={title}
                    description={
                        isSpam
                            ? `What filled in a field that people cannot see. Mostly programs, but a real message can be here. Each is deleted ${spamDays} days after it came.`
                            : 'What visitors sent with the contact form.'
                    }
                    actions={
                        <Button variant="ghost" asChild>
                            {isSpam ? (
                                <Link href={address}>
                                    <ArrowLeft aria-hidden="true" />
                                    Back to messages
                                </Link>
                            ) : (
                                <Link href={`${address}/spam`}>
                                    <ShieldAlert aria-hidden="true" />
                                    Suspected spam
                                </Link>
                            )}
                        </Button>
                    }
                />

                <div className="space-y-4">
                    <Toolbar>
                        <ListSearch
                            list={messages}
                            label="Search by name, email or text"
                        />
                    </Toolbar>

                    {messages.data.length > 0 ? (
                        <DataList>
                            {messages.data.map((message) => (
                                <MessageRow
                                    key={message.id}
                                    message={message}
                                />
                            ))}
                        </DataList>
                    ) : messages.search ? (
                        <EmptyState
                            icon={SearchX}
                            title="No message matches the search"
                            action={
                                <Button variant="outline" asChild>
                                    <Link
                                        href={
                                            isSpam ? `${address}/spam` : address
                                        }
                                    >
                                        Clear search
                                    </Link>
                                </Button>
                            }
                        />
                    ) : isSpam ? (
                        <EmptyState icon={Inbox} title="No suspected spam" />
                    ) : (
                        <EmptyState icon={Inbox} title="No messages yet">
                            They come from pages with the Contact form block.
                        </EmptyState>
                    )}

                    <Pagination list={messages} label={title} />
                </div>
            </Page>
        </>
    );
}

function MessageRow({ message }: { message: Message }) {
    const [open, setOpen] = useState(false);

    return (
        <DataRow
            title={
                <DetailSheet
                    open={open}
                    onOpenChange={setOpen}
                    title={message.name}
                    description={
                        <>
                            {message.email}
                            <br />
                            <time dateTime={message.receivedAt}>
                                {new Date(message.receivedAt).toLocaleString(
                                    'en',
                                    { dateStyle: 'long', timeStyle: 'short' },
                                )}
                            </time>
                        </>
                    }
                    trigger={
                        <button
                            type="button"
                            className={message.read ? '' : 'font-semibold'}
                        >
                            {message.name}
                        </button>
                    }
                    footer={
                        <>
                            <Button asChild>
                                <a href={mailto(message.email)}>
                                    Reply by email
                                </a>
                            </Button>
                            {message.keepUrl && (
                                <Form
                                    action={message.keepUrl}
                                    method="put"
                                    options={{ preserveScroll: true }}
                                    onSuccess={() => setOpen(false)}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Not spam
                                        </Button>
                                    )}
                                </Form>
                            )}
                            {!message.keepUrl && !message.read && (
                                <Form
                                    action={message.readUrl}
                                    method="put"
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Mark as read
                                        </Button>
                                    )}
                                </Form>
                            )}
                            <div className="ml-auto">
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            variant="ghost"
                                            className="text-danger hover:bg-danger-soft hover:text-danger"
                                        >
                                            Delete
                                        </Button>
                                    }
                                    title={`Delete the message of ${message.name}?`}
                                    description="It is deleted for good."
                                    confirmLabel="Delete message"
                                    form={{
                                        action: message.deleteUrl,
                                        method: 'delete',
                                        onSuccess: () => setOpen(false),
                                    }}
                                />
                            </div>
                        </>
                    }
                >
                    <p className="max-w-prose text-sm/6 wrap-anywhere whitespace-pre-line">
                        {message.message}
                    </p>
                </DetailSheet>
            }
            meta={message.message}
            actions={
                <span className="pointer-events-none flex items-center gap-3 text-sm text-muted-foreground">
                    {!message.keepUrl && !message.read && (
                        <StatusBadge state="waits">Unread</StatusBadge>
                    )}
                    <span className="max-sm:hidden">
                        <RelativeTime date={message.receivedAt} />
                    </span>
                </span>
            }
        />
    );
}

Messages.layout = {
    breadcrumbs: [{ title: 'Messages', href: address }],
};
