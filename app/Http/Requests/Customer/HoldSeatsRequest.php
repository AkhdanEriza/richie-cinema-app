<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Rules\SeatLabel;

final class HoldSeatsRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    protected function uppercaseFields(): array
    {
        return ['seats.*'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $maxSeats = (int) config('richie_cinema.max_seats_per_booking', 6);

        return [
            'seats' => ['required', 'array', 'min:1', 'max:'.$maxSeats],
            'seats.*' => ['required', 'string', new SeatLabel, 'distinct'],
        ];
    }
}
