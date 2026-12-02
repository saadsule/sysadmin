<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vehicle extends Model
{
    protected $fillable = [
        'name',
        'vehicle_type',
        'model_name',
        'make_model',
        'color',
        'registration_number',
        'capacity',
        'seating_capacity',
        'status',
        'last_service_date',
        'next_service_date',
        'has_issue',
        'issue_notes',
    ];

    protected function casts(): array
    {
        return [
            'last_service_date' => 'date',
            'next_service_date' => 'date',
            'has_issue' => 'boolean',
        ];
    }

    public function getDisplayNameAttribute(): string
    {
        $rawName = $this->attributes['name'] ?? null;

        if (!empty($rawName)) {
            return (string) $rawName;
        }

        $parts = array_filter([
            $this->model_name,
            $this->vehicle_type,
        ]);

        if (!empty($parts)) {
            return implode(' — ', $parts);
        }

        return (string) ($this->registration_number ?? "Vehicle #{$this->id}");
    }
}