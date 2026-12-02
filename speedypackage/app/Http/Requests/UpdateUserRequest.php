<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole('admin');
    }

    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_keys(User::Roles))],
            'region_code' => ['exclude_unless:role,courier', 'required', 'exists:regions,code'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
