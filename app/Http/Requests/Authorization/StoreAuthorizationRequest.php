<?php

namespace App\Http\Requests\Authorization;

use App\Enums\AuthorizationAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAuthorizationRequest extends FormRequest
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
        return [
            'pin' => ['required', 'digits:4'],
            'action' => ['required', Rule::enum(AuthorizationAction::class)],
            'reason' => ['required', 'string', 'max:120'],
            'context' => ['sometimes', 'array'],
            'context.product_id' => ['sometimes', 'integer', 'exists:products,id'],
            'context.sale_id' => ['sometimes', 'integer', 'exists:sales,id'],
            'context.discount_pct' => ['sometimes', 'numeric', 'between:0,100'],
            'context.qty' => ['sometimes', 'numeric', 'gt:0'],
            'context.amount' => ['sometimes', 'numeric', 'gte:0'],
            'amount' => ['nullable', 'numeric', 'gte:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Pick a reason first.',
            'pin.digits' => 'The PIN has 4 digits.',
        ];
    }
}
