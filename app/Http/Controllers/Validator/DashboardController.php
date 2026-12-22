<?php

declare(strict_types=1);

namespace App\Http\Controllers\Validator;

use App\Actions\Ticket\ListValidatorHistory;
use App\Authorization\CinemaScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\TicketValidationResource;
use App\Models\TicketValidation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, ListValidatorHistory $listValidatorHistory): Response
    {
        /** @var User $user */
        $user = $request->user();
        $scope = CinemaScope::for($user);

        Gate::forUser($user)->authorize('viewAny', TicketValidation::class);

        $cinema = $listValidatorHistory->resolveCinema($scope);
        $recent = $listValidatorHistory->recentForDashboard($user, $scope, limit: 20);

        $lastResult = $request->session()->get('validator.last_result');

        return Inertia::render('validator/dashboard', [
            'cinema' => [
                'slug' => $cinema->slug,
                'name' => $cinema->name,
                'city' => $cinema->city,
            ],
            'last_result' => is_array($lastResult) ? $lastResult : null,
            'recent' => $recent
                ->map(static fn (TicketValidation $validation): array => TicketValidationResource::format($validation))
                ->values()
                ->all(),
        ]);
    }
}
