<?php

/*
 * Dit is een account van het facturatiesysteem. Sanctum koppelt het API-token aan dit model.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'is_active'])]
class BillingClient extends Authenticatable
{
    use HasApiTokens;

    protected $attributes = ['is_active' => true];

    /**
     * Laravel behandelt de status van dit account als een aan-uitwaarde.
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
