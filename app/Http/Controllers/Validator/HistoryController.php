<?php

declare(strict_types=1);

namespace App\Http\Controllers\Validator;

use App\Actions\Ticket\ListValidatorHistory;
use App\Authorization\CinemaScope;
use App\Enums\TicketValidationOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Validator\ValidatorHistoryRequest;
use App\Http\Resources\TicketValidationResource;
use App\Models\TicketValidation;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class HistoryController extends Controller
{
    public function __invoke(ValidatorHistoryRequest $request, ListValidatorHistory $listValidatorHistory): Response
    {
        /** @var User $user */
        $user = $request->user();
        $scope = CinemaScope::for($user);

        Gate::forUser($user)->authorize('viewAny', TicketValidation::class);

        /** @var array{date: string|null, outcome: string|null, page: int} $validated */
        $validated = $request->validated();
        $outcome = $validated['outcome'] !== null
            ? TicketValidationOutcome::from($validated['outcome'])
            : null;

        $cinema = $listValidatorHistory->resolveCinema($scope);
        $paginator = $listValidatorHistory->paginateHistory(
            validator: $user,
            scope: $scope,
            dateWib: $validated['date'],
            outcome: $outcome,
            perPage: 20,
            page: $validated['page'],
        );

        return Inertia::render('validator/history', [
            'cinema' => [
                'slug' => $cinema->slug,
                'name' => $cinema->name,
                'city' => $cinema->city,
            ],
            'validations' => [
                'data' => collect($paginator->items())
                    ->map(static fn (TicketValidation $validation): array => TicketValidationResource::format($validation))
                    ->values()
                    ->all(),
                'meta' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
            'filters' => [
                'date' => $validated['date'],
                'outcome' => $validated['outcome'],
            ],
        ]);
    }
}
