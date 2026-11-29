<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Rack extends Model
{
    use HasFactory;

    protected $fillable = [
        'greenhouse_id', 'name', 'ppm_level', 'ph_level', 'suhu', 'ppm_ph_updated_at', 'status', 'last_drained_at',
        'catatan_lapangan', 'catatan_lapangan_updated_at'
    ];

    protected $casts = [
        'ppm_ph_updated_at' => 'datetime',
        'last_drained_at' => 'datetime',
        'catatan_lapangan_updated_at' => 'datetime',
        'suhu' => 'float',
    ];

    public function greenhouse()
    {
        return $this->belongsTo(Greenhouse::class);
    }

    public function rows()
    {
        return $this->hasMany(Row::class);
    }

    public function holes()
    {
        return $this->hasManyThrough(Hole::class, Row::class);
    }

    public function cycles()
    {
        return $this->hasMany(HydroPlantingCycle::class, 'rack_id');
    }

    public function activeCycles()
    {
        return $this->hasMany(HydroPlantingCycle::class, 'rack_id')->whereIn('status', ['aktif', 'panen_sebagian']);
    }

    public function measurements()
    {
        return $this->hasMany(RackMeasurement::class, 'rack_id')->orderBy('measured_at', 'desc');
    }

    public function latestMeasurement()
    {
        return $this->hasOne(RackMeasurement::class, 'rack_id')->latestOfMany('measured_at');
    }

    public function harvestRecords()
    {
        return $this->hasMany(HydroHarvestRecord::class, 'rack_id');
    }
}
