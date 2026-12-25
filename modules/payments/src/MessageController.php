<?php

namespace Narvi\Payments;

use App\Models\Integration;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Where a provider says that something happened. Nothing in the message is believed, also when its signature is right: it only makes this server ask.
 */
final class MessageController
{
    /** Far above any message of a provider. */
    private const int BYTES = 1_000_000;

    public function __invoke(Request $request, string $provider, Providers $providers): Response
    {
        $service = $providers->of($provider);
        $connection = $providers->connected()[$provider] ?? null;

        if ($service === null || $connection === null) {
            return response('', 404);
        }

        if ((int) $request->header('Content-Length') > self::BYTES || strlen($request->getContent()) > self::BYTES) {
            return response('', 413);
        }

        try {
            $this->take($service->hear($request, $connection), $provider, $connection, $providers);
        } catch (BadSignature) {
            RateLimiter::attempt("shop-bad-signature|$provider", 1, fn () => Log::warning("A message without a valid signature came for \"$provider\". When payments are confirmed late, look at its signing secret or webhook ID."), 3600);

            return response('', 400);
        } catch (Throwable $exception) {
            if (! $exception instanceof ProviderUnreachable) {
                report($exception);
            }

            // It sends the message again later.
            return response('', 503);
        }

        return response('', 200);
    }

    private function take(Heard $heard, string $provider, Integration $connection, Providers $providers): void
    {
        $connection->worked();
        $id = mb_substr($heard->id, 0, 255);
        PaymentMessage::query()->insertOrIgnore(['provider' => $provider, 'message_id' => $id, 'type' => mb_substr($heard->type, 0, 100), 'received_at' => now()]);
        $message = PaymentMessage::query()->where('provider', $provider)->where('message_id', $id)->firstOrFail();

        // One that found no payment is looked at again: its module may have been off.
        if ($message->handled_at !== null && $message->payment_id !== null) {
            return;
        }

        // Our own name for it is the surest. The same account can serve another site, whose payments are not here.
        $payment = $providers->find($provider, ['id' => Str::isUuid($heard->ours) ? $heard->ours : null, 'reference' => $heard->reference, 'charge' => $heard->charge]);

        if ($payment !== null) {
            // Also for a refund or a dispute: it can come before the message that says that the money is there.
            Payments::settle($payment);

            match (true) {
                $heard->refund !== null && $payment->status->isFinal() => Refunds::settle($payment, $heard->refund),
                $heard->isDispute => Payments::dispute($payment),
                default => null,
            };
        }

        $message->update(['payment_id' => $payment?->id, 'handled_at' => now()]);
    }
}
