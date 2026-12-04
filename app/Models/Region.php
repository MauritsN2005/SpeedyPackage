<?php

/*
 * Een rayon heeft een provinciecode, een naam en een vast sorteervak.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;
}
