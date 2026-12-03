<?php

namespace App\Http\Requests\Report;

use App\Services\ReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view-reports');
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
