<?php

namespace Database\Seeders;

use App\Models\MaintenanceLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlantingDataDecember2026Seeder extends Seeder
{
    public function run(): void
    {
        $baseDate = Carbon::parse('2026-12-31')->startOfDay();
        $now = Carbon::now();
        $adminId = User::where('role_agri', 'it_admin')->value('id') ?? User::value('id') ?? 1;

        DB::transaction(function () use ($baseDate, $now, $adminId) {
            // 1. Pastikan nama GH sesuai
            $ghMap = [
                1 => ['name' => 'GH Merapi',  'description' => 'GH Merapi (Hidroponik) - 21 Rak'],
                2 => ['name' => 'GH Ciremai', 'description' => 'GH Ciremai (Hidroponik) - 10 Rak'],
                3 => ['name' => 'GH Merbabu', 'description' => 'GH Merbabu (Hidroponik) - 10 Rak'],
                4 => ['name' => 'GH Lawu',    'description' => 'GH Lawu (Hidroponik) - 10 Rak'],
            ];
            foreach ($ghMap as $id => $data) {
                DB::table('greenhouses')->where('id', $id)->update([
                    'name'        => $data['name'],
                    'description' => $data['description'],
                    'updated_at'  => $now,
                ]);
            }

            // 2. Sinkronisasi Master Jenis Tanaman (PlantType)
            // Perbarui typo lama "Seladah Romine" -> "Selada Romaine" (45 HST) jika ada
            $oldRomaine = DB::table('plant_types')->where('name', 'Seladah Romine')->first();
            if ($oldRomaine && !DB::table('plant_types')->where('name', 'Selada Romaine')->exists()) {
                DB::table('plant_types')->where('id', $oldRomaine->id)->update([
                    'name'        => 'Selada Romaine',
                    'growth_days' => 45,
                    'semai_days'  => 10,
                    'tanam_days'  => 10,
                    'remaja_days' => 15,
                    'dewasa_days' => 10,
                    'description' => 'Selada Romaine Hidroponik (45 HST)',
                    'updated_at'  => $now,
                ]);
            }

            $plantTypes = [
                ['Selada Hidroponik',    45, 10, 10, 15, 10, 'Selada Hidroponik (45 HST)'],
                ['Selada Keriting',      45, 10, 10, 15, 10, 'Selada Keriting Hidroponik (45 HST)'],
                ['Selada Romaine',       45, 10, 10, 15, 10, 'Selada Romaine Hidroponik (45 HST)'],
                ['Lettuce Head',         45, 10, 10, 15, 10, 'Lettuce Head Hidroponik (45 HST)'],
                ['Pakcoy',               35, 10,  5, 10, 10, 'Pakcoy Hidroponik (35 HST)'],
                ['Caisim',               35, 10,  5, 10, 10, 'Caisim Hidroponik (35 HST)'],
                ['Bayam Hijau',          35, 10,  5, 10, 10, 'Bayam Hijau Hidroponik (35 HST)'],
                ['Kangkung',             30,  5,  5, 10, 10, 'Kangkung Hidroponik (30 HST)'],
                ['Baby Pakcoy',          30, 10,  5, 10,  5, 'Baby Pakcoy Hidroponik (30 HST)'],
                ['Pakcoy & Baby Pakcoy', 40, 10, 10, 10, 10, 'Pakcoy & Baby Pakcoy Hidroponik (40 HST)'],
            ];

            $plantTypeMap = [];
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
                    $plantTypeMap[$pt[0]] = DB::table('plant_types')->where('id', $existing->id)->first();
                } else {
                    $newId = DB::table('plant_types')->insertGetId([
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
                    $plantTypeMap[$pt[0]] = DB::table('plant_types')->where('id', $newId)->first();
                }
            }

            // 3. Idempoten: tutup siklus aktif lama & kosongkan seluruh lubang agar tidak konflik index unik uq_active_hole_per_cycle
            $activeCycleIds = DB::table('hydro_planting_cycles')
                ->whereIn('status', ['aktif', 'active', 'panen_sebagian'])
                ->pluck('id')
                ->toArray();

            if (!empty($activeCycleIds)) {
                DB::table('hydro_cycle_holes')
                    ->whereIn('cycle_id', $activeCycleIds)
                    ->whereIn('status', ['ditanam', 'active'])
                    ->update([
                        'status'     => 'panen',
                        'harvested_at' => $now,
                        'updated_at' => $now,
                    ]);
                DB::table('hydro_planting_cycles')
                    ->whereIn('id', $activeCycleIds)
                    ->update([
                        'active_holes_count' => 0,
                        'status'             => 'selesai',
                        'updated_at'         => $now,
                    ]);
            }

            DB::table('holes')->update([
                'status'       => 'kosong',
                'plant_name'   => null,
                'planted_at'   => null,
                'updated_at'   => $now,
            ]);

            // 4. Definisi Data Tanam Terbaru (31 Desember 2026)
            // Format per batch: [rack_id, plant_name, age_days, qty, notes]
            $batches = [
                // ===== GH 1: GH MERAPI (Rack 1=500, Rack 2..20=350, Rack 21=350 kosong) =====
                [1,  'Selada Keriting',   10, 500, 'Full rak (10 baris)'],
                [2,  'Selada Romaine',    30, 350, 'Full rak'],
                // Rak 3 & 4 kosong
                [5,  'Lettuce Head',      25, 350, 'Full rak'],
                [6,  'Selada Hidroponik', 10, 350, 'Full rak'],
                [7,  'Selada Hidroponik', 20, 350, 'Full rak'],
                [8,  'Selada Hidroponik', 20, 350, 'Full rak'],
                [9,  'Lettuce Head',      25, 350, 'Full rak'],
                [10, 'Selada Hidroponik', 20,  21, '3 baris x 7 lubang (multi-batch)'],
                [10, 'Pakcoy',            20,  21, '3 baris x 7 lubang (multi-batch)'],
                [11, 'Bayam Hijau',       15, 350, 'Full rak'],
                [12, 'Selada Hidroponik', 20, 350, 'Full rak'],
                [13, 'Selada Hidroponik', 20, 350, 'Full rak'],
                [14, 'Pakcoy',            14, 350, 'Full rak (masih kecil)'],
                [15, 'Caisim',            14, 350, 'Full rak'],
                [16, 'Pakcoy',            10, 350, 'Full rak'],
                [17, 'Pakcoy',            10, 350, 'Full rak'],
                [18, 'Bayam Hijau',       15, 175, 'Setengah rak (175/350)'],
                [18, 'Pakcoy',            15, 175, 'Setengah rak (175/350)'],
                [19, 'Pakcoy',            10, 350, 'Full rak'],
                [20, 'Pakcoy',            10, 350, 'Full rak'],
                // Rak 21 (Penyemaian) kosong

                // ===== GH 2: GH CIREMAI (Rack 22..31 = 350 lubang) =====
                [22, 'Selada Hidroponik', 35, 100, 'Anomali (100 lubang)'],
                [23, 'Pakcoy',            25, 350, 'Full rak'],
                [24, 'Pakcoy',             8, 350, 'Full rak'],
                [25, 'Pakcoy',             8, 350, 'Full rak'],
                [26, 'Pakcoy',            25, 100, '100 lubang'],
                // Rak 6..9 (id 27..30) kosong
                [31, 'Pakcoy',            25, 350, 'Full rak'],

                // ===== GH 3: GH MERBABU (Rack 32..41 = 408 lubang) =====
                [32, 'Selada Hidroponik', 35,  57, '57 lubang'],
                [33, 'Selada Hidroponik', 20, 408, 'Full rak'],
                [34, 'Selada Hidroponik', 10, 408, 'Full rak'],
                [35, 'Selada Hidroponik', 10, 408, 'Full rak'],
                [36, 'Selada Hidroponik', 10, 408, 'Full rak'],
                [37, 'Pakcoy',            14, 408, 'Full rak'],
                [38, 'Selada Hidroponik', 30, 204, 'Setengah rak (204/408)'],
                [38, 'Pakcoy',            18, 204, 'Setengah rak (204/408)'],
                [39, 'Pakcoy',            10, 408, 'Full rak'],
                [40, 'Selada Hidroponik', 15, 408, 'Full rak'],
                [41, 'Kangkung',          14, 204, 'Setengah rak (204/408)'],
                [41, 'Caisim',            14, 204, 'Setengah rak (204/408)'],

                // ===== GH 4: GH LAWU (Rack 42..51 = 408 lubang) =====
                [42, 'Selada Hidroponik', 30, 408, 'Full rak'],
                [43, 'Pakcoy',            25,  85, '85 lubang'],
                [44, 'Pakcoy',            20, 408, 'Full rak'],
                [45, 'Kangkung',          10, 408, 'Full rak'],
                [46, 'Kangkung',          14, 408, 'Full rak'],
                // Rak 6..8 (id 47..49) kosong
                [50, 'Selada Romaine',     0,  70, '70 lubang (umur belum ditentukan, diset 0 HST)'],
                [51, 'Selada Hidroponik', 45, 408, 'Full rak (45 HST - Siap Panen)'],
            ];

            $lubangPerKgMap = [
                'Selada Hidroponik' => 5,
                'Selada Keriting'   => 6,
                'Selada Romaine'    => 8,
                'Lettuce Head'      => 8,
                'Pakcoy'            => 13,
                'Caisim'            => 18,
                'Bayam Hijau'       => 18,
                'Kangkung'          => 18,
            ];

            // Cache lubang per rak terurut baris -> nomor lubang
            $rackHolesCache = [];
            $rackOffsets = [];
            $totalPlanted = 0;
            $cyclesCreated = 0;
            $batchSuffixCounter = 0;

            foreach ($batches as $row) {
                [$rackId, $plantName, $ageDays, $qty, $notes] = $row;
                $batchSuffixCounter++;

                if (!isset($rackHolesCache[$rackId])) {
                    $rackHolesCache[$rackId] = DB::table('holes')
                        ->join('rows', 'rows.id', '=', 'holes.row_id')
                        ->where('rows.rack_id', $rackId)
                        ->orderBy('rows.id')
                        ->orderBy('holes.id')
                        ->pluck('holes.id')
                        ->toArray();
                    $rackOffsets[$rackId] = 0;
                }

                $allHoleIds = $rackHolesCache[$rackId];
                $offset = $rackOffsets[$rackId];
                $targetHoleIds = array_slice($allHoleIds, $offset, $qty);
                $rackOffsets[$rackId] = $offset + count($targetHoleIds);

                $actualQty = count($targetHoleIds);
                if ($actualQty === 0) {
                    continue;
                }

                $plantedAt = $baseDate->copy()->subDays($ageDays);
                $pt = $plantTypeMap[$plantName] ?? null;
                $growthDays = $pt ? (int) $pt->growth_days : 35;
                $semaiDays = $pt ? (int) $pt->semai_days : 10;
                $estimatedHarvestAt = $plantedAt->copy()->addDays($growthDays);

                $lubangPerKg = $lubangPerKgMap[$plantName] ?? 13;
                $estimatedYieldKg = round($actualQty / $lubangPerKg, 2);

                // Update lubang fisik di tabel legacy `holes`
                foreach (array_chunk($targetHoleIds, 500) as $chunk) {
                    DB::table('holes')->whereIn('id', $chunk)->update([
                        'status'       => 'ditanam',
                        'plant_name'   => $plantName,
                        'planted_at'   => $plantedAt->format('Y-m-d H:i:s'),
                        'harvested_at' => null,
                        'updated_at'   => $now,
                    ]);
                }

                // Pastikan cycle_code selalu unik
                $slug = strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $plantName), 0, 5));
                $cycleCode = sprintf('CYC-R%d-%s-%s-%02d', $rackId, $slug, $baseDate->format('ymd'), $batchSuffixCounter);

                $cycleId = DB::table('hydro_planting_cycles')->insertGetId([
                    'cycle_code'            => $cycleCode,
                    'rack_id'               => $rackId,
                    'plant_type_id'         => $pt ? $pt->id : null,
                    'commodity_name'        => $plantName,
                    'variety'               => null,
                    'planted_at'            => $plantedAt->format('Y-m-d'),
                    'initial_holes_count'   => $actualQty,
                    'active_holes_count'    => $actualQty,
                    'harvested_holes_count' => 0,
                    'damaged_holes_count'   => 0,
                    'semai_days_snapshot'   => $semaiDays,
                    'growth_days_snapshot'  => $growthDays,
                    'target_rack_days'      => $growthDays,
                    'estimated_harvest_at'  => $estimatedHarvestAt->format('Y-m-d'),
                    'estimated_yield_kg'    => $estimatedYieldKg,
                    'status'                => 'aktif',
                    'notes'                 => $notes,
                    'created_by'            => $adminId,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);

                $cycleHoleRows = array_map(fn ($hid) => [
                    'cycle_id'          => $cycleId,
                    'hole_id'           => $hid,
                    'status'            => 'ditanam',
                    'harvest_record_id' => null,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ], $targetHoleIds);

                foreach (array_chunk($cycleHoleRows, 500) as $chunk) {
                    DB::table('hydro_cycle_holes')->insert($chunk);
                }

                MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id'   => $rackId,
                    'user_id'       => $adminId,
                    'action_type'   => 'pindah_tanam',
                    'notes'         => "Tanam {$plantName} ({$actualQty} lubang, umur {$ageDays}h) - {$notes}",
                    'details'       => [
                        'cycle_id'   => $cycleId,
                        'cycle_code' => $cycleCode,
                        'plant_name' => $plantName,
                        'jumlah'     => $actualQty,
                        'planted_at' => $plantedAt->format('Y-m-d'),
                    ],
                ]);

                $totalPlanted += $actualQty;
                $cyclesCreated++;
            }

            // Update catatan lapangan rak untuk kondisi khusus
            DB::table('racks')->update(['catatan_lapangan' => null, 'catatan_lapangan_updated_at' => null]);
            DB::table('racks')->where('id', 21)->update([
                'catatan_lapangan'            => 'Area Penyemaian',
                'catatan_lapangan_updated_at' => $now,
            ]);
            DB::table('racks')->where('id', 22)->update([
                'catatan_lapangan'            => '100 Selada (Anomali)',
                'catatan_lapangan_updated_at' => $now,
            ]);

            if ($this->command) {
                $this->command->info("=== INPUT DATA TANAM TERBARU SELESAI ({$baseDate->toDateString()}) ===");
                $this->command->line("  Total Batch / Siklus dibuat : {$cyclesCreated}");
                $this->command->line("  Total Lubang Ditanam        : {$totalPlanted}");
            }
        });
    }
}
