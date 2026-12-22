<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Actions\Admin\GetSalesReport;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;
use App\Models\User;
use App\Rules\DateRangeLimit;
use App\Rules\DateWib;
use App\Rules\Slug;
use Illuminate\Validation\Rule;

final class SalesReportRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    protected function lowercaseFields(): array
    {
        return ['cinema', 'film', 'studio_type', 'view', 'sort', 'direction'];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return ['page', 'per_page'];
    }

    protected function afterPrepareNormalization(): void
    {
        $user = $this->user();
        $isSuperAdmin = $user instanceof User && $user->role === UserRole::SuperAdmin;

        $rawView = $this->input('view');
        $view = is_string($rawView) && in_array($rawView, GetSalesReport::VIEWS, true)
            ? $rawView
            : 'summary';

        if (! $isSuperAdmin && $view === 'cinemas') {
            $view = 'summary';
        }

        // Ignore any cinema query sent by cinema admins so server-side scope stays enforced.
        $cinema = $isSuperAdmin ? $this->input('cinema') : null;

        $todayWib = now()->toImmutable()->setTimezone('Asia/Jakarta')->startOfDay();
        $from = $this->input('from');
        $to = $this->input('to');

        if ($from === null && $to === null) {
            $to = $todayWib->format('Y-m-d');
            $from = $todayWib->subDays(29)->format('Y-m-d');
        } elseif ($from !== null && $to === null) {
            $to = $todayWib->format('Y-m-d');
        } elseif ($from === null && is_string($to)) {
            $parsedTo = DateWib::parse($to);
            if ($parsedTo !== null) {
                $from = $parsedTo->subDays(29)->format('Y-m-d');
            }
        }

        $rawPerPage = $this->input('per_page');
        $perPage = is_int($rawPerPage) && in_array($rawPerPage, [10, 20, 50], true)
            ? $rawPerPage
            : 20;

        $rawPage = $this->input('page');
        $page = is_int($rawPage) && $rawPage >= 1 ? min($rawPage, 10000) : 1;

        $allowedSorts = GetSalesReport::ALLOWED_SORTS[$view];
        $rawSort = $this->input('sort');
        $sort = is_string($rawSort) && in_array($rawSort, $allowedSorts, true)
            ? $rawSort
            : $allowedSorts[0];

        $rawDirection = $this->input('direction');
        $defaultDirection = in_array($view, ['films', 'cinemas'], true) ? 'desc' : 'asc';
        $direction = is_string($rawDirection) && in_array($rawDirection, ['asc', 'desc'], true)
            ? $rawDirection
            : $defaultDirection;

        $this->merge([
            'from' => $from,
            'to' => $to,
            'cinema' => $cinema,
            'film' => $this->input('film'),
            'studio_type' => $this->input('studio_type'),
            'view' => $view,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $user = $this->user();
        $isSuperAdmin = $user instanceof User && $user->role === UserRole::SuperAdmin;
        $rawFrom = $this->input('from');
        $fromString = is_string($rawFrom) ? $rawFrom : null;

        return [
            'from' => ['required', 'string', new DateWib],
            'to' => ['required', 'string', new DateWib, new DateRangeLimit($fromString)],
            'cinema' => $isSuperAdmin
                ? ['nullable', 'string', new Slug, 'exists:cinemas,slug']
                : ['nullable'],
            'film' => ['nullable', 'string', new Slug, 'exists:films,slug'],
            'studio_type' => ['nullable', 'string', Rule::enum(StudioType::class)],
            'view' => ['required', 'string', Rule::in(GetSalesReport::VIEWS)],
            'sort' => ['required', 'string', Rule::in(array_merge(...array_values(GetSalesReport::ALLOWED_SORTS)))],
            'direction' => ['required', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['required', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['required', 'integer', Rule::in([10, 20, 50])],
        ];
    }
}
