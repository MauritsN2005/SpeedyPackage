<?php

/*
 * Een event bewaart één hoofdstap uit de tijdlijn van een pakket.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stage', 'actor_id', 'method', 'location_label', 'courier_id', 'created_at'])]
class ParcelEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * Laravel leest het tijdstip als datum zodat ik het op het scherm kan opmaken.
     */
    protected function casts(): array
    {
        return ['stage' => 'integer'];
    }

    /**
     * De statuskoppeling geeft het leesbare label bij het stapnummer.
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(ParcelStatus::class, 'stage');
    }

    /**
     * Bij een overdracht kan ik via deze koppeling zien welke koerier is gekozen.
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
