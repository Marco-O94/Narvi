import { Head, Link } from '@inertiajs/react';
import { Inbox, SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataList, DataRow } from '@/components/data-list';
import { ListCard } from '@/components/data-table';
import { DetailSheet } from '@/components/detail-sheet';
import { EmptyState } from '@/components/empty-state';
import { Form } from '@/components/form';
import { Page, PageHeader } from '@/components/page';
import { ListSearch, Pagination } from '@/components/pagination';
import { RelativeTime } from '@/components/relative-time';
import { SectionNav } from '@/components/section-nav';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { language, t } from '@/lib/t';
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
    const title = t(isSpam ? 'Suspected spam' : 'Messages');

    return (
        <>
            <Head title={title} />

            <Page>
                <PageHeader
                    title={t('Messages')}
                    description={
                        isSpam &&
                        t(
                            'A real message can be here. Each is deleted :days days after it came.',
                            { days: spamDays },
                        )
                    }
                />

                <div className="space-y-4">
                    <ListCard
                        label={title}
                        wideSearch
                        views={
                            <SectionNav
                                label={t('Views of the messages')}
                                value={isSpam ? 'spam' : 'messages'}
                                items={[
                                    {
                                        id: 'messages',
                                        title: t('Messages'),
                                        href: address,
                                    },
                                    {
                                        id: 'spam',
                                        title: t('Suspected spam'),
                                        href: `${address}/spam`,
                                    },
                                ]}
                            />
                        }
                        search={
                            <ListSearch
                                list={messages}
                                label={t('Search by name, email or text')}
                            />
                        }
                    >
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
                                title={t('No message matches the search')}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={
                                                isSpam
                                                    ? `${address}/spam`
                                                    : address
                                            }
                                        >
                                            {t('Clear search')}
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : isSpam ? (
                            <EmptyState
                                icon={Inbox}
                                title={t('No suspected spam')}
                            />
                        ) : (
                            <EmptyState
                                icon={Inbox}
                                title={t('No messages yet')}
                            >
                                {t(
                                    'They come from pages with the Contact form block.',
                                )}
                            </EmptyState>
                        )}
                    </ListCard>

                    <Pagination list={messages} label={title} />
                </div>
            </Page>
        </>
    );
}

function MessageRow({ message }: { message: Message }) {
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const opener = useRef<HTMLButtonElement>(null);

    return (
        <DataRow
            title={
                <>
                    <DetailSheet
                        open={open}
                        onOpenChange={setOpen}
                        title={message.name}
                        description={
                            <>
                                {message.email}
                                <br />
                                <time dateTime={message.receivedAt}>
                                    {new Date(
                                        message.receivedAt,
                                    ).toLocaleString(language(), {
                                        dateStyle: 'long',
                                        timeStyle: 'short',
                                    })}
                                </time>
                            </>
                        }
                        trigger={
                            <button
                                ref={opener}
                                type="button"
                                className={message.read ? '' : 'font-semibold'}
                            >
                                {message.name}
                            </button>
                        }
                        // The dialog that comes in its place keeps the focus.
                        onCloseAutoFocus={(event) =>
                            deleting && event.preventDefault()
                        }
                        footer={
                            <>
                                <Button asChild>
                                    <a href={mailto(message.email)}>
                                        {t('Reply by email')}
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
                                                {t('Not spam')}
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
                                                {t('Mark as read')}
                                            </Button>
                                        )}
                                    </Form>
                                )}
                                <Button
                                    variant="ghost"
                                    className="ml-auto text-danger hover:bg-danger-soft hover:text-danger"
                                    onClick={() => {
                                        setOpen(false);
                                        setDeleting(true);
                                    }}
                                >
                                    {t('Delete')}
                                </Button>
                            </>
                        }
                    >
                        <p className="max-w-prose text-sm/6 wrap-anywhere whitespace-pre-line">
                            {message.message}
                        </p>
                    </DetailSheet>
                    <ConfirmDialog
                        open={deleting}
                        onOpenChange={setDeleting}
                        title={t('Delete the message of :name?', {
                            name: message.name,
                        })}
                        description={t('It is deleted for good.')}
                        confirmLabel={t('Delete message')}
                        form={{ action: message.deleteUrl, method: 'delete' }}
                        focusAfter={opener}
                    />
                </>
            }
            meta={message.message}
            actions={
                <span className="pointer-events-none flex items-center gap-3 text-sm text-muted-foreground">
                    {!message.keepUrl && !message.read && (
                        <StatusBadge state="waits">{t('Unread')}</StatusBadge>
                    )}
                    <span className="max-sm:hidden">
                        <RelativeTime date={message.receivedAt} />
                    </span>
                </span>
            }
        />
    );
}

Messages.layout = () => ({
    breadcrumbs: [{ title: t('Messages'), href: address }],
});
