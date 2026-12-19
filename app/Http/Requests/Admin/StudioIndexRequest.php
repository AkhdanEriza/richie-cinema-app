<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Http\Requests\ListQueryRequest;
use App\Rules\Slug;
use App\Support\InputNormalizer;
use Illuminate\Validation\Rule;

final class StudioIndexRequest extends ListQueryRequest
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
        return ['name', 'type', 'grid_rows'];
    }

    protected function defaultDirection(): string
    {
        return 'asc';
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $cinema = $this->user()?->role === UserRole::SuperAdmin
            ? InputNormalizer::validSlug($this->query('cinema'))
            : null;

        $rawType = $this->query('type');
        $candidateType = is_string($rawType) ? strtolower(trim($rawType)) : '';
        $type = StudioType::tryFrom($candidateType)?->value;

        $this->merge([
            'cinema' => $cinema,
            'type' => $type,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->listQueryRules(),
            'cinema' => ['nullable', 'string', new Slug],
            'type' => ['nullable', 'string', Rule::enum(StudioType::class)],
        ];
    }
}
