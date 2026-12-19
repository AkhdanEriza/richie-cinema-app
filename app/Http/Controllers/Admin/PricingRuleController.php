<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\GetAdminPricingMatrix;
use App\Actions\Admin\UpdatePricingRules;
use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PricingRuleIndexRequest;
use App\Http\Requests\Admin\PricingRuleUpdateRequest;
use App\Models\Cinema;
use App\Models\PricingRule;
use App\Models\User;
use App\Support\AdminPageContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PricingRuleController extends Controller
{
    public function index(
        PricingRuleIndexRequest $request,
        GetAdminPricingMatrix $getMatrix,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', PricingRule::class);

        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{cinema?: string|null} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/pricing-rules/index', [
            ...$getMatrix->handle($scope, $validated['cinema'] ?? null),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        PricingRuleUpdateRequest $request,
        ScopedFinder $finder,
        UpdatePricingRules $updatePricing,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{cinema?: string, rules: list<array{studio_type: string, day_type: string, price: int}>, apply_to_upcoming_showtimes?: bool|null, updated_at?: string|null} $validated */
        $validated = $request->validated();

        $cinema = $scope->isAll()
            ? $finder->findBySlug(Cinema::class, $scope, $validated['cinema'] ?? '', 'id')
            : Cinema::query()->whereKey($scope->cinemaId())->firstOrFail();

        Gate::authorize('update', new PricingRule(['cinema_id' => $cinema->id]));

        $result = $updatePricing->handle($actor, $cinema, $validated, $request);

        $message = $result['updated_showtimes_count'] > 0
            ? __('messages.admin.pricing_rules_updated_with_showtimes', ['count' => $result['updated_showtimes_count']])
            : __('messages.admin.pricing_rules_updated');

        return to_route('admin.pricing-rules.index', $scope->isAll() ? ['cinema' => $cinema->slug] : [])
            ->with('flash.success', $message);
    }
}
