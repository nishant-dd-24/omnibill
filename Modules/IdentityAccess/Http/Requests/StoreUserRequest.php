<?php

declare(strict_types=1);

namespace Modules\IdentityAccess\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $roleRules = ['required', 'string', new Enum(Role::class)];

        // Only a super admin may grant super admin; otherwise a tenant admin
        // could create a platform-wide account.
        $actor = $this->user();
        if (! ($actor instanceof User && $actor->hasRole(Role::SUPER_ADMIN))) {
            $roleRules[] = Rule::notIn([Role::SUPER_ADMIN->value]);
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8'],
            'role' => $roleRules,
        ];
    }

    public function validatedRole(): Role
    {
        /** @var string $role */
        $role = $this->validated('role');

        return Role::from($role);
    }
}
