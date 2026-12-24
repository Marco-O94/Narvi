<?php

namespace Narvi\Shop\Mails;

use App\Site;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use LogicException;
use Narvi\Shop\Blocks;
use Narvi\Shop\Checkout\Way;
use Narvi\Shop\Customers\Withdrawal;
use Narvi\Shop\Money;
use Narvi\Shop\Orders\Order;
use Narvi\Shop\Orders\OrderController;
use Narvi\Shop\Orders\OrderLine;
use Narvi\Shop\Payments\Providers;
use Narvi\Shop\Payments\Refund;
use Narvi\Shop\Selling;
use Narvi\Shop\Shop;
use Symfony\Component\Mime\Email;

/**
 * What a mail says, as HTML and as text. Both are written from the same list of parts, and nothing in them is read as Markdown or as HTML: a name or a message
 * that a visitor typed stays what it is.
 *
 * A part is "heading", "text", a "link" with its "href", or "rows", each with what stands at its left and at its right.
 */
class Letter extends Mailable
{
    /** @var list<array{heading?: string, text?: string, link?: string, href?: string, rows?: list<array{string, string}>}> */
    private array $parts = [];

    private readonly string $title;

    public function __construct(private readonly Mail $mail)
    {
        $order = $mail->order;
        $kind = $mail->kind;
        $isPickup = ($order->shipping['kind'] ?? null) === 'pickup';
        $this->title = $this->word('subject.'.($kind === 'shipped' && $isPickup ? 'collected' : $kind), ['order' => $order === null ? '' : OrderController::nameOf($order, $mail->language)]);

        match ($kind) {
            'processing', 'payment_failed' => $this->say($this->word($kind))->toOrder(),
            'confirmation' => $this->confirm(),
            'shipped' => $this->ship($isPickup),
            'cancelled' => $this->say($this->word('cancelled'))->toOrder(),
            'refunded' => $this->giveBack(),
            'withdrawal' => $this->withdraw(),
            'orders' => $this->list(),
            'sign_in' => $this->say($this->word('sign_in'))->link($this->word('sign_in_link'), (string) $mail->data['path'])->say($this->word('not_you')),
            'shop_order' => $this->announce(),
            'shop_problem' => $this->say($this->word("problems.{$mail->data['problem']}"))->panel(),
            'shop_withdrawal' => $this->withdraw()->panel(),
            default => throw new LogicException("Nothing is written for \"$kind\"."),
        };
    }

    public function envelope(): Envelope
    {
        $seller = Selling::current()['seller'];
        $isTest = $this->mail->order?->is_test === true;

        return new Envelope(
            from: new Address((string) config('mail.from.address'), Site::current()->name),
            replyTo: $this->isForShop() || $seller['email'] === null ? [] : [new Address($seller['email'], (string) $seller['name'])],
            subject: ($isTest ? "[{$this->word('test')}] " : '').$this->title,
            using: [fn (Email $message): Email => $message->text($this->written('mail-text'))],
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->written('mail'));
    }

    private function written(string $view): string
    {
        $seller = Selling::current()['seller'];

        return View::file(__DIR__."/../../resources/views/$view.blade.php", [
            'language' => $this->mail->language,
            'title' => $this->title,
            'parts' => $this->parts,
            'seller' => $this->isForShop() ? [] : array_values(array_filter([
                $seller['name'], $seller['address'], $seller['email'], $seller['phone'],
                $seller['tax_number'] === null ? null : $this->word('tax_number', ['number' => $seller['tax_number']]),
                $seller['register'],
            ])),
        ])->render();
    }

