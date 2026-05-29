<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Placeholder for Laravel auth config only.
 * LibrarySys does not use local accounts — identity comes from DEORIS portal SSO.
 */
class PortalAccount extends Authenticatable
{
    protected $table = 'sessions';
}
