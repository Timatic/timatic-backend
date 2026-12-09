<?php

namespace App\Http\Requests;

use App\Queries\ActiveUsersPerMonth;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ActiveUserTotalsRequest extends FormRequest
{
    private const int MAX_MONTHS = 24;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'filter.from' => 'required|date_format:Y-m',
            'filter.to' => 'required|date_format:Y-m|after_or_equal:filter.from',
        ];
    }

    /**
     * Open months are counted live, so the range stays short enough to answer quickly.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = ActiveUsersPerMonth::firstDay($this->string('filter.from')->toString());
                $to = ActiveUsersPerMonth::firstDay($this->string('filter.to')->toString());

                if ($from->diffInMonths($to) > self::MAX_MONTHS) {
                    $validator->errors()->add('filter.to', 'The range covers at most '.self::MAX_MONTHS.' months.');
                }
            },
        ];
    }
}
