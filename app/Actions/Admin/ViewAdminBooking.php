<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\AuditCategory;
use App\Http\Resources\Admin\AdminBookingResource;
use App\Models\Booking;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;

final class ViewAdminBooking
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{
     *     booking: array<string, mixed>,
     *     can_view_customer: bool,
     * }
     */
    public function handle(User $actor, CinemaScope $scope, Booking $booking, Request $request): array
    {
        $booking->load([
            'user:id,ulid,name,email',
            'cinema:id,slug,name,city',
            'showtime' => static function ($showtimeQuery): void {
                $showtimeQuery
                    ->withoutGlobalScope(SoftDeletingScope::class)
                    ->select(['id', 'ulid', 'cinema_id', 'studio_id', 'film_id', 'starts_at', 'ends_at', 'deleted_at'])
                    ->with([
                        'studio:id,ulid,name,type',
                        'film' => static function ($filmQuery): void {
                            $filmQuery
                                ->withoutGlobalScope(SoftDeletingScope::class)
                                ->select(['id', 'slug', 'title', 'age_rating', 'duration_minutes', 'deleted_at']);
                        },
                    ]);
            },
            'bookingSeats' => static function ($seatClaimQuery): void {
                $seatClaimQuery
                    ->select(['id', 'booking_id', 'seat_id'])
                    ->with([
                        'seat:id,row_label,number',
                        'ticket:id,ulid,booking_seat_id,status,used_at',
                    ]);
            },
            'paymentAttempts' => static function ($paymentQuery): void {
                $paymentQuery
                    ->select(['id', 'ulid', 'booking_id', 'method', 'status', 'amount', 'expires_at', 'completed_at', 'created_at'])
                    ->orderBy('created_at')
                    ->orderBy('id');
            },
        ]);

        $includeCustomerDetails = $scope->isAll();

        if ($includeCustomerDetails && $booking->user !== null) {
            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.customer_viewed',
                actor: $actor,
                subjectType: User::class,
                subjectId: $booking->user->id,
                request: $request,
                metadata: [
                    'target_ulid' => $booking->user->ulid,
                    'booking_ulid' => $booking->ulid,
                    'source' => 'admin.bookings.show',
                ],
            );
        }

        return [
            'booking' => (new AdminBookingResource($booking))
                ->withCustomerDetails($includeCustomerDetails)
                ->withDetails(true)
                ->resolve(),
            'can_view_customer' => $includeCustomerDetails && $booking->user !== null,
        ];
    }
}
