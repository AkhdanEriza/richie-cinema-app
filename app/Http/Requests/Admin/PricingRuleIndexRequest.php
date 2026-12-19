<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;
use App\Rules\Slug;
use App\Support\InputNormalizer;

final class PricingRuleIndexRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function afterPrepareNormalization(): void
    {
        $cinema = $this->user()?->role === UserRole::SuperAdmin
            ? InputNormalizer::validSlug($this->query('cinema'))
            : null;

        $this->merge([
            'cinema' => $cinema,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'cinema' => ['nullable', 'string', new Slug],
        ];
    }
}
