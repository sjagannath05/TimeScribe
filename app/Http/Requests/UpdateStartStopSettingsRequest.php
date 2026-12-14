<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\AutomaticTimerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStartStopSettingsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stopBreakAutomatic' => ['nullable', 'string'],
            'stopBreakAutomaticActivationTime' => ['nullable', 'integer', 'min:13', 'max:23'],
            'stopWorkTimeReset' => ['nullable', 'string'],
            'stopBreakTimeReset' => ['nullable', 'string'],
            'automaticTimer' => ['sometimes', 'boolean'],
            'automaticTimerIdleMinutes' => ['sometimes', 'integer', 'min:5', 'max:60'],
            'automaticTimerApps' => ['sometimes', 'array', 'max:500'],
            'automaticTimerApps.*' => ['required', Rule::in([AutomaticTimerService::START, AutomaticTimerService::RESUME])],
        ];
    }
}
