<?php

namespace App\Models\TenantScoped;

use Illuminate\Database\Eloquent\Model;

/**
 * Base model for everything stored inside a tenant's own database.
 */
abstract class TenantModel extends Model
{
    protected $connection = 'tenant';
}
