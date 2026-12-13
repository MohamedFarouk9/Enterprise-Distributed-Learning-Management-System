<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;

final class ListUsersRequest extends FormRequest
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
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'string', Rule::enum(UserStatus::class)],
            'role' => ['sometimes', 'string', Rule::enum(RoleSlug::class)],
            'search' => ['sometimes', 'string', 'max:120'],
        ];
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        return is_numeric($perPage) ? (int) $perPage : 20;
    }

    public function statusFilter(): ?UserStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? UserStatus::from($status) : null;
    }

    public function roleFilter(): ?RoleSlug
    {
        $role = $this->validated('role');

        return is_string($role) ? RoleSlug::from($role) : null;
    }

    public function searchTerm(): ?string
    {
        $search = $this->validated('search');

        return is_string($search) && trim($search) !== '' ? $search : null;
    }
}
