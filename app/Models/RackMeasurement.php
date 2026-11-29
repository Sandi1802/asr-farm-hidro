<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RackMeasurement extends Model
{
    use HasFactory;

    protected $table = 'rack_measurements';

    protected $fillable = [
        'rack_id',
        'rack_name_snapshot',
        'ppm',
        'ph',
        'suhu',
        'measured_at',
        'recorded_at',
        'notes',
        'created_by',
        'edited_by',
        'edited_at',
    ];

    protected $casts = [
        'ppm' => 'float',
        'ph' => 'float',
        'suhu' => 'float',
        'measured_at' => 'datetime',
        'recorded_at' => 'datetime',
        'edited_at' => 'datetime',
    ];

    public function rack()
    {
        return $this->belongsTo(Rack::class, 'rack_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /**
     * Penilaian batas agronomi untuk PPM nutrisi.
     */
    public function getStatusPpmAttribute(): string
    {
        if ($this->ppm < 500) return 'rendah';
        if ($this->ppm > 1600) return 'tinggi';
        return 'ideal';
    }

    /**
     * Penilaian batas agronomi untuk pH larutan.
     */
    public function getStatusPhAttribute(): string
    {
        if ($this->ph < 5.5) return 'asam';
        if ($this->ph > 6.8) return 'basa';
        return 'ideal';
    }
}
