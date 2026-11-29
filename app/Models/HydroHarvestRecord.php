<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HydroHarvestRecord extends Model
{
    use HasFactory;

    protected $table = 'hydro_harvest_records';

    protected $fillable = [
        'cycle_id',
        'rack_id',
        'harvest_date',
        'holes_harvested',
        'weight_kg',
        'quality_grade',
        'notes',
        'recorded_by',
    ];

    protected $casts = [
        'harvest_date' => 'date',
        'holes_harvested' => 'integer',
        'weight_kg' => 'float',
    ];

    public function cycle()
    {
        return $this->belongsTo(HydroPlantingCycle::class, 'cycle_id');
    }

    public function rack()
    {
        return $this->belongsTo(Rack::class, 'rack_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Lubang-lubang fisik yang dipanen dalam transaksi ini.
     * R1: relasi balik dari hydro_cycle_holes.harvest_record_id
     */
    public function cycleHoles()
    {
        return $this->hasMany(HydroCycleHole::class, 'harvest_record_id');
    }

    /**
     * Lubang fisik (Hole) yang dipanen melalui pivot hydro_cycle_holes.
     */
    public function holes()
    {
        return $this->hasManyThrough(
            Hole::class,
            HydroCycleHole::class,
            'harvest_record_id', // FK pada HydroCycleHole
            'id',                // FK pada Hole
            'id',                // PK pada HydroHarvestRecord
            'hole_id'            // FK pada HydroCycleHole yang menuju Hole
        );
    }

    /**
     * Verifikasi konsistensi: jumlah baris cycleHoles == holes_harvested.
     */
    public function getIsHolesCountConsistentAttribute(): bool
    {
        return $this->cycleHoles()->count() === $this->holes_harvested;
    }
}
