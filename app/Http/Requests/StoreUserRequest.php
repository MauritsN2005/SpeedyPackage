<?php

/*
 * Hier staat de validatie voor het aanmaken van een account vanuit Beheer.
 */

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    /**
     * Deze actie is voor een beheerder.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    /**
     * Ik haal spaties rondom het e-mailadres weg en sla het in kleine letters op.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /**
     * Het e-mailadres mag maar één keer voorkomen. Een koerier moet ook een geldig rayon krijgen.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', Rule::unique(User::class, 'email')],
            'role' => ['required', Rule::in(array_keys(User::Roles))],
            'region_code' => ['exclude_unless:role,courier', 'required', 'exists:regions,code'],
        ];
    }
}
