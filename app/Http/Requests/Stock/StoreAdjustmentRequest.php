<?php

namespace App\Http\Requests\Stock;

use App\Enums\AdjustmentMode;
use App\Enums\AdjustmentReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-stock');
    }

    /**
     * `qty` is the counted quantity in count mode, a signed change in delta mode.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'mode' => ['required', Rule::enum(AdjustmentMode::class)],
            'qty' => ['required', 'numeric', 'between:-9999999,9999999', Rule::when($this->input('mode') === AdjustmentMode::Count->value, ['gte:0'])],
            'reason' => ['required', Rule::enum(AdjustmentReason::class)],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Pick a reason.',
            'qty.required' => 'Enter a quantity.',
        ];
    }
}
