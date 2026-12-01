<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'device', 'heart_rate', 'spo2', 'steps', 'skin_temp',
    'resting_heart_rate', 'hrv', 'respiratory_rate', 'active_calories', 'distance_km',
    'latitude', 'longitude', 'accuracy', 'battery', 'recorded_at'])]
class DeviceReading extends Model
{
    protected $hidden = ['user_id', 'updated_at'];

    protected function casts(): array
    {
        return [
            'heart_rate' => 'integer',
            'spo2' => 'integer',
            'steps' => 'integer',
            'skin_temp' => 'float',
            'resting_heart_rate' => 'integer',
            'hrv' => 'integer',
            'respiratory_rate' => 'float',
            'active_calories' => 'integer',
            'distance_km' => 'float',
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy' => 'integer',
            'battery' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
