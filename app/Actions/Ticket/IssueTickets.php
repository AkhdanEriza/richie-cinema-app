<?php

declare(strict_types=1);

namespace App\Actions\Ticket;

use App\Contracts\TicketTokenSigner;
use App\Enums\TicketStatus;
use App\Models\Booking;
use App\Models\Ticket;
use App\Support\ShortCode;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class IssueTickets
{
    private const int MAX_CODE_ATTEMPTS = 6;

    public function __construct(
        private readonly TicketTokenSigner $tokenSigner,
    ) {}

    /**
     * Issue one ticket per active seat for the given booking in seat-label order.
     * Call inside the same DB::transaction that transitions the booking to paid.
     *
     * @param  (Closure(): string)|null  $codeGenerator
     * @return Collection<int, Ticket>
     */
    public function handle(Booking $booking, ?Closure $codeGenerator = null): Collection
    {
        $generator = $codeGenerator ?? static fn (): string => ShortCode::ticketCode();

        $activeSeats = DB::table('booking_seats')
            ->join('seats', 'seats.id', '=', 'booking_seats.seat_id')
            ->where('booking_seats.booking_id', $booking->id)
            ->where('booking_seats.is_active', 1)
            ->orderBy('seats.row_label')
            ->orderBy('seats.number')
            ->select(['booking_seats.id'])
            ->get();

        /** @var Collection<int, Ticket> $tickets */
        $tickets = new Collection;

        foreach ($activeSeats as $seatRow) {
            $bookingSeatId = (int) $seatRow->id;
            $ulid = strtolower((string) Str::ulid());
            $tokenHash = $this->tokenSigner->hash($ulid);

            $tickets->push($this->createTicketWithCodeRetry(
                bookingSeatId: $bookingSeatId,
                ulid: $ulid,
                tokenHash: $tokenHash,
                generator: $generator,
            ));
        }

        return $tickets;
    }

    /**
     * @param  Closure(): string  $generator
     */
    private function createTicketWithCodeRetry(
        int $bookingSeatId,
        string $ulid,
        string $tokenHash,
        Closure $generator,
    ): Ticket {
        for ($attempt = 1; $attempt <= self::MAX_CODE_ATTEMPTS; $attempt++) {
            $ticket = new Ticket;
            $ticket->forceFill([
                'ulid' => $ulid,
                'code' => $generator(),
                'booking_seat_id' => $bookingSeatId,
                'token_hash' => $tokenHash,
                'status' => TicketStatus::Valid->value,
                'used_at' => null,
            ]);

            try {
                $ticket->save();

                return $ticket;
            } catch (UniqueConstraintViolationException $exception) {
                if (! str_contains($exception->getMessage(), 'tickets_code_unique')) {
                    throw $exception;
                }

                if ($attempt === self::MAX_CODE_ATTEMPTS) {
                    throw new RuntimeException(
                        'Unable to generate a unique ticket code after maximum retries.',
                        0,
                        $exception,
                    );
                }
            }
        }

        throw new RuntimeException('Unable to generate a unique ticket code after maximum retries.');
    }
}
