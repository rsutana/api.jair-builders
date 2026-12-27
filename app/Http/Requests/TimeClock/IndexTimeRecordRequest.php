<?php

namespace App\Http\Requests\TimeClock;

class IndexTimeRecordRequest extends IndexTimeEntryRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-time-records');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_missing' => ['nullable', 'boolean'],
        ];
    }

    public function employeeId(): ?int
    {
        $id = $this->validated('user_id');

        return $id === null ? null : (int) $id;
    }
}
