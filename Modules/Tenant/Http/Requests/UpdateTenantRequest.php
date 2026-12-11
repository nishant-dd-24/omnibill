<?php

declare(strict_types=1);

namespace Modules\Tenant\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Tenant\Domain\Services\TenantSlug;

class UpdateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'regex:'.TenantSlug::PATTERN, Rule::notIn(TenantSlug::RESERVED), Rule::unique('tenants', 'slug')->ignore($this->route('tenant'))],
        ];
    }
}
