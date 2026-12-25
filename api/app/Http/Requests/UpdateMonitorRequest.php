<?php

namespace App\Http\Requests;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMonitorRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'url' => ['sometimes', 'required', 'string', 'max:2048', new SafeUrl],
            'css_selector' => ['sometimes', 'nullable', 'string', 'max:255'],
            'interval_minutes' => ['sometimes', 'required', 'integer', Rule::in(Monitor::ALLOWED_INTERVALS)],
            'webhook_url' => ['sometimes', 'nullable', 'string', 'max:2048', new SafeUrl],
            'status' => [
                'sometimes',
                'required',
                Rule::in([MonitorStatus::Active->value, MonitorStatus::Paused->value]),
            ],
        ];
    }
}
