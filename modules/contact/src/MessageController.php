<?php

namespace Narvi\Contact;

use App\Http\Controllers\Controller;
use App\Listing;
use App\Measurement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MessageController extends Controller
{
    /**
     * Store what a visitor sends.
     */
    public function store(MessageRequest $request, Measurement $measurement): RedirectResponse
    {
        $isSpam = $request->isSuspected();
        $id = (string) Str::uuid();
        (new Message($request->validated()))->forceFill(['is_spam' => $isSpam])->save();

        if (! $isSpam) {
            $measurement->confirm('form_sent', ['form' => '/contact/messages'], $measurement->visit($request), $id);
        }

        // The same answer for everybody, so a bot does not learn to leave the field empty. Without JavaScript the form reads
        // it from the page that comes next.
        Inertia::flash(['sent' => '/contact/messages', 'sent_id' => $id]);

        return back();
    }

    public function index(Request $request): Response
    {
        return $this->list($request, isSpam: false);
    }

    public function spam(Request $request): Response
    {
        return $this->list($request, isSpam: true);
    }

    private function list(Request $request, bool $isSpam): Response
    {
        return Inertia::render('modules/contact/messages', [
            'messages' => Listing::page($request, Message::query()->where('is_spam', $isSpam)->latest('id'), ['name', 'email', 'message'], fn (Message $message): array => [
                'id' => $message->id,
                'name' => $message->name,
                'email' => $message->email,
                'message' => $message->message,
                'read' => $message->read_at !== null,
                'receivedAt' => $message->created_at,
                // Addresses, and not generated routes: the page must still build when the module is removed.
                'keepUrl' => $isSpam ? route('contact.messages.keep', $message, absolute: false) : null,
                'readUrl' => route('contact.messages.read', $message, absolute: false),
                'deleteUrl' => route('contact.messages.destroy', $message, absolute: false),
            ]),
            'isSpam' => $isSpam,
            'spamDays' => Message::SPAM_DAYS,
        ]);
    }

    /**
     * Move a message that is not spam to the others, where it is not deleted after some days.
     */
    public function keep(Message $message): RedirectResponse
    {
        $message->forceFill(['is_spam' => false])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Moved to the messages.')]);

        return back(fallback: route('contact.messages.spam'));
    }

    public function read(Message $message): RedirectResponse
    {
        $message->forceFill(['read_at' => $message->read_at ?? $message->freshTimestamp()])->save();

        return back(fallback: route('contact.messages.index'));
    }

    public function destroy(Message $message): RedirectResponse
    {
        $message->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Message deleted.')]);

        return back(fallback: route('contact.messages.index'));
    }
}
