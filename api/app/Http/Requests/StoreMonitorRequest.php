<?php

namespace App\Http\Requests;

use App\Models\Monitor;
use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMonitorRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'max:2048', new SafeUrl],
            'css_selector' => ['nullable', 'string', 'max:255'],
            'interval_minutes' => ['required', 'integer', Rule::in(Monitor::ALLOWED_INTERVALS)],
            'webhook_url' => ['nullable', 'string', 'max:2048', new SafeUrl],
        ];
    }
}
