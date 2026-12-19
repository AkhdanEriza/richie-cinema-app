<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\GetAdminDashboard;
use App\Authorization\CinemaScope;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        GetAdminDashboard $dashboard,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        return Inertia::render('admin/dashboard', [
            ...$dashboard->handle($scope),
            'admin' => $context->forUser($actor),
        ]);
    }
}
