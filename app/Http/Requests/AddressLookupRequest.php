<?php

/*
 * Deze request controleert invoer voordat ik een adres bij PDOK opzoek.
 */

namespace App\Http\Requests;

use App\Models\Parcel;
use App\Services\Pakketten\AddressLookup;
use Illuminate\Foundation\Http\FormRequest;

class AddressLookupRequest extends FormRequest
{
    /**
     * Ik maak hoofdletters van de postcode en haal de spaties weg voor de controle.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['postcode' => AddressLookup::postcode($this->string('postcode')->value())]);
    }

    /**
     * Alleen accounts die een pakket mogen aanmelden krijgen toegang tot deze zoekactie.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Parcel::class);
    }

    /**
     * Postcode en huisnummer moeten in een bruikbaar Nederlands adresformaat staan.
     */
    public function rules(): array
    {
        return [
            'postcode' => ['required', 'regex:/^[1-9][0-9]{3}[A-Z]{2}$/D'],
            'house_number' => ['required', 'string', 'regex:/^[1-9][0-9]{0,4}(?:[ -]?[A-Z0-9][A-Z0-9 -]{0,11})?$/iD'],
        ];
    }
}
