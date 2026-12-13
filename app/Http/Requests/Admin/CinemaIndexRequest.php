<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\ListQueryRequest;

final class CinemaIndexRequest extends ListQueryRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return non-empty-list<string>
     */
    protected function allowedSorts(): array
    {
        return ['name', 'city'];
    }

    protected function defaultDirection(): string
    {
        return 'asc';
    }
}
