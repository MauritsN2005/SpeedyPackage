<?php

namespace App\Http\Requests;

use App\Models\Parcel;
use App\Services\Pakketten\AddressLookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParcelRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['sender', 'recipient'] as $side) {
            $this->merge([$side.'_postcode' => AddressLookup::postcode($this->string($side.'_postcode')->value())]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()->can('create', Parcel::class);
    }

    public function rules(): array
    {
        $rules = [
            'namens_klant' => ['sometimes', 'boolean'],
            'sender_email' => [Rule::requiredIf($this->user()->registersForCustomer($this->boolean('namens_klant'))), 'nullable', 'email', 'max:254'],
            'recipient_email' => ['required', 'email', 'max:254'],
            'weight_grams' => ['required', 'integer', 'min:1', 'max:1000000'],
            'parcel_type' => ['required', Rule::in(array_keys(config('speedypackage.parcel_types')))],
        ];

        foreach (['length_cm', 'width_cm', 'height_cm'] as $dimension) {
            $rules[$dimension] = ['required', 'numeric', 'decimal:0,1', 'min:0.1', 'max:1000'];
        }
        foreach (['sender', 'recipient'] as $side) {
            $rules[$side.'_name'] = ['required', 'string', 'max:120'];
            $rules[$side.'_postcode'] = ['required', 'regex:/^[1-9][0-9]{3}[A-Z]{2}$/D'];
            $rules[$side.'_house_number'] = ['required', 'string', 'regex:/^[1-9][0-9]{0,4}(?:[ -]?[A-Z0-9][A-Z0-9 -]{0,11})?$/iD'];
            $rules[$side.'_address'] = ['required', 'string', 'max:4000'];
        }

        return $rules;
    }
}
