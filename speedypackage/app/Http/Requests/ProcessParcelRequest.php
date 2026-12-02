<?php

namespace App\Http\Requests;

use App\Services\Pakketten\ParcelProcess;
use App\Services\Pakketten\ParcelStep;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('parcel'));
    }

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
                Rule::in(['ontvanger', 'buren']),
            ],
            'neighbour_house_number' => ['required_if:outcome,buren', 'nullable', 'string', 'regex:/^[0-9][a-z0-9 -]{0,19}$/iD'],
        ];
    }
}
