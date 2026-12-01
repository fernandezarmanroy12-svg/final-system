<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequest extends Model
{
    protected $table = 'service_requests';

    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public $timestamps = false;
}
