<?php

namespace Narvi\Contact;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MessageController extends Controller
{
    /**
     * Store what a visitor sends.
     */
    public function store(MessageRequest $request): RedirectResponse
    {
        // A bot gets the same answer as a person, so it does not learn to leave the field empty.
        if (! $request->isFromBot()) {
            Message::query()->create($request->validated());
        }

        return back();
    }

    public function index(): Response
    {
        return Inertia::render('modules/contact/messages', [
            // shortcut: the newest 200, paginate when a site receives more than its people delete
            'messages' => Message::query()->latest('id')->limit(200)->get()->map(fn (Message $message): array => [
                'id' => $message->id,
                'name' => $message->name,
                'email' => $message->email,
                'message' => $message->message,
                'read' => $message->read_at !== null,
                'receivedAt' => $message->created_at,
                // Addresses, and not generated routes: the page must still build when the module is removed.
                'readUrl' => route('contact.messages.read', $message, absolute: false),
                'deleteUrl' => route('contact.messages.destroy', $message, absolute: false),
            ]),
        ]);
    }

    public function read(Message $message): RedirectResponse
    {
        $message->forceFill(['read_at' => $message->read_at ?? $message->freshTimestamp()])->save();

        return redirect()->route('contact.messages.index');
    }

    public function destroy(Message $message): RedirectResponse
    {
        $message->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message deleted.')]);

        return redirect()->route('contact.messages.index');
    }
}
