<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\ListQueryRequest;
use Illuminate\Validation\Rule;

final class CustomerIndexRequest extends ListQueryRequest
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_STATUSES = ['all', 'active', 'locked'];

    /**
     * @var list<string>
     */
    private const array ALLOWED_VERIFIED = ['all', 'verified', 'unverified'];

    /**
     * @return non-empty-list<string>
     */
    protected function allowedSorts(): array
    {
        return ['created_at', 'name', 'email', 'bookings_count'];
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $rawStatus = $this->query('status');
        $statusCandidate = is_string($rawStatus) ? strtolower(trim($rawStatus)) : '';
        $status = in_array($statusCandidate, self::ALLOWED_STATUSES, true) ? $statusCandidate : 'all';

        $rawVerified = $this->query('verified');
        $verifiedCandidate = is_string($rawVerified) ? strtolower(trim($rawVerified)) : '';
        $verified = in_array($verifiedCandidate, self::ALLOWED_VERIFIED, true) ? $verifiedCandidate : 'all';

        $this->merge([
            'status' => $status,
            'verified' => $verified,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->listQueryRules(),
            'status' => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
            'verified' => ['required', 'string', Rule::in(self::ALLOWED_VERIFIED)],
        ];
    }
}
