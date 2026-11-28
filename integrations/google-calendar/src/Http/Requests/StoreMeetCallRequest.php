<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Http\Requests;

use App\Models\Event;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class StoreMeetCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $latestAcceptableTime = Carbon::now()->addMinutes(Event::CLOCK_SKEW_TOLERANCE_MINUTES)->toDateTimeString();

        return [
            'data.type' => ['required', 'in:events'],
            'data.attributes.meetingCode' => ['required', 'string', 'regex:/^[a-z]{3}-[a-z]{4}-[a-z]{3}$/'],
            // No length limit: the extension gives up on a call that keeps being refused, so a long title is cut, not refused.
            'data.attributes.title' => ['nullable', 'string'],
            'data.attributes.startedAt' => ['bail', 'required', 'date'],
            'data.attributes.endedAt' => [
                'bail',
                'required',
                'date',
                'after:data.attributes.startedAt',
                'before_or_equal:'.$latestAcceptableTime,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $startedAt = $this->input('data.attributes.startedAt');

                    if (! is_string($startedAt) || ! is_string($value)) {
                        return;
                    }

                    if (Carbon::parse($startedAt)->diffInHours(Carbon::parse($value)) > Event::MAX_DURATION_HOURS) {
                        $fail('A call may not span more than '.Event::MAX_DURATION_HOURS.' hours.');
                    }
                },
            ],
        ];
    }
}
