<?php

namespace App\Http\Requests\HeldSale;

use App\Http\Requests\Pos\CartRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreHeldSaleRequest extends FormRequest
{
    use CartRules;

    public function authorize(): bool
    {
        return $this->user()->can('use-pos');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->cartRules();
    }
}
