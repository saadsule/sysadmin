<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trip extends Model
{
    protected $fillable = [
        'requested_by',
        'vehicle_id',
        'driver_id',
        'purpose',
        'pickup_location',
        'drop_location',
        'departure_at',
        'return_at',
        'status',
        'notes',
    ];

    protected $casts = [
        'departure_at' => 'datetime',
        'return_at' => 'datetime',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}