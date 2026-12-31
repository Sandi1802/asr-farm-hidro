<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Rack;
use App\Models\Hole;
use App\Models\PlantType;
use App\Models\HydroPlantingCycle;
use App\Models\HydroCycleHole;
use App\Models\HydroHarvestRecord;
use App\Models\MaintenanceLog;
use Carbon\Carbon;

class HydroCycleApiController extends Controller
{
    /**
     * Ambil daftar seluruh siklus tanam pada sebuah rak (aktif dan riwayat).
     * GET /api/racks/{id}/cycles
     */
    public function index($rackId)
    {
        $rack = Rack::find($rackId);
        if (!$rack) {
            return response()->json(['success' => false, 'message' => 'Rak tidak ditemukan.'], 404);
        }

        $cycles = HydroPlantingCycle::where('rack_id', $rack->id)
            ->with(['plantType', 'creator:id,name'])
            ->withCount([
                'cycleHoles as holes_ditanam_count' => fn($q) => $q->where('status', 'ditanam'),
                'cycleHoles as holes_panen_count'   => fn($q) => $q->where('status', 'panen'),
                'cycleHoles as holes_rusak_count'   => fn($q) => $q->where('status', 'rusak'),
            ])
            ->orderBy('planted_at', 'desc')
            ->get();

        $activeCycles = [];
        $historyCycles = [];

        foreach ($cycles as $c) {
            $formatted = [
                'id'                   => $c->id,
                'cycle_code'           => $c->cycle_code,
                'commodity_name'       => $c->commodity_name,
                'variety'              => $c->variety,
                'plant_type_id'        => $c->plant_type_id,
                'planted_at'           => $c->planted_at ? $c->planted_at->format('Y-m-d') : null,
                'planted_at_formatted' => $c->planted_at ? $c->planted_at->translatedFormat('d F Y') : '-',
                'initial_holes_count'  => $c->initial_holes_count,
                'active_holes_count'   => $c->active_holes_count,
                'harvested_holes_count'=> $c->harvested_holes_count,
                'damaged_holes_count'  => $c->damaged_holes_count,
                'semai_days'           => $c->semai_days_snapshot,
                'growth_days'          => $c->growth_days_snapshot,
                'target_rack_days'     => $c->target_rack_days,
                'hst'                  => $c->hst,
                'hss'                  => $c->hss,
                'days_remaining'       => $c->days_remaining,
                'progress_percent'     => $c->progress_percent,
                'is_ready'             => $c->is_ready,
                'estimated_harvest_at' => $c->estimated_harvest_at ? $c->estimated_harvest_at->format('Y-m-d') : null,
                'estimated_harvest_formatted' => $c->estimated_harvest_at ? $c->estimated_harvest_at->translatedFormat('d M Y') : '-',
                'total_harvested_weight'=> $c->total_harvested_weight,
                'status'               => $c->status,
                'created_by'           => $c->creator->name ?? 'Sistem',
            ];

            if (in_array($c->status, ['aktif', 'panen_sebagian'])) {
                $activeCycles[] = $formatted;
            } else {
                $historyCycles[] = $formatted;
            }
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'rack_id'        => $rack->id,
                'rack_name'      => $rack->name,
                'active_cycles'  => $activeCycles,
                'history_cycles' => $historyCycles,
            ],
        ]);
    }

    /**
     * Ambil rincian lengkap dari satu siklus tanam tertentu.
     * GET /api/cycles/{id}
     */
    public function show($id)
    {
        $cycle = HydroPlantingCycle::with(['rack.greenhouse', 'plantType', 'creator:id,name', 'harvestRecords.recorder:id,name'])
            ->find($id);

        if (!$cycle) {
            return response()->json(['success' => false, 'message' => 'Siklus tanam tidak ditemukan.'], 404);
        }

        $holes = HydroCycleHole::where('cycle_id', $cycle->id)
            ->with('hole.row')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn($ch) => [
                'hole_id'           => $ch->hole_id,
                'hole_name'         => $ch->hole->name ?? "L-{$ch->hole_id}",
                'row_name'          => $ch->hole->row->name ?? '-',
                'status'            => $ch->status,
                'harvest_record_id' => $ch->harvest_record_id,
                'harvested_at'      => $ch->harvested_at ? $ch->harvested_at->format('Y-m-d H:i') : null,
                'damaged_at'        => $ch->damaged_at ? $ch->damaged_at->format('Y-m-d H:i') : null,
                'damage_reason'     => $ch->damage_reason,
            ]);

        $harvestHistory = $cycle->harvestRecords->map(fn($hr) => [
            'id'              => $hr->id,
            'harvest_date'    => $hr->harvest_date ? $hr->harvest_date->format('Y-m-d') : null,
            'harvest_date_fmt'=> $hr->harvest_date ? $hr->harvest_date->translatedFormat('d M Y') : '-',
            'holes_harvested' => $hr->holes_harvested,
            'weight_kg'       => (float) $hr->weight_kg,
            'quality_grade'   => $hr->quality_grade,
            'notes'           => $hr->notes,
            'recorded_by'     => $hr->recorder->name ?? 'Petugas',
            'is_consistent'   => $hr->is_holes_count_consistent,
        ]);

        return response()->json([
            'success' => true,
            'data'    => [
                'cycle' => [
                    'id'                   => $cycle->id,
                    'cycle_code'           => $cycle->cycle_code,
                    'rack_id'              => $cycle->rack_id,
                    'rack_name'            => $cycle->rack->name ?? '-',
                    'greenhouse_name'      => $cycle->rack->greenhouse->name ?? '-',
                    'commodity_name'       => $cycle->commodity_name,
                    'variety'              => $cycle->variety,
                    'planted_at'           => $cycle->planted_at ? $cycle->planted_at->format('Y-m-d') : null,
                    'planted_at_formatted' => $cycle->planted_at ? $cycle->planted_at->translatedFormat('d F Y') : '-',
                    'initial_holes_count'  => $cycle->initial_holes_count,
                    'active_holes_count'   => $cycle->active_holes_count,
                    'harvested_holes_count'=> $cycle->harvested_holes_count,
                    'damaged_holes_count'  => $cycle->damaged_holes_count,
                    'hst'                  => $cycle->hst,
                    'hss'                  => $cycle->hss,
                    'days_remaining'       => $cycle->days_remaining,
                    'progress_percent'     => $cycle->progress_percent,
                    'is_ready'             => $cycle->is_ready,
                    'target_rack_days'     => $cycle->target_rack_days,
                    'total_harvested_weight'=> $cycle->total_harvested_weight,
                    'status'               => $cycle->status,
                ],
                'holes'           => $holes,
                'harvest_records' => $harvestHistory,
            ],
        ]);
    }

    /**
     * Buka batch penanaman baru pada sebuah rak.
     * POST /api/racks/{id}/cycles/plant
     */
    public function plant(Request $request, $rackId)
    {
        $rack = Rack::find($rackId);
        if (!$rack) {
            return response()->json(['success' => false, 'message' => 'Rak tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'commodity_name' => 'required|string|max:100',
            'variety'        => 'nullable|string|max:100',
            'plant_type_id'  => 'nullable|exists:plant_types,id',
            'planted_at'     => 'nullable|date',
            'jumlah'         => 'nullable|integer|min:1',
            'hole_ids'       => 'nullable|array',
            'hole_ids.*'     => 'integer|exists:holes,id',
            'notes'          => 'nullable|string|max:500',
        ]);

        $plantedAt = !empty($validated['planted_at']) 
            ? Carbon::parse($validated['planted_at']) 
            : now();

        // Tentukan data agronomi dari PlantType jika ada
        $plantType = !empty($validated['plant_type_id']) 
            ? PlantType::find($validated['plant_type_id']) 
            : PlantType::where('name', $validated['commodity_name'])->first();

        $growthDays = $plantType ? ($plantType->growth_days ?: 35) : 35;
        $semaiDays  = $plantType ? ($plantType->semai_days ?: 10) : 10;
        $targetDays = max(1, $growthDays - $semaiDays);
        $estimatedHarvest = $plantedAt->copy()->addDays($targetDays);

        // Cari lubang yang akan dialokasikan
        $rackHoleIds = Hole::whereHas('row', fn($q) => $q->where('rack_id', $rack->id))->pluck('id')->toArray();

        // Cari lubang fisik yang sedang aktif ditanam di siklus mana pun (dilindungi partial unique index)
        $activeOccupiedHoleIds = HydroCycleHole::where('status', 'ditanam')
            ->whereIn('hole_id', $rackHoleIds)
            ->pluck('hole_id')
            ->toArray();

        $targetHoleIds = [];

        if (!empty($validated['hole_ids'])) {
            // Gunakan ID lubang spesifik yang dipilih user
            $targetHoleIds = $validated['hole_ids'];

            // Validasi: pastikan semua lubang milik rak ini
            $notInRack = array_diff($targetHoleIds, $rackHoleIds);
            if (!empty($notInRack)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Beberapa lubang bukan milik rak ini. ID: ' . implode(', ', $notInRack),
                ], 422);
            }

            // Validasi: pastikan tidak ada lubang yang sedang aktif ditanam
            $conflictHoles = array_intersect($targetHoleIds, $activeOccupiedHoleIds);
            if (!empty($conflictHoles)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Beberapa lubang sedang aktif digunakan oleh batch lain. ID: ' . implode(', ', $conflictHoles),
                ], 422);
            }
        } elseif (!empty($validated['jumlah'])) {
            // Alokasikan otomatis sebanyak N lubang yang kosong
            $availableHoleIds = array_values(array_diff($rackHoleIds, $activeOccupiedHoleIds));
            $jumlah = (int) $validated['jumlah'];

            if (count($availableHoleIds) < $jumlah) {
                return response()->json([
                    'success' => false,
                    'message' => "Sisa lubang kosong di rak hanya " . count($availableHoleIds) . " lubang, tidak mencukupi untuk permintaan {$jumlah} lubang.",
                ], 422);
            }

            $targetHoleIds = array_slice($availableHoleIds, 0, $jumlah);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Harap tentukan parameter "jumlah" atau daftar "hole_ids" untuk penanaman.',
            ], 422);
        }

        $cycleCount = count($targetHoleIds);
        $cycleCode = sprintf("CYC-R%d-%s-%s", $rack->id, strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $validated['commodity_name']), 0, 6)), date('ymd-His'));

        $cycle = DB::transaction(function () use ($rack, $validated, $plantType, $plantedAt, $targetDays, $growthDays, $semaiDays, $estimatedHarvest, $cycleCount, $cycleCode, $targetHoleIds) {
            // 1. Buat siklus tanam baru
            $cycle = HydroPlantingCycle::create([
                'cycle_code'            => $cycleCode,
                'rack_id'               => $rack->id,
                'plant_type_id'         => $plantType ? $plantType->id : null,
                'commodity_name'        => $validated['commodity_name'],
                'variety'               => $validated['variety'] ?? null,
                'planted_at'            => $plantedAt->toDateString(),
                'initial_holes_count'   => $cycleCount,
                'active_holes_count'    => $cycleCount,
                'harvested_holes_count' => 0,
                'damaged_holes_count'   => 0,
                'semai_days_snapshot'   => $semaiDays,
                'growth_days_snapshot'  => $growthDays,
                'target_rack_days'      => $targetDays,
                'estimated_harvest_at'  => $estimatedHarvest->toDateString(),
                'status'                => 'aktif',
                'notes'                 => $validated['notes'] ?? null,
                'created_by'            => auth()->id(),
            ]);

            // 2. Petakan lubang ke siklus via hydro_cycle_holes
            $now = now()->toDateTimeString();
            $rows = array_map(fn($hid) => [
                'cycle_id'          => $cycle->id,
                'hole_id'           => $hid,
                'status'            => 'ditanam',
                'harvest_record_id' => null,
                'created_at'        => $now,
                'updated_at'        => $now,
            ], $targetHoleIds);

            DB::table('hydro_cycle_holes')->insert($rows);

            // 3. Sinkronisasi tabel legacy holes untuk backward compatibility tampilan Flutter lama
            Hole::whereIn('id', $targetHoleIds)->update([
                'status'     => 'terisi',
                'plant_name' => $validated['commodity_name'],
                'planted_at' => $plantedAt,
            ]);

            // 4. Log ke maintenance_logs
            MaintenanceLog::create([
                'loggable_type' => 'App\Models\Rack',
                'loggable_id'   => $rack->id,
                'user_id'       => auth()->id() ?? 1,
                'action_type'   => 'penanaman',
                'notes'         => "Penanaman batch baru: {$validated['commodity_name']} ({$cycleCount} lubang)",
                'details'       => [
                    'cycle_id'       => $cycle->id,
                    'cycle_code'     => $cycleCode,
                    'commodity_name' => $validated['commodity_name'],
                    'jumlah'         => $cycleCount,
                    'planted_at'     => $plantedAt->toDateString(),
                ],
            ]);

            return $cycle;
        });

        return response()->json([
            'success' => true,
            'message' => "Batch penanaman {$cycle->commodity_name} sebanyak {$cycleCount} lubang berhasil dibuat.",
            'data'    => [
                'id'                   => $cycle->id,
                'cycle_code'           => $cycle->cycle_code,
                'commodity_name'       => $cycle->commodity_name,
                'planted_at'           => $cycle->planted_at->format('Y-m-d'),
                'initial_holes_count'  => $cycle->initial_holes_count,
                'target_rack_days'     => $cycle->target_rack_days,
                'estimated_harvest_at' => $cycle->estimated_harvest_at->format('Y-m-d'),
                'status'               => $cycle->status,
            ],
        ], 201);
    }

    /**
     * Catat panen bertahap pada siklus tanam dengan traceability presisi.
     * POST /api/cycles/{id}/harvest
     */
    public function harvest(Request $request, $id)
    {
        $cycle = HydroPlantingCycle::find($id);
        if (!$cycle) {
            return response()->json(['success' => false, 'message' => 'Siklus tanam tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'hole_ids'        => 'required|array|min:1',
            'hole_ids.*'      => 'integer|exists:holes,id',
            'weight_kg'       => 'required|numeric|min:0.01',
            'quality_grade'   => 'nullable|string|in:A,B,C',
            'harvest_date'    => 'nullable|date',
            'notes'           => 'nullable|string|max:500',
        ]);

        $harvestDate = !empty($validated['harvest_date']) 
            ? Carbon::parse($validated['harvest_date']) 
            : now();

        $holesHarvested = count($validated['hole_ids']);

        try {
            $record = DB::transaction(function () use ($cycle, $validated, $harvestDate, $holesHarvested) {
                // Eksekusi pemanenan atomik terenkapsulasi
                $record = $cycle->recordHarvest([
                    'harvest_date'    => $harvestDate->toDateString(),
                    'holes_harvested' => $holesHarvested,
                    'weight_kg'       => (float) $validated['weight_kg'],
                    'quality_grade'   => $validated['quality_grade'] ?? 'A',
                    'notes'           => $validated['notes'] ?? null,
                    'recorded_by'     => auth()->id(),
                ], $validated['hole_ids']);

                // Sinkronisasi tabel legacy holes (kosongkan lubang di tampilan mobile lama)
                Hole::whereIn('id', $validated['hole_ids'])->update([
                    'status'       => 'kosong',
                    'plant_name'   => null,
                    'harvested_at' => now(),
                ]);

                // Catat ke maintenance_logs
                MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id'   => $cycle->rack_id,
                    'user_id'       => auth()->id() ?? 1,
                    'action_type'   => 'panen',
                    'notes'         => "Panen {$cycle->commodity_name}: {$holesHarvested} lubang ({$validated['weight_kg']} kg)",
                    'details'       => [
                        'cycle_id'          => $cycle->id,
                        'harvest_record_id' => $record->id,
                        'plant_name'        => $cycle->commodity_name,
                        'jumlah'            => $holesHarvested,
                        'weight_kg'         => (float) $validated['weight_kg'],
                        'quality_grade'     => $validated['quality_grade'] ?? 'A',
                    ],
                ]);

                return $record;
            });

            $cycle->refresh();

            return response()->json([
                'success' => true,
                'message' => "Panen berhasil dicatat: {$holesHarvested} lubang dengan total bobot {$record->weight_kg} kg.",
                'data'    => [
                    'harvest_record_id'   => $record->id,
                    'cycle_id'            => $cycle->id,
                    'holes_harvested'     => $record->holes_harvested,
                    'weight_kg'           => (float) $record->weight_kg,
                    'quality_grade'       => $record->quality_grade,
                    'remaining_active'    => $cycle->active_holes_count,
                    'cycle_status'        => $cycle->status,
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mencatat panen: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Catat tanaman rusak pada siklus tanam.
     * POST /api/cycles/{id}/damage
     */
    public function damage(Request $request, $id)
    {
        $cycle = HydroPlantingCycle::find($id);
        if (!$cycle) {
            return response()->json(['success' => false, 'message' => 'Siklus tanam tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'hole_ids'       => 'required|array|min:1',
            'hole_ids.*'     => 'integer|exists:holes,id',
            'damage_reason'  => 'required|string|max:255',
        ]);

        $holeIds = $validated['hole_ids'];
        $count = count($holeIds);

        try {
            DB::transaction(function () use ($cycle, $holeIds, $validated, $count) {
                // Validasi keberadaan lubang aktif di siklus ini
                $eligibleCount = HydroCycleHole::where('cycle_id', $cycle->id)
                    ->whereIn('hole_id', $holeIds)
                    ->where('status', 'ditanam')
                    ->count();

                if ($eligibleCount !== $count) {
                    throw new \InvalidArgumentException("Beberapa lubang tidak berstatus aktif pada batch ini.");
                }

                // Tandai rusak di hydro_cycle_holes
                HydroCycleHole::where('cycle_id', $cycle->id)
                    ->whereIn('hole_id', $holeIds)
                    ->where('status', 'ditanam')
                    ->update([
                        'status'        => 'rusak',
                        'damaged_at'    => now(),
                        'damage_reason' => $validated['damage_reason'],
                        'updated_at'    => now(),
                    ]);

                // Sinkronisasi legacy holes
                Hole::whereIn('id', $holeIds)->update([
                    'status'     => 'rusak',
                    'plant_name' => null,
                ]);

                // Rekonsiliasi counter siklus
                $cycle->reconcileCounts();

                // Log maintenance
                MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id'   => $cycle->rack_id,
                    'user_id'       => auth()->id() ?? 1,
                    'action_type'   => 'rusak',
                    'notes'         => "Tanaman rusak pada batch {$cycle->commodity_name}: {$count} lubang. Penyebab: {$validated['damage_reason']}",
                    'details'       => [
                        'cycle_id'      => $cycle->id,
                        'jumlah'        => $count,
                        'damage_reason' => $validated['damage_reason'],
                    ],
                ]);
            });

            $cycle->refresh();

            return response()->json([
                'success' => true,
                'message' => "Kerusakan pada {$count} lubang berhasil dicatat.",
                'data'    => [
                    'cycle_id'         => $cycle->id,
                    'damaged_count'    => $count,
                    'remaining_active' => $cycle->active_holes_count,
                    'cycle_status'     => $cycle->status,
                ],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mencatat kerusakan: ' . $e->getMessage(),
            ], 500);
        }
    }
}
