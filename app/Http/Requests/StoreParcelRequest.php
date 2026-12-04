<?php

/*
 * Hier controleer ik het formulier voordat de aanmeldservice een pakket maakt.
 */

namespace App\Http\Requests;

use App\Models\Parcel;
use App\Services\Pakketten\AddressLookup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParcelRequest extends FormRequest
{
    /**
     * Ik schrijf de postcodes van afzender en ontvanger eerst op dezelfde manier, zodat dezelfde
     * controle voor beide werkt.
     */
    protected function prepareForValidation(): void
    {
        foreach (['sender', 'recipient'] as $side) {
            $this->merge([$side.'_postcode' => AddressLookup::postcode($this->string($side.'_postcode')->value())]);
        }
    }

    /**
     * De policy bepaalt of deze gebruiker een pakket mag aanmelden.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Parcel::class);
    }

    /**
     * Ik controleer de gegevens van beide adressen, de bedrijfskeuze, de maten, het gewicht en het
     * pakkettype.
     */
    public function rules(): array
    {
        $rules = [
            'namens_klant' => ['sometimes', 'boolean'],
            'sender_email' => [Rule::requiredIf($this->user()->registersForCustomer($this->boolean('namens_klant'))), 'nullable', 'email', 'max:254'],
            'sender_company_choice' => ['nullable', 'string', Rule::in([...array_keys(config('speedypackage.sender_companies')), 'anders'])],
            'sender_company_other' => ['exclude_unless:sender_company_choice,anders', 'required', 'string', 'max:120'],
            'recipient_email' => ['required', 'email', 'max:254'],
            'weight_grams' => ['required', 'integer', 'min:1', 'max:1000000'],
            'parcel_type' => ['required', Rule::in(array_keys(config('speedypackage.parcel_types')))],
            'requires_signature' => ['sometimes', 'boolean'],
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
