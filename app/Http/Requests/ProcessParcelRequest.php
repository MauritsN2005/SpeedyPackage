<?php

/*
 * Dit zijn de invoerregels voor het bevestigen van een pakketstap.
 */

namespace App\Http\Requests;

use App\Services\Pakketten\ParcelProcess;
use App\Services\Pakketten\ParcelStep;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessParcelRequest extends FormRequest
{
    /**
     * De gebruiker moet toegang hebben tot het pakket voordat het formulier verwerkt wordt.
     */
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('parcel'));
    }

    /**
     * De stap bepaalt welke velden nodig zijn. Bij aflevering kan er bijvoorbeeld een huisnummer van de
     * buren of een handtekening bijkomen.
     */
    public function rules(ParcelProcess $process): array
    {
        $step = ParcelStep::tryFrom($this->integer('step'));

        return [
            'step' => ['required', 'integer', 'between:'.ParcelStep::Packing->value.','.ParcelStep::Delivered->value],
            'scan' => [Rule::requiredIf($process->requiresScan($this->user(), $this->route('parcel'), $step)), 'nullable', 'string', 'max:1600'],
            'sorting_bin' => [Rule::requiredIf($step === ParcelStep::Sorted), 'nullable', 'string', 'max:40'],
            'courier_id' => [Rule::requiredIf(in_array($step, [ParcelStep::PickedUp, ParcelStep::OutForDelivery], true)), 'nullable', 'integer', 'min:1'],
            'outcome' => [
                Rule::requiredIf($step === ParcelStep::Delivered),
                Rule::prohibitedIf($step === ParcelStep::OnTheWayToRecipient),
                'nullable',
                Rule::in(['ontvanger', 'buren', 'andere_locatie']),
            ],
            'neighbour_house_number' => ['required_if:outcome,buren', 'nullable', 'string', 'regex:/^[0-9][a-z0-9 -]{0,19}$/iD'],
            'delivery_location' => ['exclude_unless:outcome,andere_locatie', 'required', 'string', 'max:160'],
            'signature' => [
                'exclude_unless:step,'.ParcelStep::Delivered->value, 'bail', 'nullable', 'string', 'max:65000',
                function (string $attribute, string $value, Closure $fail): void {
                    $prefix = 'data:image/png;base64,';
                    $image = str_starts_with($value, $prefix) ? base64_decode(substr($value, strlen($prefix)), true) : false;
                    $size = $image === false ? false : @getimagesizefromstring($image);
                    if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] > 600 || $size[1] > 200) {
                        $fail('Teken de handtekening opnieuw.');
                    }
                },
            ],
        ];
    }
}
