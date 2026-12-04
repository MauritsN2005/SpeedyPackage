<?php

/*
 * Dit model koppelt een pakket aan de database, met het rayon, de afzender en de tijdlijn.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'tracking_code', 'sender_user_id', 'sender_name', 'sender_company', 'sender_street', 'sender_house_number',
    'sender_postcode', 'sender_city', 'recipient_name', 'recipient_email', 'recipient_street',
    'recipient_house_number', 'recipient_postcode', 'recipient_city', 'region_code', 'created_at',
])]
class Parcel extends Model
{
    public const UPDATED_AT = null;

    /**
     * In links gebruik ik de Track & Trace-code om een pakket op te zoeken.
     */
    public function getRouteKeyName(): string
    {
        return 'tracking_code';
    }

    /**
     * Het rayon geeft aan waar het pakket gesorteerd en bezorgd wordt.
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code');
    }

    /**
     * Via deze koppeling haal ik het oorspronkelijke account van de afzender op.
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    /**
     * Ik vergrendel de afzender en haal het pakket opnieuw op voordat ik de status aanpas. Zo werk ik
     * met de laatste stand.
     */
    public function reloadForProcessing(): self
    {
        $this->sender()->lockForUpdate()->firstOrFail(['id']);

        return $this->newQuery()->findOrFail($this->getKey());
    }

    /**
     * Hier haal ik de accounts op die als ontvanger aan dit pakket gekoppeld zijn.
     */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parcel_recipients');
    }

    /**
     * Dit zijn de opgeslagen hoofdstappen van een pakket, van aanmelding tot aflevering.
     */
    public function events(): HasMany
    {
        return $this->hasMany(ParcelEvent::class);
    }

    /**
     * De hoofdstap met het hoogste nummer geeft de laatste stand in de hoofdroute.
     */
    public function lastEvent(): HasOne
    {
        return $this->hasOne(ParcelEvent::class)->ofMany('stage', 'max');
    }

    /**
     * Bij de overdracht is opgeslagen welke koerier het pakket heeft meegekregen.
     */
    public function handoff(): HasOne
    {
        return $this->hasOne(ParcelEvent::class)->where('stage', 4);
    }

    /**
     * Ik deel de code op in groepjes zodat iemand hem makkelijker van het etiket kan overtikken.
     */
    public function displayCode(): string
    {
        return implode(' ', str_split($this->tracking_code, 4));
    }
}
