<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'tracking_code', 'sender_user_id', 'sender_name', 'sender_street', 'sender_house_number',
    'sender_postcode', 'sender_city', 'recipient_name', 'recipient_email', 'recipient_street',
    'recipient_house_number', 'recipient_postcode', 'recipient_city', 'region_code', 'created_at',
])]
class Parcel extends Model
{
    public const UPDATED_AT = null;

    public function getRouteKeyName(): string
    {
        return 'tracking_code';
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    /**
     * Vergrendel de afzender voor de duur van de verwerkingstransactie.
     */
    public function reloadForProcessing(): self
    {
        $this->sender()->lockForUpdate()->firstOrFail(['id']);

        return $this->newQuery()->findOrFail($this->getKey());
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parcel_recipients');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ParcelEvent::class);
    }

    public function lastEvent(): HasOne
    {
        return $this->hasOne(ParcelEvent::class)->ofMany('stage', 'max');
    }

    public function handoff(): HasOne
    {
        return $this->hasOne(ParcelEvent::class)->where('stage', 4);
    }

    public function displayCode(): string
    {
        return implode(' ', str_split($this->tracking_code, 4));
    }
}
