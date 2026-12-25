<?php

namespace Narvi\Booking\Tools;

use App\Mcp\Tools\NarviTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Booking\Payments\Refund;
use Narvi\Booking\Reservations\Booking;
use Narvi\Booking\Reservations\Entry;
use Narvi\Core\Blocks\Violation;

#[Name('booking_get_booking')]
#[Description('Read one booking: what was booked and when, how the total is made up, what was paid online ("paid_total") and at the desk ("paid_outside"), what is still to pay at the place ("left_to_pay"), what went back, what still waits to be given back ("left_to_give_back"), until when a cancellation gives back which part, the refunds and what happened to it. "withdrawal_waits" says that whoever booked withdrew from the contract and that a person must act. Amounts are whole cents of "currency", with VAT, and "vat_rate" is in hundredths of a percent. The name, the email, the telephone, the message and the address of the page of the booking are left out: a person finds them in the panel. "is_request" says that the visitor asked first: "requested" waits for a person, "refused" is their no, with the reason left out, and "expired" without "answered_at" means that nobody answered in time. No tool books, accepts, refuses, moves, cancels or gives money back.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetBooking extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()->description('The id from booking_list_bookings, which is not the number in its code.')];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, ['id' => ['required', 'integer:strict']])) !== []) {
            return $this->refuse($violations);
        }

        $id = $request->get('id');
        $booking = Booking::query()->firstWhere('id', $id);

        return $booking === null
            ? $this->refuse([new Violation('arguments', '/id', 'exists', 'No booking has this id. Call booking_list_bookings to see them.', $id)])
            : Response::structured(['booking' => self::shown($booking), 'personal_data' => 'left out']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function shown(Booking $booking): array
    {
        return [
            ...ListBookings::row($booking),
            ...$booking->only(['source', 'language', 'lines', 'vat_rate', 'vat_total', 'payment', 'due_now', 'paid_total', 'paid_outside', 'refunded_total', 'cancellation']),
            'left_to_pay' => $booking->leftToPay(),
            'left_to_give_back' => $booking->leftToGiveBack(),
            'is_request' => $booking->is_request,
            'answered_at' => $booking->answered_at?->toIso8601String(),
            'withdrawn_at' => $booking->withdrawn_at?->toIso8601String(),
            'withdrawal_waits' => $booking->problem === 'withdrawal',
            'placed_at' => $booking->placed_at->toIso8601String(),
            'confirmed_at' => $booking->confirmed_at?->toIso8601String(),
            'ended_at' => $booking->ended_at?->toIso8601String(),
            'refunds' => $booking->refunds->map(fn (Refund $refund): array => [...$refund->only(['amount', 'reason', 'is_outside']), 'status' => $refund->status->value, 'created_at' => $refund->created_at?->toIso8601String()])->all(),
            'history' => $booking->history->map(fn (Entry $entry): array => ['at' => $entry->at->toIso8601String(), 'what' => $entry->what, 'data' => (object) $entry->data])->all(),
        ];
    }
}
