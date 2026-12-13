<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SyncUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $roles = $this->input('roles');

        if (is_array($roles)) {
            $this->merge([
                'roles' => array_map(
                    static fn (mixed $role): mixed => is_string($role) ? strtolower(trim($role)) : $role,
                    $roles,
                ),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', 'exists:roles,slug'],
        ];
    }

    /**
     * @return list<string>
     */
    public function roleSlugs(): array
    {
        $roles = $this->validated('roles', []);

        if (! is_array($roles)) {
            return [];
        }

        return array_values(array_map(
            static fn (mixed $slug): string => is_scalar($slug) ? (string) $slug : '',
            $roles,
        ));
    }
}
