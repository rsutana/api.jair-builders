<?php

namespace App\Http\Requests\Lookup;

use App\Models\Lookups\Lookup;
use App\Services\LookupCatalog;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create (POST) or update (PATCH) a row of a lookup list. Extra columns come from the
 * lookup model's EXTRA_FIELDS.
 */
class SaveLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $class = app(LookupCatalog::class)->classFor((string) $this->route('list'));
        $creating = $this->isMethod('post');
        $presence = $creating ? 'required' : 'sometimes';

        $extra = [];

        foreach ($class::EXTRA_FIELDS as $field => $rules) {
            $extra[$field] = [$creating && ! in_array('nullable', $rules, true) && ! in_array('boolean', $rules, true) ? 'required' : 'sometimes', ...$rules];
        }

        return [
            'code' => $creating ? ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'] : ['prohibited'],
            'name' => [$presence, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^i-[a-z0-9]+-[a-z0-9-]+$/'],
            'tone' => ['sometimes', 'nullable', 'in:'.implode(',', Lookup::TONES)],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
            ...$extra,
        ];
    }
}
