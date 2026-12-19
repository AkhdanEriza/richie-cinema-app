<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Http\Resources\Admin\AdminCustomerResource;
use App\Models\Booking;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\Request;

final class ViewAdminCustomer
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{
     *     customer: array<string, mixed>,
     *     booking_summary: array{
     *         total: int,
     *         paid: int,
     *         pending_payment: int,
     *         expired: int,
     *         cancelled: int,
     *     },
     * }
     */
    public function handle(User $actor, User $customer, Request $request): array
    {
        $summaryRow = Booking::query()
            ->where('user_id', $customer->id)
            ->selectRaw(
                'COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_payment,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as expired,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled',
                [
                    BookingStatus::Paid->value,
                    BookingStatus::PendingPayment->value,
                    BookingStatus::Expired->value,
                    BookingStatus::Cancelled->value,
                ],
            )
            ->first();

        $attributes = $summaryRow?->getAttributes() ?? [];
        $summary = [
            'total' => (int) ($attributes['total'] ?? 0),
            'paid' => (int) ($attributes['paid'] ?? 0),
            'pending_payment' => (int) ($attributes['pending_payment'] ?? 0),
            'expired' => (int) ($attributes['expired'] ?? 0),
            'cancelled' => (int) ($attributes['cancelled'] ?? 0),
        ];

        $customer->setAttribute('bookings_count', $summary['total']);

        $this->auditLogger->log(
            category: AuditCategory::Data,
            event: 'data.customer_viewed',
            actor: $actor,
            subjectType: User::class,
            subjectId: $customer->id,
            request: $request,
            metadata: [
                'target_ulid' => $customer->ulid,
            ],
        );

        return [
            'customer' => (new AdminCustomerResource($customer))->resolve(),
            'booking_summary' => $summary,
        ];
    }
}
