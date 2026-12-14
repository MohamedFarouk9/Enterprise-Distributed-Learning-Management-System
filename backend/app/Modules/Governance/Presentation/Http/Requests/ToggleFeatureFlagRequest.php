<?php

declare(strict_types=1);

namespace Modules\Governance\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ToggleFeatureFlagRequest extends FormRequest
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
            'is_enabled' => ['required', 'boolean'],
        ];
    }

    public function isEnabled(): bool
    {
        return $this->boolean('is_enabled');
    }
}
