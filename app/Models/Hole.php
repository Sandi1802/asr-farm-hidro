<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Hole extends Model
{
    use HasFactory;

    protected $fillable = [
        'row_id', 'name', 'plant_name', 'status', 'planted_at', 'harvested_at'
    ];

    protected $casts = [
        'planted_at'   => 'datetime',
        'harvested_at' => 'datetime',
    ];

    public function row()
    {
        return $this->belongsTo(Row::class);
    }

    public function activities()
    {
        return $this->hasMany(Activity::class);
    }

    public function cycleHoles()
    {
        return $this->hasMany(HydroCycleHole::class, 'hole_id');
    }

    public function activeCycleHole()
    {
        return $this->hasOne(HydroCycleHole::class, 'hole_id')->where('status', 'ditanam');
    }

    public function currentCycle()
    {
        return $this->hasOneThrough(HydroPlantingCycle::class, HydroCycleHole::class, 'hole_id', 'id', 'id', 'cycle_id')
                    ->where('hydro_cycle_holes.status', 'ditanam');
    }

    public function allCycles()
    {
        return $this->belongsToMany(HydroPlantingCycle::class, 'hydro_cycle_holes', 'hole_id', 'cycle_id')
                    ->withPivot(['status', 'harvested_at', 'damaged_at', 'damage_reason'])
                    ->withTimestamps();
    }
}
