<?php

namespace App\Http\Requests;

use App\Models\Parcel;
use App\Services\Pakketten\AddressLookup;
use Illuminate\Foundation\Http\FormRequest;

class AddressLookupRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['postcode' => AddressLookup::postcode($this->string('postcode')->value())]);
    }

    public function authorize(): bool
    {
        return $this->user()->can('create', Parcel::class);
    }

    public function rules(): array
    {
        return [
            'postcode' => ['required', 'regex:/^[1-9][0-9]{3}[A-Z]{2}$/D'],
            'house_number' => ['required', 'string', 'regex:/^[1-9][0-9]{0,4}(?:[ -]?[A-Z0-9][A-Z0-9 -]{0,11})?$/iD'],
        ];
    }
}
