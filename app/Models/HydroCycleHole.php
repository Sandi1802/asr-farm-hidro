<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HydroCycleHole extends Model
{
    use HasFactory;

    protected $table = 'hydro_cycle_holes';

    protected $fillable = [
        'cycle_id',
        'hole_id',
        'status',
        'harvested_at',
        'damaged_at',
        'damage_reason',
        'harvest_record_id', // R1: traceability lubang fisik per transaksi panen
    ];

    protected $casts = [
        'harvested_at'      => 'datetime',
        'damaged_at'        => 'datetime',
        'harvest_record_id' => 'integer',
    ];

    public function cycle()
    {
        return $this->belongsTo(HydroPlantingCycle::class, 'cycle_id');
    }

    public function hole()
    {
        return $this->belongsTo(Hole::class, 'hole_id');
    }

    /**
     * Transaksi panen yang mengambil lubang ini.
     * NULL berarti lubang dipanen secara individual (tanpa rekor batch).
     */
    public function harvestRecord()
    {
        return $this->belongsTo(HydroHarvestRecord::class, 'harvest_record_id');
    }
}
