<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class HydroPlantingCycle extends Model
{
    use HasFactory;

    protected $table = 'hydro_planting_cycles';

    protected $fillable = [
        'cycle_code',
        'rack_id',
        'plant_type_id',
        'commodity_name',
        'variety',
        'planted_at',
        'initial_holes_count',
        'active_holes_count',
        'harvested_holes_count',
        'damaged_holes_count',
        'semai_days_snapshot',
        'growth_days_snapshot',
        'target_rack_days',
        'estimated_harvest_at',
        'estimated_yield_kg',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'planted_at' => 'date',
        'estimated_harvest_at' => 'date',
        'initial_holes_count' => 'integer',
        'active_holes_count' => 'integer',
        'harvested_holes_count' => 'integer',
        'damaged_holes_count' => 'integer',
        'semai_days_snapshot' => 'integer',
        'growth_days_snapshot' => 'integer',
        'target_rack_days' => 'integer',
        'estimated_yield_kg' => 'float',
    ];

    public function rack()
    {
        return $this->belongsTo(Rack::class, 'rack_id');
    }

    public function plantType()
    {
        return $this->belongsTo(PlantType::class, 'plant_type_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cycleHoles()
    {
        return $this->hasMany(HydroCycleHole::class, 'cycle_id');
    }

    public function holes()
    {
        return $this->belongsToMany(Hole::class, 'hydro_cycle_holes', 'cycle_id', 'hole_id')
                    ->withPivot(['status', 'harvested_at', 'damaged_at', 'damage_reason'])
                    ->withTimestamps();
    }

    public function harvestRecords()
    {
        return $this->hasMany(HydroHarvestRecord::class, 'cycle_id')->orderBy('harvest_date', 'asc');
    }

    /**
     * Umur tanaman saat ini dalam hari setelah tanam (HST).
     */
    public function getHstAttribute(): int
    {
        if (!$this->planted_at) return 0;
        $planted = Carbon::parse($this->planted_at);
        return $planted->isFuture() ? 0 : (int) $planted->diffInDays(now());
    }

    /**
     * Umur tanaman total sejak semai (HSS).
     */
    public function getHssAttribute(): int
    {
        return $this->hst + $this->semai_days_snapshot;
    }

    /**
     * Sisa hari menuju tanggal estimasi panen.
     */
    public function getDaysRemainingAttribute(): int
    {
        return max(0, $this->target_rack_days - $this->hst);
    }

    /**
     * Persentase progres masa tanam (0 - 100%).
     */
    public function getProgressPercentAttribute(): int
    {
        if ($this->target_rack_days <= 0) return 100;
        return min(100, (int) round(($this->hst / $this->target_rack_days) * 100));
    }

    /**
     * Apakah tanaman sudah mencapai target masa panen.
     */
    public function getIsReadyAttribute(): bool
    {
        return $this->hst >= $this->target_rack_days;
    }

    /**
     * Total bobot kg yang sudah dipanen dari siklus ini.
     */
    public function getTotalHarvestedWeightAttribute(): float
    {
        return (float) $this->harvestRecords()->sum('weight_kg');
    }

    /**
     * Scope untuk siklus yang masih aktif atau panen sebagian.
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['aktif', 'panen_sebagian']);
    }

    /**
     * Scope untuk tanaman yang sudah siap panen.
     */
    public function scopeReadyToHarvest($query)
    {
        return $query->active()->whereDate('estimated_harvest_at', '<=', now());
    }

    /**
     * Catat transaksi panen batch secara atomik dengan validasi integritas ketat.
     *
     * @param array $attributes ['harvest_date', 'holes_harvested', 'weight_kg', 'quality_grade', 'notes', 'recorded_by']
     * @param array $holeIds Array of hole_id fisik yang dipanen
     * @return HydroHarvestRecord
     * @throws \InvalidArgumentException Jika kuantitas atau lubang tidak valid/inkonsisten
     */
    public function recordHarvest(array $attributes, array $holeIds): HydroHarvestRecord
    {
        $holesCount = count($holeIds);
        $holesHarvested = isset($attributes['holes_harvested']) ? (int) $attributes['holes_harvested'] : $holesCount;

        // Validasi 1: Kuantitas harus positif
        if ($holesCount <= 0) {
            throw new \InvalidArgumentException("Jumlah lubang yang dipanen minimal 1 lubang.");
        }

        // Validasi 2: Integritas jumlah — holes_harvested harus persis sama dengan jumlah ID lubang
        if ($holesCount !== $holesHarvested) {
            throw new \InvalidArgumentException(
                "Inkonsistensi jumlah panen: parameter holes_harvested={$holesHarvested} tetapi daftar lubang fisik berjumlah {$holesCount}."
            );
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($attributes, $holeIds, $holesHarvested) {
            // Validasi 3: Verifikasi keberadaan dan status lubang pada batch ini (status='ditanam')
            $eligibleHoles = $this->cycleHoles()
                ->whereIn('hole_id', $holeIds)
                ->where('status', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($eligibleHoles->count() !== $holesHarvested) {
                $foundHoleIds = $eligibleHoles->pluck('hole_id')->toArray();
                $invalidHoleIds = array_values(array_diff($holeIds, $foundHoleIds));
                throw new \InvalidArgumentException(
                    "Terdapat " . count($invalidHoleIds) . " lubang yang tidak valid untuk dipanen pada batch ini (sudah dipanen, rusak, atau bukan milik batch {$this->cycle_code}). ID lubang: " . implode(', ', $invalidHoleIds)
                );
            }

            // 1. Buat record panen
            $record = $this->harvestRecords()->create(array_merge($attributes, [
                'rack_id'         => $this->rack_id,
                'holes_harvested' => $holesHarvested,
            ]));

            // 2. Kaitkan lubang fisik ke record dan update status menjadi 'panen'
            $this->cycleHoles()
                ->whereIn('hole_id', $holeIds)
                ->where('status', 'ditanam')
                ->update([
                    'status'            => 'panen',
                    'harvested_at'      => now(),
                    'harvest_record_id' => $record->id,
                    'updated_at'        => now(),
                ]);

            // 3. Perbarui counter agregat batch
            $this->active_holes_count = max(0, $this->active_holes_count - $holesHarvested);
            $this->harvested_holes_count += $holesHarvested;
            if ($this->active_holes_count === 0) {
                $this->status = 'selesai';
            } else {
                $this->status = 'panen_sebagian';
            }
            $this->save();

            return $record;
        });
    }

    /**
     * Rekonsiliasi counter agregat dari data detail hydro_cycle_holes.
     */
    public function reconcileCounts(): void
    {
        $counts = $this->cycleHoles()
            ->selectRaw("
                COUNT(*) as total,
                COUNT(CASE WHEN status = 'ditanam' THEN 1 END) as active,
                COUNT(CASE WHEN status = 'panen' THEN 1 END) as harvested,
                COUNT(CASE WHEN status = 'rusak' THEN 1 END) as damaged
            ")
            ->first();

        $this->active_holes_count    = (int) ($counts->active ?? 0);
        $this->harvested_holes_count = (int) ($counts->harvested ?? 0);
        $this->damaged_holes_count   = (int) ($counts->damaged ?? 0);

        if ($this->active_holes_count === 0 && ($this->harvested_holes_count + $this->damaged_holes_count) > 0) {
            $this->status = 'selesai';
        } elseif ($this->harvested_holes_count > 0 || $this->damaged_holes_count > 0) {
            $this->status = 'panen_sebagian';
        } else {
            $this->status = 'aktif';
        }
        $this->save();
    }
}
