<?php

namespace Narvi\Payments;

use App\Models\Integration;
use App\Site;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Narvi\Core\Modules\IntegrationGroup;
use Narvi\Core\Modules\ReceivesMessages;
use Narvi\Core\Modules\TestableIntegration;

/**
 * What Stripe and PayPal have in common.
 */
abstract class HostedProvider implements PaymentProvider, ReceivesMessages, TestableIntegration
{
    /** In Providers, and in the address of its messages. */
    public const string NAME = '';

    public function group(): IntegrationGroup
    {
        return IntegrationGroup::Payments;
    }

    public function messagesAt(): string
    {
        return Site::url('/shop/payments/'.static::NAME.'/messages');
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     *
     * @throws ProviderUnreachable when it is not known what the service did with it
     */
    protected function ask(Closure $request): Response
    {
        try {
            $answer = $request(Http::connectTimeout(5)->timeout(10)->withoutRedirecting()->acceptJson());
        } catch (ConnectionException) {
            // Its message can hold the whole address.
            throw new ProviderUnreachable("{$this->title()} did not answer.");
        }

        // 409 is the same request that still runs, and 429 is too many of them.
        return $answer->serverError() || $answer->redirect() || in_array($answer->status(), [409, 429], true)
            ? throw new ProviderUnreachable("{$this->title()} could not answer, with the status {$answer->status()}.")
            : $answer;
    }

    /**
     * Tell the panel when the keys are the problem.
     */
    protected function marked(Integration $connection, Response $answer): Response
    {
        if (in_array($answer->status(), [401, 403], true)) {
            $connection->failed("{$this->title()} refused the keys, or they lack a permission.");
        }

        return $answer;
    }

    /**
     * What the button "Send a test" cannot prove.
     */
    protected function lastMessage(Integration $connection): string
    {
        $last = PaymentMessage::since(static::NAME, $connection)->orderByDesc('id')->first();

        return $last === null
            ? 'No signed message has come with these keys yet. Make one test order to see that they arrive.'
            : "The last signed message came on {$last->received_at->utc()->format('Y-m-d H:i')} UTC.";
    }

    /**
     * A word of lang/<language>/site.php, in English when there are none in this language.
     */
    protected static function word(string $name, string $language): string
    {
        $short = strtolower(explode('-', $language)[0]);

        return (string) Lang::get("payments::site.$name", [], Lang::hasForLocale("payments::site.$name", $short) ? $short : 'en');
    }

    /**
     * A text of an answer, or null when it is not there.
     */
    protected static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
