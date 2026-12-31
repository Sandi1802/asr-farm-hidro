<?php

namespace Database\Seeders;

use App\Models\Hole;
use App\Models\HydroHarvestRecord;
use App\Models\HydroPlantingCycle;
use App\Models\KonvenLubangTanamV2;
use App\Models\KonvenTanamLogV2;
use App\Models\MaintenanceLog;
use App\Models\PaprikaLog;
use App\Models\PaprikaPot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HarvestAllExistingPlantsSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $today = $now->toDateString();
        $adminId = User::where('role_agri', 'it_admin')->value('id') ?? User::value('id') ?? 1;

        $summary = [
            'hydro_cycles' => 0,
            'hydro_holes' => 0,
            'hydro_orphan_holes' => 0,
            'konven_holes' => 0,
            'paprika_v2_pots' => 0,
            'paprika_v1_plants' => 0,
        ];

        DB::transaction(function () use ($now, $today, $adminId, &$summary) {
            // 1. HIDROPONIK: Panen seluruh siklus tanam aktif / panen sebagian (mendukung status 'aktif' maupun 'active')
            if (Schema::hasTable('hydro_planting_cycles')) {
                $cycles = HydroPlantingCycle::whereIn('status', ['aktif', 'active', 'panen_sebagian'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($cycles as $cycle) {
                    $cycleHoleIds = DB::table('hydro_cycle_holes')
                        ->where('cycle_id', $cycle->id)
                        ->whereIn('status', ['ditanam', 'active'])
                        ->pluck('hole_id')
                        ->toArray();

                    $cnt = count($cycleHoleIds);

                    if ($cnt > 0) {
                        $weightKg = $cycle->estimated_yield_kg > 0
                            ? round($cycle->estimated_yield_kg * ($cnt / max(1, $cycle->initial_holes_count)), 2)
                            : round($cnt / 13, 2);

                        $record = HydroHarvestRecord::create([
                            'cycle_id'        => $cycle->id,
                            'rack_id'         => $cycle->rack_id,
                            'harvest_date'    => $today,
                            'holes_harvested' => $cnt,
                            'weight_kg'       => max(0.01, $weightKg),
                            'quality_grade'   => 'A',
                            'notes'           => 'Panen massal seluruh inputan tanaman sebelum input data terbaru',
                            'recorded_by'     => $adminId,
                        ]);

                        foreach (array_chunk($cycleHoleIds, 1000) as $chunk) {
                            DB::table('hydro_cycle_holes')
                                ->where('cycle_id', $cycle->id)
                                ->whereIn('hole_id', $chunk)
                                ->whereIn('status', ['ditanam', 'active'])
                                ->update([
                                    'status'            => 'panen',
                                    'harvested_at'      => $now,
                                    'harvest_record_id' => $record->id,
                                    'updated_at'        => $now,
                                ]);

                            Hole::whereIn('id', $chunk)->update([
                                'status'       => 'kosong',
                                'plant_name'   => null,
                                'planted_at'   => null,
                                'harvested_at' => $now,
                                'updated_at'   => $now,
                            ]);
                        }

                        MaintenanceLog::create([
                            'loggable_type' => 'App\Models\Rack',
                            'loggable_id'   => $cycle->rack_id,
                            'user_id'       => $adminId,
                            'action_type'   => 'panen',
                            'notes'         => "Panen massal {$cycle->commodity_name}: {$cnt} lubang ({$record->weight_kg} kg)",
                            'details'       => [
                                'cycle_id'          => $cycle->id,
                                'harvest_record_id' => $record->id,
                                'plant_name'        => $cycle->commodity_name,
                                'jumlah'            => $cnt,
                                'weight_kg'         => (float) $record->weight_kg,
                                'quality_grade'     => 'A',
                            ],
                        ]);

                        $summary['hydro_holes'] += $cnt;
                    }

                    $cycle->update([
                        'active_holes_count'    => 0,
                        'harvested_holes_count' => $cycle->harvested_holes_count + $cnt,
                        'status'                => 'selesai',
                    ]);

                    $summary['hydro_cycles']++;
                }
            }

            // 2. HIDROPONIK: Panen lubang ditanam yang belum tercatat di cycle (legacy / manual)
            $orphanGroups = DB::table('holes')
                ->join('rows', 'rows.id', '=', 'holes.row_id')
                ->whereIn('holes.status', ['ditanam', 'terisi', 'siap_panen'])
                ->selectRaw("rows.rack_id, COALESCE(holes.plant_name, 'Tidak Diketahui') as plant_name, COUNT(*) as qty")
                ->groupBy('rows.rack_id', 'holes.plant_name')
                ->get();

            if ($orphanGroups->isNotEmpty()) {
                foreach ($orphanGroups as $grp) {
                    MaintenanceLog::create([
                        'loggable_type' => 'App\Models\Rack',
                        'loggable_id'   => $grp->rack_id,
                        'user_id'       => $adminId,
                        'action_type'   => 'panen',
                        'notes'         => "Panen massal {$grp->plant_name}: {$grp->qty} lubang",
                        'details'       => [
                            'plant_name' => $grp->plant_name,
                            'jumlah'     => (int) $grp->qty,
                        ],
                    ]);
                    $summary['hydro_orphan_holes'] += (int) $grp->qty;
                }

                Hole::whereIn('status', ['ditanam', 'terisi', 'siap_panen'])->update([
                    'status'       => 'kosong',
                    'plant_name'   => null,
                    'planted_at'   => null,
                    'harvested_at' => $now,
                    'updated_at'   => $now,
                ]);
            }

            // 3. KONVENSIONAL V2: Panen seluruh lubang yang sedang ditanam
            if (Schema::hasTable('konven_lubang_tanams')) {
                $konvenHoles = KonvenLubangTanamV2::where('status', 'ditanam')->get();
                if ($konvenHoles->isNotEmpty()) {
                    $ids = $konvenHoles->pluck('id')->all();
                    foreach (array_chunk($ids, 500) as $chunk) {
                        KonvenLubangTanamV2::whereIn('id', $chunk)->update([
                            'status'       => 'panen',
                            'harvested_at' => $today,
                            'updated_at'   => $now,
                        ]);
                    }

                    $logRows = $konvenHoles->map(fn ($l) => [
                        'lubang_id'   => $l->id,
                        'action_type' => 'panen',
                        'plant_name'  => $l->plant_name,
                        'details'     => json_encode(['harvested_at' => $today, 'notes' => 'Panen massal seluruh tanaman']),
                        'created_by'  => $adminId,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ])->all();

                    foreach (array_chunk($logRows, 500) as $chunk) {
                        KonvenTanamLogV2::insert($chunk);
                    }

                    $summary['konven_holes'] = count($ids);
                }
            }

            // 4. PAPRIKA V2: Panen seluruh pot yang sedang ditanam
            if (Schema::hasTable('paprika_pots')) {
                $paprikaPots = PaprikaPot::where('status', 'ditanam')->get();
                if ($paprikaPots->isNotEmpty()) {
                    $potIds = $paprikaPots->pluck('id')->all();
                    foreach (array_chunk($potIds, 500) as $chunk) {
                        PaprikaPot::whereIn('id', $chunk)->update([
                            'status'     => 'panen',
                            'updated_at' => $now,
                        ]);
                    }

                    $pLogRows = $paprikaPots->map(fn ($p) => [
                        'pot_id'      => $p->id,
                        'action_type' => 'panen',
                        'details'     => 'Panen massal ' . ($p->plant_name ?? 'Paprika') . ' sebelum input data terbaru',
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ])->all();

                    foreach (array_chunk($pLogRows, 500) as $chunk) {
                        PaprikaLog::insert($chunk);
                    }

                    $summary['paprika_v2_pots'] = count($potIds);
                }
            }

            // 5. PAPRIKA V1 (jika ada sisa aktif)
            if (Schema::hasTable('paprika_plants')) {
                $summary['paprika_v1_plants'] = DB::table('paprika_plants')
                    ->where('status', 'ditanam')
                    ->update([
                        'status'       => 'panen',
                        'harvested_at' => $now,
                        'updated_at'   => $now,
                    ]);
            }
        });

        if ($this->command) {
            $this->command->info("=== PANEN MASSAL SELURUH TANAMAN SELESAI ({$today}) ===");
            $this->command->line("  Hidroponik Cycles selesai : {$summary['hydro_cycles']}");
            $this->command->line("  Hidroponik Cycle Holes    : {$summary['hydro_holes']}");
            $this->command->line("  Hidroponik Legacy Holes   : {$summary['hydro_orphan_holes']}");
            $this->command->line("  Konvensional V2 Lubang    : {$summary['konven_holes']}");
            $this->command->line("  Paprika V2 Pot            : {$summary['paprika_v2_pots']}");
            $this->command->line("  Paprika V1 Plants         : {$summary['paprika_v1_plants']}");
        }
    }
}
