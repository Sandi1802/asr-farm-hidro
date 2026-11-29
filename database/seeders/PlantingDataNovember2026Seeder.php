<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PlantingDataNovember2026Seeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $now = Carbon::now();
        $this->command->info("=== SEED PLANTING DATA — ASR FARM (November 2026) ===");
        $this->command->info("Waktu eksekusi: {$now}");

        DB::beginTransaction();

        try {
            // ================================================================
            // STEP 1: Update Nama Greenhouse
            // ================================================================
            $this->command->info("\n--- STEP 1: Update Nama Greenhouse ---");
            
            $ghMap = [
                1 => ['name' => 'GH Merapi',   'description' => 'GH Merapi (Hidroponik) - 21 Rak'],
                2 => ['name' => 'GH Ciremai',  'description' => 'GH Ciremai (Hidroponik) - 10 Rak'],
                3 => ['name' => 'GH Merbabu',  'description' => 'GH Merbabu (Hidroponik) - 10 Rak'],
                4 => ['name' => 'GH Lawu',     'description' => 'GH Lawu (Hidroponik) - 10 Rak'],
            ];
            
            foreach ($ghMap as $id => $data) {
                DB::table('greenhouses')
                    ->where('id', $id)
                    ->update([
                        'name'        => $data['name'],
                        'description' => $data['description'],
                        'updated_at'  => $now,
                    ]);
                $this->command->line("  GH ID {$id} -> {$data['name']} [OK]");
            }

            // ================================================================
            // STEP 2: Upsert Plant Types
            // ================================================================
            $this->command->info("\n--- STEP 2: Upsert Plant Types ---");
            
            $plantTypes = [
                ['Pakcoy & Baby Pakcoy', 40, 10, 10, 10, 10, 'Pakcoy & Baby Pakcoy Hidroponik'],
                ['Baby Pakcoy',          30, 10,  5, 10,  5, 'Baby Pakcoy Hidroponik'],
                ['Pakcoy',               35, 10,  5, 10, 10, 'Pakcoy Hidroponik'],
                ['Caisim',               35, 10,  5, 10, 10, 'Caisim Hidroponik'],
                ['Selada Hidroponik',    45, 10, 10, 15, 10, 'Selada Hidroponik'],
            ];
            
            foreach ($plantTypes as $pt) {
                $existing = DB::table('plant_types')->where('name', $pt[0])->first();
                if ($existing) {
                    DB::table('plant_types')->where('id', $existing->id)->update([
                        'growth_days' => $pt[1],
                        'semai_days'  => $pt[2],
                        'tanam_days'  => $pt[3],
                        'remaja_days' => $pt[4],
                        'dewasa_days' => $pt[5],
                        'description' => $pt[6],
                        'updated_at'  => $now,
                    ]);
                    $this->command->line("  UPDATED: {$pt[0]} (growth={$pt[1]}d) [OK]");
                } else {
                    DB::table('plant_types')->insert([
                        'name'        => $pt[0],
                        'growth_days' => $pt[1],
                        'semai_days'  => $pt[2],
                        'tanam_days'  => $pt[3],
                        'remaja_days' => $pt[4],
                        'dewasa_days' => $pt[5],
                        'description' => $pt[6],
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);
                    $this->command->line("  INSERTED: {$pt[0]} (growth={$pt[1]}d) [OK]");
                }
            }

            // ================================================================
            // STEP 3: Seed Planting Data per Rack
            // ================================================================
            $this->command->info("\n--- STEP 3: Seed Planting Data per Rack ---");
            
            $plantingData = [
                // ===== GH MERBABU (GH ID 3, Rack IDs 32-41) =====
                [32, 'Pakcoy',             '2026-11-09', 408],
                [33, 'Pakcoy',             '2026-11-09', 408],
                [34, 'Pakcoy',             '2026-11-11', 408],
                [35, 'Selada Hidroponik',  '2026-11-02', 408],
                [36, 'Selada Hidroponik',  '2026-11-02', 408],
                [37, 'Pakcoy',             '2026-11-13', 408],
                [38, 'Selada Hidroponik',  '2026-11-14', 408],
                [39, 'Pakcoy',             '2026-11-19', 408],
                [40, null,                 '2026-11-20', 0],   // Rak 9 Kosong
                [41, 'Selada Hidroponik',  '2026-11-18', 408],
                
                // ===== GH LAWU (GH ID 4, Rack IDs 42-51) =====
                [42, 'Selada Hidroponik',  '2026-11-01', 200], // Rak 1 parsial 200
                [43, 'Caisim',             '2026-11-03', 408],
                [44, 'Selada Hidroponik',  '2026-10-06', 408],
                [45, 'Caisim',             '2026-11-12', 408],
                [46, 'Caisim',             '2026-11-10', 408],
                [47, null,                 null,         0],   // Rak 6 Kosong / Rusak
                [48, 'Selada Hidroponik',  '2026-11-10', 408],
                [49, 'Selada Hidroponik',  '2026-11-08', 408],
                [50, 'Selada Hidroponik',  '2026-10-31', 408],
                [51, 'Selada Hidroponik',  '2026-10-31', 408],
                
                // ===== GH MERAPI (GH ID 1, Rack IDs 1-21) =====
                [1,  'Pakcoy & Baby Pakcoy', '2026-11-02', 500], // Rak 1 (500 lubang)
                [2,  'Selada Hidroponik',    '2026-11-20', 350],
                [3,  'Pakcoy & Baby Pakcoy', '2026-11-03', 350],
                [4,  'Pakcoy & Baby Pakcoy', '2026-10-31', 350],
                [5,  'Pakcoy & Baby Pakcoy', '2026-10-15', 350],
                [6,  'Pakcoy & Baby Pakcoy', '2026-10-29', 350],
                [7,  'Pakcoy & Baby Pakcoy', '2026-10-29', 350],
                [8,  'Pakcoy & Baby Pakcoy', '2026-11-02', 350],
                [9,  'Pakcoy & Baby Pakcoy', '2026-10-31', 350],
                [10, 'Pakcoy & Baby Pakcoy', '2026-10-30', 350],
                [11, 'Pakcoy & Baby Pakcoy', '2026-11-06', 350],
                [12, 'Pakcoy & Baby Pakcoy', '2026-11-06', 350],
                [13, 'Selada Hidroponik',    '2026-10-16', 180], // Rak 13 parsial 180
                [14, 'Selada Hidroponik',    '2026-10-21', 180], // Rak 14 parsial 180
                [15, 'Pakcoy & Baby Pakcoy', '2026-11-09', 180], // Rak 15 parsial 180
                [16, 'Selada Hidroponik',    '2026-11-22', 180], // Rak 16 parsial 180
                [17, 'Pakcoy & Baby Pakcoy', '2026-11-04', 350],
                [18, 'Pakcoy & Baby Pakcoy', '2026-11-06', 350],
                [19, 'Pakcoy & Baby Pakcoy', '2026-10-31', 350],
                [20, 'Pakcoy & Baby Pakcoy', '2026-10-31', 350],
                [21, null,                   '2026-10-24', 0],   // Rak 21 Kosong (Semai)
                
                // ===== GH CIREMAI (GH ID 2, Rack IDs 22-31) =====
                [22, 'Selada Hidroponik',    '2026-11-20', 350],
                [23, null,                   null,         0],   // Rak 2 Kosong
                [24, 'Selada Hidroponik',    '2026-11-20', 350],
                [25, 'Pakcoy & Baby Pakcoy', '2026-11-16', 350],
                [26, 'Pakcoy & Baby Pakcoy', '2026-11-17', 350],
                [27, 'Pakcoy & Baby Pakcoy', '2026-11-16', 350],
                [28, 'Pakcoy & Baby Pakcoy', '2026-11-19', 350],
                [29, 'Pakcoy & Baby Pakcoy', '2026-11-23', 350],
                [30, 'Pakcoy & Baby Pakcoy', '2026-11-21', 350],
                [31, 'Pakcoy & Baby Pakcoy', '2026-11-23', 350],
            ];
            
            $totalUpdated = 0;
            $totalSkipped = 0;
            
            foreach ($plantingData as $row) {
                [$rackId, $plantName, $tglTanam, $realisasi] = $row;
                
                $rack = DB::table('racks')->where('id', $rackId)->first();
                if (!$rack) {
                    $this->command->warn("  [SKIP] Rack ID {$rackId} tidak ditemukan.");
                    continue;
                }
                
                $holeIds = DB::table('holes')
                    ->join('rows', 'rows.id', '=', 'holes.row_id')
                    ->where('rows.rack_id', $rackId)
                    ->orderBy('holes.id')
                    ->pluck('holes.id')
                    ->toArray();
                
                $totalHoles = count($holeIds);
                
                if ($realisasi == 0 || $plantName === null) {
                    DB::table('holes')
                        ->whereIn('id', $holeIds)
                        ->update([
                            'plant_name' => null,
                            'status'     => 'kosong',
                            'planted_at' => null,
                            'updated_at' => $now,
                        ]);
                    $this->command->line("  Rack[{$rackId}] {$rack->name} (GH {$rack->greenhouse_id}): KOSONG ({$totalHoles} lubang)");
                    $totalSkipped++;
                    continue;
                }
                
                $plantedAt = Carbon::parse($tglTanam);
                $holesToPlant = array_slice($holeIds, 0, $realisasi);
                $holesRemaining = array_slice($holeIds, $realisasi);
                
                if (!empty($holesToPlant)) {
                    DB::table('holes')
                        ->whereIn('id', $holesToPlant)
                        ->update([
                            'plant_name' => $plantName,
                            'status'     => 'ditanam',
                            'planted_at' => $plantedAt,
                            'updated_at' => $now,
                        ]);
                }
                
                if (!empty($holesRemaining)) {
                    DB::table('holes')
                        ->whereIn('id', $holesRemaining)
                        ->update([
                            'plant_name' => null,
                            'status'     => 'kosong',
                            'planted_at' => null,
                            'updated_at' => $now,
                        ]);
                }
                
                $usia = $plantedAt->diffInDays($now);
                $this->command->line("  Rack[{$rackId}] {$rack->name}: {$plantName} | tanam={$tglTanam} | {$realisasi}/{$totalHoles} lubang | usia={$usia}d [OK]");
                $totalUpdated++;
            }

            // ================================================================
            // STEP 4: Create Hydro Planting Cycles
            // ================================================================
            $this->command->info("\n--- STEP 4: Create Hydro Planting Cycles ---");
            
            // Bersihkan cycle lama untuk idempotensi
            $existingCycles = DB::table('hydro_planting_cycles')->count();
            if ($existingCycles > 0) {
                DB::table('hydro_cycle_holes')->delete();
                DB::table('hydro_planting_cycles')->delete();
                $this->command->line("  Dibersihkan {$existingCycles} cycle lama.");
            }
            
            $plantTypeMap = [];
            $allPts = DB::table('plant_types')->get();
            foreach ($allPts as $pt) {
                $plantTypeMap[$pt->name] = $pt;
            }
            
            $cyclesCreated = 0;
            
            foreach ($plantingData as $row) {
                [$rackId, $plantName, $tglTanam, $realisasi] = $row;
                if ($realisasi == 0 || $plantName === null) continue;
                
                $plantedAt = Carbon::parse($tglTanam);
                $plantType = $plantTypeMap[$plantName] ?? null;
                $plantTypeId = $plantType ? $plantType->id : null;
                $growthDays = $plantType ? $plantType->growth_days : 35;
                $semaiDays = $plantType ? $plantType->semai_days : 10;
                
                $estimatedHarvestAt = $plantedAt->copy()->addDays($growthDays);
                
                $lubangPerKg = 13;
                if ($plantName === 'Selada Hidroponik') $lubangPerKg = 5;
                elseif ($plantName === 'Baby Pakcoy') $lubangPerKg = 18;
                elseif ($plantName === 'Caisim') $lubangPerKg = 18;
                elseif ($plantName === 'Pakcoy') $lubangPerKg = 13;
                elseif ($plantName === 'Pakcoy & Baby Pakcoy') $lubangPerKg = 13;
                
                $estimatedYieldKg = $lubangPerKg > 0 ? round($realisasi / $lubangPerKg, 2) : 0;
                $cycleCode = 'CYCLE-' . $rackId . '-' . $plantedAt->format('Ymd');
                
                $cycleId = DB::table('hydro_planting_cycles')->insertGetId([
                    'cycle_code'            => $cycleCode,
                    'rack_id'               => $rackId,
                    'plant_type_id'         => $plantTypeId,
                    'commodity_name'        => $plantName,
                    'variety'               => null,
                    'planted_at'            => $plantedAt->format('Y-m-d'),
                    'initial_holes_count'   => $realisasi,
                    'active_holes_count'    => $realisasi,
                    'harvested_holes_count' => 0,
                    'damaged_holes_count'   => 0,
                    'semai_days_snapshot'   => $semaiDays,
                    'growth_days_snapshot'  => $growthDays,
                    'target_rack_days'      => $growthDays,
                    'estimated_harvest_at'  => $estimatedHarvestAt->format('Y-m-d'),
                    'estimated_yield_kg'    => $estimatedYieldKg,
                    'status'                => 'active',
                    'notes'                 => 'Seeded dari data spreadsheet operasional',
                    'created_by'            => 1,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);
                
                $plantedHoleIds = DB::table('holes')
                    ->join('rows', 'rows.id', '=', 'holes.row_id')
                    ->where('rows.rack_id', $rackId)
                    ->where('holes.status', 'ditanam')
                    ->orderBy('holes.id')
                    ->pluck('holes.id')
                    ->toArray();
                
                $batchInsert = [];
                foreach ($plantedHoleIds as $holeId) {
                    $batchInsert[] = [
                        'cycle_id'   => $cycleId,
                        'hole_id'    => $holeId,
                        'status'     => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                
                foreach (array_chunk($batchInsert, 500) as $chunk) {
                    DB::table('hydro_cycle_holes')->insert($chunk);
                }
                
                $cyclesCreated++;
            }
            
            $this->command->info("  Berhasil membuat {$cyclesCreated} planting cycles.");

            // ================================================================
            // STEP 5: Verification & Summary
            // ================================================================
            $this->command->info("\n--- STEP 5: Ringkasan Populasi per GH ---");
            $summary = DB::select("
                SELECT g.name as gh_name,
                       COUNT(DISTINCT r.id) as racks,
                       COUNT(h.id) as total_holes,
                       SUM(CASE WHEN h.status = 'ditanam' THEN 1 ELSE 0 END) as planted,
                       SUM(CASE WHEN h.status = 'kosong' THEN 1 ELSE 0 END) as kosong
                FROM greenhouses g
                JOIN racks r ON r.greenhouse_id = g.id
                JOIN rows rw ON rw.rack_id = r.id
                JOIN holes h ON h.row_id = rw.id
                GROUP BY g.id, g.name
                ORDER BY g.id
            ");
            foreach ($summary as $s) {
                $pct = $s->total_holes > 0 ? round(($s->planted / $s->total_holes) * 100, 1) : 0;
                $this->command->line("  {$s->gh_name}: {$s->racks} rak | {$s->planted}/{$s->total_holes} ditanam ({$pct}%) | {$s->kosong} kosong");
            }

            DB::commit();
            $this->command->info("\n[SUCCESS] Seeding planting data November 2026 berhasil!");

        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error("\n[FAILED] Terjadi kesalahan: " . $e->getMessage());
            throw $e;
        }
    }
}
