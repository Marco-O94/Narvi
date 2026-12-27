import { Head, Link, router } from '@inertiajs/react';
import { Inbox, SearchX } from 'lucide-react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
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
    // Not in its row: a refresh of the list can move that to the next page while somebody reads.
    const [message, setMessage] = useState<Message | null>(null);
    const [open, setOpen] = useState(false);
    const opener = useRef<HTMLButtonElement>(null);

    const show = (message: Message, button: HTMLButtonElement) => {
        opener.current = button;
        setMessage(message);
        setOpen(true);

        if (!message.read) {
            router.put(
                message.readUrl,
                {},
                {
                    async: true,
                    preserveScroll: true,
                    preserveState: true,
                    showProgress: false,
                },
            );
        }
    };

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
                                        onOpen={(button) =>
                                            show(message, button)
                                        }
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

            {message && (
                <MessageSheet
                    message={message}
                    open={open}
                    onOpenChange={setOpen}
                    opener={opener}
                />
            )}
        </>
    );
}

function MessageRow({
    message,
    onOpen,
}: {
    message: Message;
    onOpen: (button: HTMLButtonElement) => void;
}) {
    return (
        <DataRow
            title={
                <button
                    type="button"
                    aria-haspopup="dialog"
                    className={message.read ? '' : 'font-semibold'}
                    onClick={(event) => onOpen(event.currentTarget)}
                >
                    {message.name}
                </button>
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

function MessageSheet({
    message,
    open,
    onOpenChange,
    opener,
}: {
    message: Message;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The button of its row, which can be gone. */
    opener: RefObject<HTMLButtonElement | null>;
}) {
    const [deleting, setDeleting] = useState(false);

    return (
        <>
            <DetailSheet
                open={open}
                onOpenChange={onOpenChange}
                title={message.name}
                description={
                    <>
                        {message.email}
                        <br />
                        <time dateTime={message.receivedAt}>
                            {new Date(message.receivedAt).toLocaleString(
                                language(),
                                { dateStyle: 'long', timeStyle: 'short' },
                            )}
                        </time>
                    </>
                }
                onCloseAutoFocus={(event) => {
                    event.preventDefault();

                    // The dialog that comes in its place keeps the focus.
                    if (!deleting) {
                        (opener.current?.isConnected
                            ? opener.current
                            : document.querySelector<HTMLElement>(
                                  'main[tabindex]',
                              )
                        )?.focus();
                    }
                }}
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
                                onSuccess={() => onOpenChange(false)}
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
                        <Button
                            variant="ghost"
                            className="ml-auto text-danger hover:bg-danger-soft hover:text-danger"
                            onClick={() => {
                                onOpenChange(false);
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
    );
}

Messages.layout = () => ({
    breadcrumbs: [{ title: t('Messages'), href: address }],
});
