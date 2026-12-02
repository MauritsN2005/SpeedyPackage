<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TrafficNotice extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'source_updated_at' => 'datetime',
            'delay_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class, 'traffic_notice_regions', 'notice_id', 'region_code');
    }
}