    /**
     * The conditions as they were at the order. The law wants them in a form that the buyer can keep, and a link can change.
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $terms = $this->mail->kind === 'confirmation' ? DB::table('shop_terms')->where('hash', $this->mail->order?->terms_hash)->value('text') : null;

        return $terms === null ? [] : [Attachment::fromData(fn (): string => $terms, $this->word('file'))->withMime('text/plain; charset=UTF-8')];
    }

    /**
     * The confirmation of the contract, with all that the law asks for in it.
     */
    private function confirm(): self
    {
        $order = $this->order();
        ['withdrawal_days' => $days, 'return_cost' => $payer, 'vat_note' => $note, 'seller' => $seller] = Selling::current();
        $language = $this->mail->language;
        $this->say($this->word('confirmation', ['day' => OrderController::dayOf($order, $language)]));

        if ($order->is_test) {
            $this->say(Blocks::word('order.test', $language));
        }

        $this->articles($order);

        if ($note !== null) {
            $this->say($note);
        }

        $payment = $order->paidBy();
        $label = $payment === null ? null : app(Providers::class)->of($payment->provider)?->label($language);
        $this->say($label === null ? null : $this->word('paid_with', ['provider' => $label]))
            ->heading(Blocks::word('order.how', $language))
            ->say($this->arrival($order))
            ->toOrder()
            ->heading($this->word('withdrawal_title'));

        $excepted = $order->lines->where('withdrawal', false)->pluck('title')->all();

        if (count($excepted) < $order->lines->count()) {
            $this->say($this->word('withdrawal_right', ['days' => $days]).' '.$this->word($payer === 'shop' ? 'return_shop' : 'return_customer'))
                ->link(Blocks::word('order.withdraw', $language), $order->path('/withdraw'));
        }

        $this->say($excepted === [] ? null : $this->word('withdrawal_not', ['articles' => implode(', ', $excepted)]))
            ->heading($this->word('guarantee_title'))
            ->say($this->word('guarantee'));

        if (($page = Selling::pages($language)['guarantee_page'] ?? null) !== null) {
            $this->link($page->title, $page->path);
        }

        return $this->say($this->word('complaints', ['email' => (string) $seller['email']]))
            ->say($order->terms_hash === null ? null : $this->word('attached', ['file' => $this->word('file')]))
            ->say($this->word('no_invoice'));
    }

    private function ship(bool $isPickup): self
    {
        $order = $this->order();
        $this->say($this->word($isPickup ? 'collected' : 'shipped'));

        if (! $isPickup) {
            $this->say($order->carrier === null ? null : $this->word('carrier', ['carrier' => $order->carrier]));
            preg_match('~^https://\S+$~D', (string) $order->tracking) === 1
                ? $this->link($this->word('follow'), (string) $order->tracking)
                : $this->say($order->tracking === null ? null : $this->word('tracking', ['code' => $order->tracking]));
        }

        $this->parts[] = ['rows' => array_values($order->lines->map(fn (OrderLine $line): array => [self::article($line), ''])->all())];

        return $this->toOrder();
    }

    /**
     * How much, and for which articles when it is for some. Not what each costs: the delivery or another amount may be in it too.
     */
    private function giveBack(): self
    {
        $data = $this->mail->data ?? [];
        $this->say($this->word('refunded', ['amount' => Money::shown((int) $data['amount'], (string) $data['currency'], $this->mail->language)]));
        // One that waited since before an update has no refund.
        $pieces = isset($data['refund']) ? Refund::query()->find($data['refund'])->lines ?? [] : [];

        if ($pieces !== []) {
            $lines = $this->order()->lines->keyBy('id');
            $this->parts[] = ['rows' => array_values(array_map(fn (array $piece): array => [self::article($lines[$piece['line']], $piece['quantity']), ''], $pieces))];
        }

        return $this->toOrder();
    }

    private function withdraw(): self
    {
        $withdrawal = Withdrawal::query()->with('order.lines')->findOrFail((int) $this->mail->data['withdrawal']);
        $at = $withdrawal->sent_at->copy()->setTimezone($zone = Shop::settings()['timezone']);
        $this->say($this->word($this->isForShop() ? 'shop_withdrawal' : 'withdrawal'));
        $moment = [$this->word('moment'), Blocks::day($at, $this->mail->language).", {$at->format('H:i')} ($zone)"];
        $number = [Blocks::word('withdraw.number', $this->mail->language), $withdrawal->number];

        // Anybody can type any address there: whoever never bought gets none of the words of a stranger from the shop.
        if (! $this->isForShop() && $withdrawal->order_id === null && Order::query()->where('email_hash', Order::emailHash($withdrawal->email))->whereNotNull('paid_at')->doesntExist()) {
            $this->parts[] = ['rows' => [$moment, ...preg_match('/^[\d# ]{1,20}$/D', $withdrawal->number) === 1 ? [$number] : []]];

            return $this->say($this->word('withdrawal_rest'));
        }

        $this->parts[] = ['rows' => [
            $moment,
            $number,
            [Blocks::word('withdraw.name', $this->mail->language), $withdrawal->name],
            [Blocks::word('withdraw.email', $this->mail->language), $withdrawal->email],
            ...array_map(fn (string $what): array => [Blocks::word('order.articles', $this->mail->language), $what], $withdrawal->what()),
        ]];

        return $this->isForShop() && $withdrawal->order_id === null ? $this->say($this->word('no_order')) : $this;
    }

