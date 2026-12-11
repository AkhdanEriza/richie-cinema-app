<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\OperationalEvent;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketValidationOutcome;
use App\Logging\OperationalLogger;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CheckIntegrityCommand extends Command
{
    protected $signature = 'richie:check-integrity';

    protected $description = 'Memeriksa invarian integritas data transaksi (IC-01 sampai IC-05)';

    public function handle(OperationalLogger $operationalLogger): int
    {
        $counts = [
            'IC-01' => $this->countPaidBookingsWithTicketMismatch(),
            'IC-02' => $this->countActiveSeatsForInactiveBookings(),
            'IC-03' => $this->countPendingBookingsWithActiveSeatMismatch(),
            'IC-04' => $this->countPaidBookingsWithPaymentMismatch(),
            'IC-05' => $this->countUsedTicketsWithoutAcceptedValidation(),
        ];

        $total = array_sum($counts);

        foreach ($counts as $code => $count) {
            $this->line(sprintf('%s: %d temuan', $code, $count));
        }

        if ($total > 0) {
            $operationalLogger->record(OperationalEvent::IntegrityCheckFailed, [
                'findings' => $counts,
                'total' => $total,
            ]);

            $this->error(sprintf('Pemeriksaan integritas gagal: %d temuan ditemukan.', $total));

            return self::FAILURE;
        }

        $this->info('Pemeriksaan integritas selesai: 0 temuan.');

        return self::SUCCESS;
    }

    private function countPaidBookingsWithTicketMismatch(): int
    {
        return $this->countSubqueryRows(
            <<<'SQL'
            SELECT COUNT(*) AS aggregate FROM (
                SELECT b.id
                FROM bookings b
                LEFT JOIN booking_seats bs ON bs.booking_id = b.id
                LEFT JOIN tickets t ON t.booking_seat_id = bs.id
                WHERE b.status = ?
                GROUP BY b.id, b.seat_count
                HAVING COUNT(t.id) <> b.seat_count
            ) AS violations
            SQL,
            [BookingStatus::Paid->value],
        );
    }

    private function countActiveSeatsForInactiveBookings(): int
    {
        return DB::table('booking_seats as bs')
            ->join('bookings as b', 'b.id', '=', 'bs.booking_id')
            ->where('bs.is_active', 1)
            ->whereIn('b.status', [BookingStatus::Expired->value, BookingStatus::Cancelled->value])
            ->count();
    }

    private function countPendingBookingsWithActiveSeatMismatch(): int
    {
        return $this->countSubqueryRows(
            <<<'SQL'
            SELECT COUNT(*) AS aggregate FROM (
                SELECT b.id
                FROM bookings b
                LEFT JOIN booking_seats bs ON bs.booking_id = b.id AND bs.is_active = 1
                WHERE b.status = ?
                GROUP BY b.id, b.seat_count
                HAVING COUNT(bs.id) <> b.seat_count
            ) AS violations
            SQL,
            [BookingStatus::PendingPayment->value],
        );
    }

    private function countPaidBookingsWithPaymentMismatch(): int
    {
        return $this->countSubqueryRows(
            <<<'SQL'
            SELECT COUNT(*) AS aggregate FROM (
                SELECT b.id
                FROM bookings b
                LEFT JOIN payment_attempts pa ON pa.booking_id = b.id AND pa.status = ?
                WHERE b.status = ?
                GROUP BY b.id, b.total_amount
                HAVING COUNT(pa.id) <> 1
                    OR COALESCE(SUM(CASE WHEN pa.amount = b.total_amount THEN 1 ELSE 0 END), 0) <> 1
            ) AS violations
            SQL,
            [PaymentStatus::Succeeded->value, BookingStatus::Paid->value],
        );
    }

    private function countUsedTicketsWithoutAcceptedValidation(): int
    {
        return DB::table('tickets as t')
            ->where('t.status', TicketStatus::Used->value)
            ->whereNotExists(function (Builder $query): void {
                $query->select(DB::raw('1'))
                    ->from('ticket_validations as tv')
                    ->whereColumn('tv.ticket_id', 't.id')
                    ->where('tv.outcome', TicketValidationOutcome::Accepted->value);
            })
            ->count();
    }

    /**
     * @param  list<string>  $bindings
     */
    private function countSubqueryRows(string $sql, array $bindings): int
    {
        $row = DB::selectOne($sql, $bindings);

        if (! is_object($row) || ! property_exists($row, 'aggregate') || ! is_numeric($row->aggregate)) {
            throw new RuntimeException('Integrity check query did not return a valid aggregate count.');
        }

        return (int) $row->aggregate;
    }
}
