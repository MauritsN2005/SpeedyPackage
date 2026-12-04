<?php

/*
 * Deze tabel bewaart een extra rol bij een bestaand gebruikersaccount.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role', 'region_code'])]
class UserRoleGrant extends Model
{
    public $timestamps = false;

    /**
     * Een extra koeriersrol kan een eigen rayon hebben.
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code');
    }
}
