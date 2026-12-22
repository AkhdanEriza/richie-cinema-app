<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ExportSalesReport;
use App\Authorization\CinemaScope;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SalesReportRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportExportController extends Controller
{
    public function __invoke(
        SalesReportRequest $request,
        ExportSalesReport $export,
    ): StreamedResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        if ($actor->role !== UserRole::SuperAdmin) {
            $actor->loadMissing('cinemaStaff');
        }
        $scope = CinemaScope::for($actor);

        Gate::authorize('reports.export-sales', [$scope]);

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

        return $export->handle($actor, $scope, $validated, $request);
    }
}
