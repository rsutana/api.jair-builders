<?php

namespace App\Http\Requests\TimeClock;

use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Times come as the store's local time without a zone, e.g. 2026-12-27T17:00.
 */
class CorrectTimeEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $entry = $this->route('entry');

        return $this->user()->can('manage-time-records')
            && $entry instanceof TimeEntry
            && $this->user()->canAccessStore((int) $entry->shift?->store_id);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'started_at' => ['required_without:ended_at', 'date_format:Y-m-d\TH:i'],
            'ended_at' => ['required_without:started_at', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'started_at.required_without' => 'Change the start or the end.',
            'ended_at.required_without' => 'Change the start or the end.',
            'reason.required' => 'Say why the time is changed.',
        ];
    }

    /**
     * @return array{started_at?: CarbonImmutable, ended_at?: CarbonImmutable}
     */
    public function times(): array
    {
        $times = [];

        foreach (['started_at', 'ended_at'] as $field) {
            if ($this->filled($field)) {
                $times[$field] = CarbonImmutable::parse((string) $this->validated($field));
            }
        }

        return $times;
    }
}
