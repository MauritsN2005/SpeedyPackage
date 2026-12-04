<?php

/*
 * Deze request controleert wijzigingen aan rollen en accounttoegang.
 */

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * Alleen de beheerder mag de gekozen gebruiker aanpassen.
     */
    public function authorize(): bool
    {
        return $this->user()->hasRole('admin');
    }

    /**
     * Ik controleer of de rol bestaat, of de status Ja of Nee is en of een koerier een geldig rayon
     * krijgt.
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_keys(User::Roles))],
            'region_code' => ['exclude_unless:role,courier', 'required', 'exists:regions,code'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
