<?php

/*
 * Dit model bevat de namen en codes van de vaste hoofdstappen in de database.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParcelStatus extends Model
{
    protected $primaryKey = 'stage';

    public $incrementing = false;

    public $timestamps = false;
}
