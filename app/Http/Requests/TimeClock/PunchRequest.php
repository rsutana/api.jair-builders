<?php

namespace App\Http\Requests\TimeClock;

use App\Models\Lookups\TimePunchType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class PunchRequest extends FormRequest
{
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
            'type' => ['required', 'string', TimePunchType::rule()],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'device_id' => ['nullable', 'string', 'max:40'],
            'device_model' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'max:60'],
            'device_time' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $location = 'Turn on location to use the time clock.';

        return [
            'latitude.required' => $location,
            'longitude.required' => $location,
            'accuracy_m.required' => $location,
        ];
    }

    /**
     * What is kept with the tap. IP address and browser come from the request itself, not from the page.
     *
     * @return array{ip_address: string|null, latitude: float, longitude: float, location_accuracy_m: int|null, device_id: string|null, device_model: string|null, platform: string|null, user_agent: string|null, device_time: CarbonImmutable|null}
     */
    public function details(): array
    {
        $deviceTime = $this->validated('device_time');

        return [
            'ip_address' => $this->ip(),
            'latitude' => (float) $this->validated('latitude'),
            'longitude' => (float) $this->validated('longitude'),
            'location_accuracy_m' => (int) round((float) $this->validated('accuracy_m')),
            'device_id' => $this->validated('device_id'),
            'device_model' => $this->validated('device_model'),
            'platform' => $this->validated('platform'),
            'user_agent' => $this->userAgent() === null ? null : Str::limit($this->userAgent(), 512, ''),
            'device_time' => $deviceTime === null ? null : CarbonImmutable::parse($deviceTime)->setTimezone((string) config('app.timezone')),
        ];
    }
}
