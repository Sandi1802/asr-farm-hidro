<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaprikaFertilization extends Model
{
    use HasFactory;

    protected $fillable = [
        'paprika_greenhouse_id',
        'paprika_gh_id',
        'paprika_baris_id',
        'fertilizer_name',
        'dose',
        'date',
        'worker_name'
    ];

    protected $casts = [
        'date' => 'date'
    ];

    public function greenhouse()
    {
        return $this->belongsTo(PaprikaGreenhouse::class, 'paprika_greenhouse_id');
    }

    public function gh()
    {
        return $this->belongsTo(PaprikaGh::class, 'paprika_gh_id');
    }

    public function baris()
    {
        return $this->belongsTo(PaprikaBaris::class, 'paprika_baris_id');
    }
}
