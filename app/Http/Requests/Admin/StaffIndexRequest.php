<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\ListQueryRequest;
use Illuminate\Validation\Rule;

final class StaffIndexRequest extends ListQueryRequest
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_STATUSES = ['all', 'active', 'locked', 'pending_invitation'];

    /**
     * @var list<string>
     */
    private const array ALLOWED_ROLES = [
        UserRole::SuperAdmin->value,
        UserRole::CinemaAdmin->value,
        UserRole::Validator->value,
    ];

    /**
     * @return non-empty-list<string>
     */
    protected function allowedSorts(): array
    {
        return ['created_at', 'name', 'email', 'role'];
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $rawRole = $this->query('role');
        $role = is_string($rawRole) && in_array(strtolower(trim($rawRole)), self::ALLOWED_ROLES, true)
            ? strtolower(trim($rawRole))
            : null;

        $rawCinema = $this->query('cinema');
        $cinemaCandidate = is_string($rawCinema) ? strtolower(trim($rawCinema)) : '';
        $cinema = $cinemaCandidate !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $cinemaCandidate) === 1 && strlen($cinemaCandidate) <= 160
            ? $cinemaCandidate
            : null;

        $rawStatus = $this->query('status');
        $statusCandidate = is_string($rawStatus) ? strtolower(trim($rawStatus)) : '';
        $status = in_array($statusCandidate, self::ALLOWED_STATUSES, true) ? $statusCandidate : 'all';

        $this->merge([
            'role' => $role,
            'cinema' => $cinema,
            'status' => $status,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->listQueryRules(),
            'role' => ['nullable', 'string', Rule::in(self::ALLOWED_ROLES)],
            'cinema' => ['nullable', 'string', 'max:160'],
            'status' => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ];
    }
}
