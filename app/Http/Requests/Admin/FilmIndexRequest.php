<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\ListQueryRequest;
use Illuminate\Validation\Rule;

final class FilmIndexRequest extends ListQueryRequest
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
        return ['release_date', 'title', 'duration_minutes'];
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $isTrashedRequest = $this->query('scope') === 'trashed'
            && $this->user()?->role === UserRole::SuperAdmin;

        $this->merge(['scope' => $isTrashedRequest ? 'trashed' : 'active']);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->listQueryRules(),
            'scope' => ['required', 'string', Rule::in(['active', 'trashed'])],
        ];
    }
}
