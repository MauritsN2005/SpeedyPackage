<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stage', 'actor_id', 'method', 'location_label', 'courier_id', 'created_at'])]
class ParcelEvent extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['stage' => 'integer'];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ParcelStatus::class, 'stage');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