    /**
     * The addresses of the orders of an email, for whoever lost them.
     */
    private function list(): self
    {
        $this->say($this->word('orders'));

        foreach (Order::query()->whereKey($this->mail->data['orders'] ?? [])->orderByDesc('id')->get() as $order) {
            $this->link(OrderController::nameOf($order, $this->mail->language).', '.OrderController::dayOf($order, $this->mail->language), $order->path());
        }

        return $this->say($this->word('not_you'));
    }

    private function announce(): self
    {
        $order = $this->order();
        $address = $order->addresses()->where('kind', 'billing')->first()->data ?? null;

        return $this->say($address['name'] ?? null)->articles($order)->say($this->arrival($order))->say($order->note)->panel();
    }

    private function articles(Order $order): self
    {
        $language = $this->mail->language;
        $price = fn (int $amount): string => Money::shown($amount, $order->currency, $language);
        $amounts = OrderController::amounts($order->discount_total, $order->shipping_total, $order->total, $order->vat, $order->currency, $language);
        $this->parts[] = ['rows' => [
            ...$order->lines->map(fn (OrderLine $line): array => [
                self::article($line).($line->available_on === null ? '' : '. '.Blocks::word('cart.later', $language, ['day' => Blocks::day($line->available_on, $language)])),
                $price($line->total),
            ])->all(),
            ...$amounts['discount'] === null ? [] : [[Blocks::word('order.discount', $language), $amounts['discount']]],
            [Blocks::word('order.shipping', $language), (string) $amounts['shipping']],
            [Blocks::word('order.total', $language), $amounts['total']],
            ...array_map(fn (string $vat): array => [$vat, ''], $amounts['vat']),
        ]];

        return $this;
    }

    /**
     * How it arrives, when and where.
     */
    private function arrival(Order $order): string
    {
        $way = $order->shipping === null ? null : Way::shown($order->shipping, $this->mail->language);

        return implode("\n", array_filter([$way['name'] ?? null, $way['days'] ?? null, $way['place'] ?? null, ...OrderController::address($order, $this->mail->language)]));
    }

    private function heading(string $heading): self
    {
        $this->parts[] = ['heading' => $heading];

        return $this;
    }

    private function say(?string $text): self
    {
        if ($text !== null && $text !== '') {
            $this->parts[] = ['text' => $text];
        }

        return $this;
    }

    /**
     * @param  string  $address  of this site when it begins with a "/"
     */
    private function link(string $link, string $address): self
    {
        $this->parts[] = ['link' => $link, 'href' => str_starts_with($address, '/') ? Site::url($address) : $address];

        return $this;
    }

    private function toOrder(): self
    {
        return $this->link($this->word('see'), $this->order()->path());
    }

    private function panel(): self
    {
        return $this->link($this->word('panel'), $this->mail->order === null ? route('shop.withdrawals.index', absolute: false) : route('shop.orders.show', $this->mail->order, absolute: false));
    }

    private function order(): Order
    {
        return $this->mail->order ?? throw new LogicException('The mail is about no order.');
    }

    private function isForShop(): bool
    {
        return str_starts_with($this->mail->kind, 'shop_');
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private function word(string $name, array $values = []): string
    {
        return Blocks::word("mail.$name", $this->mail->language, ['site' => Site::current()->name, ...$values]);
    }

    private static function article(OrderLine $line, ?int $quantity = null): string
    {
        return ($quantity ?? $line->quantity)." × $line->title".implode('', array_map(fn (array $option): string => ", {$option['name']}: {$option['value']}", $line->options))." ($line->sku)";
    }
}
