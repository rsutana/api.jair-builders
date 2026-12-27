<?php

namespace App\Http\Requests\TimeClock;

use App\Data\TimePeriod;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employee's own time report; IndexTimeRecordRequest widens it for the back office.
 */
class IndexTimeEntryRequest extends FormRequest
{
    private const MAX_DAYS = 366;

    public function authorize(): bool
    {
        return $this->user()->can('use-time-clock');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(TimePeriod::NAMES)],
            'from' => ['bail', 'nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'to' => ['bail', 'nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from', function (string $attribute, mixed $value, Closure $fail): void {
                $from = $this->input('from');

                if (is_string($from) && strtotime($from) !== false && CarbonImmutable::parse($from)->diffInDays((string) $value) > self::MAX_DAYS) {
                    $fail('Pick a year or less.');
                }
            }],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function period(): TimePeriod
    {
        return TimePeriod::named((string) ($this->validated('period') ?? 'last_7_days'), $this->validated('from'), $this->validated('to'));
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }
}
