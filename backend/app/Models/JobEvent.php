<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobEvent extends Model
{
    public const UPDATED_AT = null;   // sadece created_at tutulur
    protected $guarded = [];
}
