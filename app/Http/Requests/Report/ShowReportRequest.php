<?php

namespace App\Http\Requests\Report;

use App\Services\ReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowReportRequest extends FormRequest
{
    /**
     * Reports made of costs, margins or balances need `view-cost` as well.
     */
    public function authorize(): bool
    {
        $needsCost = ReportService::LIBRARY[(string) $this->route('report')]['needs_cost'] ?? false;

        return $this->user()->can('view-reports') && (! $needsCost || $this->user()->can('view-cost'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['report' => $this->route('report')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'report' => ['required', Rule::in(array_keys(ReportService::LIBRARY))],
            'period' => ['nullable', 'in:today,week,mtd,last-month,custom'],
            'from' => ['required_if:period,custom', 'nullable', 'date'],
            'to' => ['required_if:period,custom', 'nullable', 'date', 'after_or_equal:from'],
            'format' => ['nullable', 'in:json,csv'],
        ];
    }
}
