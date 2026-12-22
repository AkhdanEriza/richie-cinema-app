<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\GetSalesReport;
use App\Authorization\CinemaScope;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SalesReportRequest;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ReportController extends Controller
{
    public function sales(
        SalesReportRequest $request,
        GetSalesReport $report,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        if ($actor->role !== UserRole::SuperAdmin) {
            $actor->loadMissing('cinemaStaff');
        }
        $scope = CinemaScope::for($actor);

        Gate::authorize('reports.view-sales', [$scope]);

        /** @var array{
         *     from: string,
         *     to: string,
         *     cinema: string|null,
         *     film: string|null,
         *     studio_type: string|null,
         *     view: string,
         *     sort: string,
         *     direction: string,
         *     page: int,
         *     per_page: int,
         * } $validated
         */
        $validated = $request->validated();

        return Inertia::render('admin/reports/sales', [
            ...$report->handle($scope, $validated),
            'admin' => $context->forUser($actor),
        ]);
    }
}
