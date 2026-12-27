<?php

namespace App\Http\Requests\Authorization;

use App\Models\Lookups\AuthorizationAction;
use Illuminate\Foundation\Http\FormRequest;

class StoreAuthorizationRequest extends FormRequest
{
    /**
     * Only people who sell or handle sales ask for approvals; others must not get to try PINs here.
     */
    public function authorize(): bool
    {
        return $this->user()->can('use-pos') || $this->user()->can('view-own-sales');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'digits:4'],
            'action' => ['required', AuthorizationAction::rule()],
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
