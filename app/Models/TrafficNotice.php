<?php

/*
 * Hiermee haal ik ingelezen NDW-meldingen en hun rayons uit de database.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TrafficNotice extends Model
{
    public $timestamps = false;

    /**
     * Laravel leest de tijden als datums en de opgeslagen wegpunten als lijsten.
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'source_updated_at' => 'datetime',
            'delay_minutes' => 'integer',
            'is_active' => 'boolean',
            'location_paths' => 'array',
        ];
    }

    /**
     * Een wegafsluiting kan in meer dan één provincie liggen. Daarom kan een melding meerdere rayons
     * hebben.
     */
    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class, 'traffic_notice_regions', 'notice_id', 'region_code');
    }
}
