import { Form, Head } from '@inertiajs/react';
import { AnimatedItem, AnimatedList } from '@/components/motion';
import { ListSearch, Pagination } from '@/components/pagination';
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
import type { Paginated } from '@/types';

type Message = {
    id: number;
    name: string;
    email: string;
    message: string;
    read: boolean;
    receivedAt: string;
    readUrl: string;
    deleteUrl: string;
};

export default function Messages({
    messages,
}: {
    messages: Paginated<Message>;
}) {
    return (
        <>
            <Head title="Messages" />

            <div className="space-y-6 p-4">
                <h1 className="text-xl font-semibold tracking-tight">
                    Messages
                </h1>

                <ListSearch
                    list={messages}
                    label="Search by name, email or text"
                />

                {messages.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {messages.search
                            ? 'No message matches the search.'
                            : 'No messages yet. They come from pages with the “Contact form” block.'}
                    </p>
                ) : (
                    <AnimatedList className="divide-y rounded-lg border">
                        {messages.data.map((message) => (
                            <AnimatedItem
                                key={message.id}
                                className="space-y-3 p-4"
                            >
                                <div>
                                    <h2 className="flex flex-wrap items-center gap-2 font-medium wrap-anywhere">
                                        {message.name}
                                        {!message.read && <Badge>Unread</Badge>}
                                    </h2>
                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        {message.email},{' '}
                                        <time dateTime={message.receivedAt}>
                                            {new Date(
                                                message.receivedAt,
                                            ).toLocaleString()}
                                        </time>
                                    </p>
                                </div>
                                <p className="text-sm wrap-anywhere whitespace-pre-line">
                                    {message.message}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {!message.read && (
                                        <Form
                                            action={message.readUrl}
                                            method="put"
                                            options={{ preserveScroll: true }}
                                        >
                                            {({ processing }) => (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={processing}
                                                    aria-label={`Mark as read: the message of ${message.name}`}
                                                >
                                                    Mark as read
                                                </Button>
                                            )}
                                        </Form>
                                    )}
                                    <DeleteMessage message={message} />
                                </div>
                            </AnimatedItem>
                        ))}
                    </AnimatedList>
                )}

                <Pagination list={messages} label="Messages" />
            </div>
        </>
    );
}

function DeleteMessage({ message }: { message: Message }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-label={`Delete the message of ${message.name}`}
                >
                    Delete
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle className="wrap-anywhere">
                    Delete the message of {message.name}?
                </DialogTitle>
                <DialogDescription>It is deleted for good.</DialogDescription>
                <Form
                    action={message.deleteUrl}
                    method="delete"
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button variant="destructive" disabled={processing}>
                                Delete message
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

Messages.layout = {
    breadcrumbs: [{ title: 'Messages', href: '/admin/contact/messages' }],
};
