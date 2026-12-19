<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\DayType;
use App\Enums\StudioType;
use App\Enums\UserRole;
use App\Http\Requests\BaseFormRequest;
use App\Rules\Money;
use App\Rules\Slug;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class PricingRuleUpdateRequest extends BaseFormRequest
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
        return ['cinema', 'rules.*.studio_type', 'rules.*.day_type'];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return ['rules.*.price'];
    }

    /**
     * @return list<string>
     */
    protected function booleanFields(): array
    {
        return ['apply_to_upcoming_showtimes'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'rules' => ['required', 'array', 'min:1', 'max:6'],
            'rules.*.studio_type' => ['required', 'string', Rule::enum(StudioType::class)],
            'rules.*.day_type' => ['required', 'string', Rule::enum(DayType::class)],
            'rules.*.price' => ['required', new Money],
            'apply_to_upcoming_showtimes' => ['nullable', 'boolean'],
            'updated_at' => ['nullable', 'string', 'max:40'],
        ];

        if ($this->user()?->role === UserRole::SuperAdmin) {
            $rules['cinema'] = ['required', 'string', new Slug, Rule::exists('cinemas', 'slug')];
        }

        return $rules;
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('rules');
                if (! is_array($items)) {
                    return;
                }

                $seen = [];
                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $studioType = $item['studio_type'] ?? null;
                    $dayType = $item['day_type'] ?? null;

                    if (! is_string($studioType) || ! is_string($dayType)) {
                        continue;
                    }

                    $key = $studioType.'.'.$dayType;
                    if (isset($seen[$key])) {
                        $validator->errors()->add(
                            'rules',
                            __('validation.distinct', ['attribute' => __('validation.attributes.rules')]),
                        );

                        return;
                    }

                    $seen[$key] = true;
                }
            },
        ];
    }
}
