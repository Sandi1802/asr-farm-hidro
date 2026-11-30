<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rack;
use Carbon\Carbon;

class RackApiController extends Controller
{
    public function index()
    {
        try {
            $racks = Rack::with(['greenhouse', 'rows.holes'])->get()->sortBy('name', SORT_NATURAL)->values();

            $summary = [
                'total_greenhouses' => \App\Models\Greenhouse::count(),
                'total_racks' => $racks->count(),
                'total_holes' => 0,
                'ditanam' => 0,
                'panen' => 0,
                'rusak' => 0,
                'kosong' => 0,
                'alerts_count' => 0,
            ];

            // Ambil seluruh log panen dan rusak bulan ini (mendukung loggable_type Rack maupun Hole)
            $currentMonthLogs = \App\Models\MaintenanceLog::whereIn('action_type', ['panen', 'rusak'])
                ->whereIn('loggable_type', ['App\Models\Rack', 'App\Models\Hole'])
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->get(['id', 'loggable_type', 'loggable_id', 'action_type', 'details']);

            $panenLogs = $currentMonthLogs->where('action_type', 'panen');
            $rusakLogs = $currentMonthLogs->where('action_type', 'rusak');

            $racksData = $racks->map(function ($rack) use (&$summary, $panenLogs, $rusakLogs) {
                $allHoles = $rack->rows->flatMap->holes;
                $holeIds = $allHoles->pluck('id');
                
                $ditanam = $allHoles->where('status', 'ditanam')->count();
                $kosong = $allHoles->where('status', 'kosong')->count();
                
                // Hitung total kuantitas panen dan rusak untuk rak ini
                $rackPanenLogs = $panenLogs->filter(function ($l) use ($rack, $holeIds) {
                    return ($l->loggable_type === 'App\Models\Rack' && (int)$l->loggable_id === (int)$rack->id)
                        || ($l->loggable_type === 'App\Models\Hole' && $holeIds->contains($l->loggable_id));
                });
                $rackRusakLogs = $rusakLogs->filter(function ($l) use ($rack, $holeIds) {
                    return ($l->loggable_type === 'App\Models\Rack' && (int)$l->loggable_id === (int)$rack->id)
                        || ($l->loggable_type === 'App\Models\Hole' && $holeIds->contains($l->loggable_id));
                });

                $panen = $rackPanenLogs->sum(function ($l) {
                    $det = is_string($l->details) ? json_decode($l->details, true) : (array) $l->details;
                    if (isset($det['jumlah']) && is_numeric($det['jumlah'])) {
                        $qty = (int) $det['jumlah'];
                        return $qty > 0 ? $qty : 0;
                    }
                    return $l->loggable_type === 'App\Models\Hole' ? 1 : 0;
                });

                $rusak = $rackRusakLogs->sum(function ($l) {
                    $det = is_string($l->details) ? json_decode($l->details, true) : (array) $l->details;
                    if (isset($det['jumlah']) && is_numeric($det['jumlah'])) {
                        $qty = (int) $det['jumlah'];
                        return $qty > 0 ? $qty : 0;
                    }
                    return $l->loggable_type === 'App\Models\Hole' ? 1 : 0;
                });

                $summary['total_holes'] += $allHoles->count();
                $summary['ditanam'] += $ditanam;
                $summary['panen'] += $panen;
                $summary['rusak'] += $rusak;
                $summary['kosong'] += $kosong;

                $hasAlert = false;
                if ($rack->ph_level !== null && ($rack->ph_level < 5.5 || $rack->ph_level > 6.8)) {
                    $hasAlert = true;
                }
                if ($rack->ppm_level !== null && ($rack->ppm_level < 500 || $rack->ppm_level > 1500)) {
                    $hasAlert = true;
                }

                if ($hasAlert) {
                    $summary['alerts_count']++;
                }

                return [
                    'id' => $rack->id,
                    'name' => $rack->name,
                    'greenhouse_name' => $rack->greenhouse->name ?? 'GH',
                    'ppm_level' => $rack->ppm_level,
                    'ph_level' => $rack->ph_level,
                    'has_alert' => $hasAlert,
                    'stats' => [
                        'total_holes' => $allHoles->count(),
                        'ditanam' => $ditanam,
                        'panen' => $panen,
                        'rusak' => $rusak,
                        'kosong' => $kosong,
                    ]
                ];
            });

            return response()->json([
                'success' => true,
                'summary' => $summary,
                'data' => $racksData
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data rak: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $rack = Rack::with(['greenhouse', 'rows.holes'])->find($id);

            if (!$rack) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rak tidak ditemukan'
                ], 404);
            }

            $allHoles = $rack->rows->flatMap->holes;
            
            // Status Counts
            $holeIds = $allHoles->pluck('id');
            $countKosong = $allHoles->where('status', 'kosong')->count();
            $totalDitanam = $allHoles->where('status', 'ditanam')->count();
            
            // Status Counts & Logs (mendukung loggable_type Rack maupun Hole, menghitung total kuantitas dan event)
            $panenLogs = \App\Models\MaintenanceLog::where(function($q) use ($rack, $holeIds) {
                    $q->where(function($q2) use ($rack) {
                        $q2->where('loggable_type', 'App\Models\Rack')
                           ->where('loggable_id', $rack->id);
                    });
                    if ($holeIds->isNotEmpty()) {
                        $q->orWhere(function($q2) use ($holeIds) {
                            $q2->where('loggable_type', 'App\Models\Hole')
                               ->whereIn('loggable_id', $holeIds);
                        });
                    }
                })
                ->where('action_type', 'panen')
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->get(['id', 'loggable_type', 'details']);

            $countPanenEvents = $panenLogs->count();
            $countPanen = $panenLogs->sum(function($l) {
                $det = is_string($l->details) ? json_decode($l->details, true) : (array) $l->details;
                if (isset($det['jumlah']) && is_numeric($det['jumlah'])) {
                    $qty = (int) $det['jumlah'];
                    return $qty > 0 ? $qty : 0;
                }
                return $l->loggable_type === 'App\Models\Hole' ? 1 : 0;
            });

            $rusakLogs = \App\Models\MaintenanceLog::where(function($q) use ($rack, $holeIds) {
                    $q->where(function($q2) use ($rack) {
                        $q2->where('loggable_type', 'App\Models\Rack')
                           ->where('loggable_id', $rack->id);
                    });
                    if ($holeIds->isNotEmpty()) {
                        $q->orWhere(function($q2) use ($holeIds) {
                            $q2->where('loggable_type', 'App\Models\Hole')
                               ->whereIn('loggable_id', $holeIds);
                        });
                    }
                })
                ->where('action_type', 'rusak')
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->get(['id', 'loggable_type', 'details']);

            $countRusakEvents = $rusakLogs->count();
            $countRusak = $rusakLogs->sum(function($l) {
                $det = is_string($l->details) ? json_decode($l->details, true) : (array) $l->details;
                if (isset($det['jumlah']) && is_numeric($det['jumlah'])) {
                    $qty = (int) $det['jumlah'];
                    return $qty > 0 ? $qty : 0;
                }
                return $l->loggable_type === 'App\Models\Hole' ? 1 : 0;
            });

            // Plants & Batches Summary (Grouped by Plant Name AND Planted Date)
            $defaultGrowthDays = 30;
            $plantTypes = \App\Models\PlantType::all()->keyBy('name');

            $activeHoles = $allHoles->where('status', 'ditanam')
                ->filter(fn($h) => !empty($h->plant_name));

            $batchesArray = [];
            $batchGroups = $activeHoles->groupBy(function($h) {
                $dateKey = $h->planted_at ? Carbon::parse($h->planted_at)->format('Y-m-d') : 'unknown';
                return $h->plant_name . '___' . $dateKey;
            });

            $siapPanenCount = 0;

            foreach ($batchGroups as $batchKey => $holesInBatch) {
                $firstHole = $holesInBatch->first();
                $plantName = $firstHole->plant_name;
                $plantedAt = $firstHole->planted_at ? Carbon::parse($firstHole->planted_at) : null;

                $pt = $plantTypes->get($plantName);
                $totalGrowthDays = $pt ? ($pt->growth_days ?: $defaultGrowthDays) : $defaultGrowthDays;
                $semaiDays = $pt ? ($pt->semai_days ?: 0) : 0;
                // Target masa tanam di rak (Masa Panen HST)
                $targetRackDays = $totalGrowthDays;

                // Jika tanggal tanam berada di masa depan, umur tanaman diset 0 hari
                $ageDays = ($plantedAt && !$plantedAt->isFuture()) ? (int) $plantedAt->diffInDays(now()) : 0;
                $isReady = $plantedAt ? ($ageDays >= $targetRackDays) : false;
                $daysRemaining = max(0, $targetRackDays - $ageDays);
                $estimatedHarvest = $plantedAt ? $plantedAt->copy()->addDays($targetRackDays) : null;
                $count = $holesInBatch->count();

                if ($isReady) {
                    $siapPanenCount += $count;
                }

                $batchItem = [
                    'name' => $plantName,
                    'plant_name' => $plantName,
                    'count' => $count,
                    'planted_at' => $plantedAt ? $plantedAt->format('Y-m-d') : null,
                    'planted_at_formatted' => $plantedAt ? $plantedAt->locale('id')->isoFormat('dddd, D MMMM YYYY') : 'Tanpa Tanggal',
                    'planted_date' => $plantedAt ? $plantedAt->locale('id')->isoFormat('D MMM YYYY') : 'Tanpa Tanggal',
                    'day_name' => $plantedAt ? $plantedAt->locale('id')->isoFormat('dddd') : '-',
                    'age_days' => $ageDays,
                    'hst' => $ageDays,
                    'growth_days' => $targetRackDays,
                    'total_growth_days' => $totalGrowthDays,
                    'semai_days' => $semaiDays,
                    'days_remaining' => $daysRemaining,
                    'is_ready' => $isReady,
                    'progress_percent' => $targetRackDays > 0 ? min(100, (int) round(($ageDays / $targetRackDays) * 100)) : 100,
                    'estimated_harvest_at' => $estimatedHarvest ? $estimatedHarvest->locale('id')->isoFormat('dddd, D MMMM YYYY') : null,
                    'estimated_harvest_short' => $estimatedHarvest ? $estimatedHarvest->locale('id')->isoFormat('D MMM YYYY') : null,
                ];

                $batchesArray[] = $batchItem;
            }

            // Sort: ready to harvest first, then oldest planted
            usort($batchesArray, function($a, $b) {
                if ($a['is_ready'] !== $b['is_ready']) {
                    return $b['is_ready'] <=> $a['is_ready'];
                }
                return ($b['age_days'] ?? 0) <=> ($a['age_days'] ?? 0);
            });

            $uniquePlantNames = $activeHoles->pluck('plant_name')->unique()->values()->all();

            return response()->json([
                'success' => true,
                'data' => [
                    'rack_id' => $rack->id,
                    'rack_name' => $rack->name,
                    'greenhouse_name' => $rack->greenhouse->name ?? 'GH',
                    'ppm_level' => $rack->ppm_level,
                    'ph_level' => $rack->ph_level,
                    'suhu' => $rack->suhu !== null ? (float) $rack->suhu : null,
                    'last_drained_at' => $rack->last_drained_at ? Carbon::parse($rack->last_drained_at)->translatedFormat('d M Y') : 'Belum pernah dikuras',
                    'ppm_ph_updated_at' => $rack->ppm_ph_updated_at ? Carbon::parse($rack->ppm_ph_updated_at)->translatedFormat('d M Y, H:i') : 'Belum ada data',
                    'stats' => [
                        'total_holes' => $allHoles->count(),
                        'ditanam' => $totalDitanam,
                        'kosong' => $countKosong,
                        'panen' => $countPanen,
                        'panen_events' => $countPanenEvents,
                        'rusak' => $countRusak,
                        'rusak_events' => $countRusakEvents,
                        'siap_panen' => $siapPanenCount,
                    ],
                    'summary_info' => [
                        'total_tanaman' => $totalDitanam,
                        'total_kosong' => $countKosong,
                        'total_kapasitas' => $allHoles->count(),
                        'target_populasi' => $allHoles->count(),
                        'realisasi_tanam' => $totalDitanam,
                        'sisa_tanam' => $countKosong,
                        'persen_capaian' => $allHoles->count() > 0 ? round(($totalDitanam / $allHoles->count()) * 100, 1) : 0,
                        'komoditas' => count($uniquePlantNames) > 0 ? implode(' & ', $uniquePlantNames) : '-',
                        'tgl_tanam' => $batchesArray[0]['planted_at_formatted'] ?? null,
                        'hari_tanam' => $batchesArray[0]['day_name'] ?? null,
                        'masa_panen_hst' => $batchesArray[0]['growth_days'] ?? 35,
                        'hst' => $batchesArray[0]['hst'] ?? 0,
                        'est_tgl_panen' => $batchesArray[0]['estimated_harvest_at'] ?? null,
                        'lubang_per_kg' => (function() use ($batchesArray) {
                            $name = $batchesArray[0]['plant_name'] ?? '';
                            if (stripos($name, 'selada') !== false) return 5;
                            if (stripos($name, 'caisim') !== false) return 18;
                            if (stripos($name, 'baby pakcoy') !== false && stripos($name, '&') === false) return 18;
                            return 13;
                        })(),
                        'est_panen_kg' => (function() use ($batchesArray, $totalDitanam) {
                            $name = $batchesArray[0]['plant_name'] ?? '';
                            $lpk = 13;
                            if (stripos($name, 'selada') !== false) $lpk = 5;
                            elseif (stripos($name, 'caisim') !== false) $lpk = 18;
                            elseif (stripos($name, 'baby pakcoy') !== false && stripos($name, '&') === false) $lpk = 18;
                            return $totalDitanam > 0 ? (int) round($totalDitanam / $lpk) : 0;
                        })(),
                        'status' => $totalDitanam == 0 ? 'Belum mulai' : ($siapPanenCount > 0 ? 'Selesai' : 'Berjalan'),
                        'siap_panen_count' => $siapPanenCount,
                        'is_siap_panen' => $siapPanenCount > 0,
                        'jenis_tanaman' => $uniquePlantNames,
                        'jenis_tanaman_text' => count($uniquePlantNames) > 0 ? implode(' & ', $uniquePlantNames) : 'Belum ada tanaman',
                    ],
                    'batches' => $batchesArray,
                    'plants' => $batchesArray,
                    'rows' => $rack->rows->map(function($row) {
                        return [
                            'id' => $row->id,
                            'name' => $row->name,
                            'holes' => $row->holes->map(function($hole) {
                                return [
                                    'id' => $hole->id,
                                    'status' => $hole->status,
                                    'plant_name' => $hole->plant_name,
                                    'planted_at' => $hole->planted_at ? Carbon::parse($hole->planted_at)->translatedFormat('d M Y') : null,
                                    'planted_days' => $hole->planted_at ? Carbon::parse($hole->planted_at)->diffInDays(now()) : null,
                                ];
                            })
                        ];
                    })
                ]
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat detail rak: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updatePpmPh(Request $request, $id)
    {
        try {
            $rack = Rack::find($id);
            if (!$rack) return response()->json(['success' => false, 'message' => 'Rack not found'], 404);

            $request->validate([
                'ppm_level' => 'nullable|numeric',
                'ppm'       => 'nullable|numeric',
                'ph_level'  => 'nullable|numeric',
                'ph'        => 'nullable|numeric',
                'suhu'      => 'nullable|numeric'
            ]);

            $ppmVal = $request->input('ppm_level', $request->input('ppm'));
            $phVal = $request->input('ph_level', $request->input('ph'));
            $suhuVal = $request->input('suhu');

            \Illuminate\Support\Facades\DB::transaction(function () use ($rack, $request, $ppmVal, $phVal, $suhuVal) {
                $updateData = [
                    'ppm_ph_updated_at' => now(),
                ];
                if ($ppmVal !== null) {
                    $updateData['ppm_level'] = $ppmVal;
                }
                if ($phVal !== null) {
                    $updateData['ph_level'] = $phVal;
                }
                if ($suhuVal !== null) {
                    $updateData['suhu'] = $suhuVal;
                }

                $rack->update($updateData);

                $details = [];
                if ($ppmVal !== null) {
                    $details['ppm'] = (float) $ppmVal;
                }
                if ($phVal !== null) {
                    $details['ph'] = (float) $phVal;
                }
                if ($suhuVal !== null) {
                    $details['suhu'] = (float) $suhuVal;
                }

                // Dual-Write 1: Simpan riwayat permanen time-series ke rack_measurements
                if ($rack->ppm_level !== null && $rack->ph_level !== null) {
                    \App\Models\RackMeasurement::create([
                        'rack_id'            => $rack->id,
                        'rack_name_snapshot' => $rack->name,
                        'ppm'                => (float) $rack->ppm_level,
                        'ph'                 => (float) $rack->ph_level,
                        'suhu'               => $rack->suhu !== null ? (float) $rack->suhu : null,
                        'measured_at'        => now(),
                        'recorded_at'        => now(),
                        'notes'              => 'Update via API ppm-ph' . ($request->filled('notes') ? ': ' . $request->notes : ''),
                        'created_by'         => auth()->id(),
                    ]);
                }

                // Dual-Write 2: Simpan log pemeliharaan (passing array langsung untuk mencegah double-serialization)
                \App\Models\MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id' => $rack->id,
                    'user_id' => auth()->id() ?? 1,
                    'action_type' => 'isi_ab_mix',
                    'notes' => 'Update nutrisi AB Mix' . ($request->filled('suhu') ? ' & Suhu' : ''),
                    'details' => $details,
                ]);
            });

            return response()->json(['success' => true, 'message' => 'Sensor berhasil diupdate']);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal update sensor: ' . $e->getMessage()
            ], 500);
        }
    }

    public function drain(Request $request, $id)
    {
        try {
            $rack = Rack::find($id);
            if (!$rack) return response()->json(['success' => false, 'message' => 'Rack not found'], 404);

            \Illuminate\Support\Facades\DB::transaction(function () use ($rack) {
                $rack->update(['last_drained_at' => now()]);
                
                \App\Models\MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id' => $rack->id,
                    'user_id' => auth()->id() ?? 1,
                    'action_type' => 'kuras_tandon',
                    'notes' => 'Melakukan kuras tandon air nutrisi',
                ]);
            });

            return response()->json(['success' => true, 'message' => 'Air rak berhasil dikuras']);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal kuras rak: ' . $e->getMessage()
            ], 500);
        }
    }

    public function plant(Request $request, $id)
    {
        try {
            $rack = Rack::with('rows.holes')->find($id);
            if (!$rack) return response()->json(['success' => false, 'message' => 'Rack not found'], 404);

            $request->validate([
                'plant_name' => 'required|string',
                'jumlah' => 'required|integer|min:1'
            ]);

            $jumlah = $request->jumlah;
            $plantName = $request->plant_name;

            // Collect all empty holes
            $emptyHoles = collect();
            foreach ($rack->rows as $row) {
                foreach ($row->holes as $hole) {
                    if ($hole->status === 'kosong') {
                        $emptyHoles->push($hole);
                    }
                }
            }

            if ($emptyHoles->count() < $jumlah) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah benih melebihi sisa lubang kosong. Sisa lubang: ' . $emptyHoles->count()
                ], 400);
            }

            // Take the first $jumlah holes and update them
            $holesToUpdate = $emptyHoles->take($jumlah);
            $holeIds = $holesToUpdate->pluck('id')->toArray();

            $plantedAt = $request->filled('planted_at') ? \Carbon\Carbon::parse($request->planted_at) : now();

            \Illuminate\Support\Facades\DB::transaction(function () use ($holeIds, $plantName, $plantedAt, $rack, $jumlah) {
                \App\Models\Hole::whereIn('id', $holeIds)->update([
                    'status' => 'ditanam',
                    'plant_name' => $plantName,
                    'planted_at' => $plantedAt,
                ]);
                
                // Log this action
                \App\Models\MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id' => $rack->id,
                    'user_id' => auth()->id() ?? 1,
                    'action_type' => 'pindah_tanam',
                    'notes' => 'Pindah tanam ' . $jumlah . ' tanaman ' . $plantName,
                    'details' => json_encode(['jumlah' => $jumlah, 'plant_name' => $plantName])
                ]);
            });

            return response()->json(['success' => true, 'message' => 'Berhasil memindahkan ' . $jumlah . ' tanaman.']);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal pindah tanam: ' . $e->getMessage()
            ], 500);
        }
    }

    public function harvest(Request $request, $id)
    {
        try {
            $rack = Rack::with('rows.holes')->find($id);
            if (!$rack) return response()->json(['success' => false, 'message' => 'Rack not found'], 404);

            $request->validate([
                'jumlah' => 'required|integer|min:1',
                'plant_name' => 'nullable|string'
            ]);

            $jumlah = $request->jumlah;
            $plantNameFilter = $request->plant_name;

            // Collect planted holes, optionally filtered by plant_name
            $plantedHoles = collect();
            foreach ($rack->rows as $row) {
                foreach ($row->holes as $hole) {
                    if ($hole->status === 'ditanam' &&
                        (!$plantNameFilter || $hole->plant_name === $plantNameFilter)) {
                        $plantedHoles->push($hole);
                    }
                }
            }

            if ($plantedHoles->count() < $jumlah) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah panen melebihi tanaman yang ada. Tersedia: ' . $plantedHoles->count()
                ], 400);
            }

            // Take the first $jumlah holes (oldest planted first)
            $holesToUpdate = $plantedHoles->sortBy('planted_at')->take($jumlah);
            $holeIds = $holesToUpdate->pluck('id')->toArray();

            $logNote = $plantNameFilter 
                ? "Panen $jumlah tanaman $plantNameFilter" 
                : "Panen $jumlah tanaman";

            \Illuminate\Support\Facades\DB::transaction(function () use ($holeIds, $rack, $jumlah, $plantNameFilter, $logNote) {
                \App\Models\Hole::whereIn('id', $holeIds)->update([
                    'status' => 'kosong',
                    'plant_name' => null,
                    'planted_at' => null,
                    'harvested_at' => now(),
                ]);

                \App\Models\MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id' => $rack->id,
                    'user_id' => auth()->id() ?? 1,
                    'action_type' => 'panen',
                    'notes' => $logNote,
                    'details' => json_encode(['jumlah' => $jumlah, 'plant_name' => $plantNameFilter])
                ]);
            });

            return response()->json(['success' => true, 'message' => 'Berhasil memanen ' . $jumlah . ' tanaman.']);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal panen: ' . $e->getMessage()
            ], 500);
        }
    }

    public function damage(Request $request, $id)
    {
        try {
            $rack = Rack::with('rows.holes')->find($id);
            if (!$rack) return response()->json(['success' => false, 'message' => 'Rack not found'], 404);

            $request->validate([
                'jumlah' => 'required|integer|min:1',
                'alasan' => 'required|string',
                'plant_name' => 'nullable|string',
                'catatan' => 'nullable|string'
            ]);

            $jumlah = $request->jumlah;
            $alasan = $request->alasan;
            $plantName = $request->plant_name;
            $catatan = $request->catatan;

            // Collect all planted holes
            $plantedHoles = collect();
            foreach ($rack->rows as $row) {
                foreach ($row->holes as $hole) {
                    if ($hole->status === 'ditanam') {
                        if ($plantName && $hole->plant_name !== $plantName) continue;
                        $plantedHoles->push($hole);
                    }
                }
            }

            if ($plantedHoles->count() < $jumlah) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah rusak melebihi tanaman yang ada. Tersedia: ' . $plantedHoles->count()
                ], 400);
            }

            $holesToUpdate = $plantedHoles->take($jumlah);
            $holeIds = $holesToUpdate->pluck('id')->toArray();

            \Illuminate\Support\Facades\DB::transaction(function () use ($holeIds, $rack, $jumlah, $plantName, $alasan, $catatan) {
                \App\Models\Hole::whereIn('id', $holeIds)->update([
                    'status' => 'kosong',
                    'plant_name' => null,
                    'planted_at' => null,
                ]);
                
                \App\Models\MaintenanceLog::create([
                    'loggable_type' => 'App\Models\Rack',
                    'loggable_id' => $rack->id,
                    'user_id' => auth()->id() ?? 1,
                    'action_type' => 'rusak',
                    'notes' => 'Lapor rusak ' . $jumlah . ' tanaman ' . ($plantName ?? '') . ': ' . $alasan,
                    'details' => json_encode([
                        'jumlah' => $jumlah, 
                        'alasan' => $alasan,
                        'plant_name' => $plantName,
                        'catatan' => $catatan
                    ])
                ]);

                // Create Damage Note so it shows up on the Web Dashboard
                \App\Models\DamageNote::create([
                    'user_id' => auth()->id() ?? 1,
                    'plant_name' => $plantName ?? 'Tidak Diketahui',
                    'damage_type' => $alasan,
                    'description' => "Kerusakan $jumlah tanaman. Catatan: " . ($catatan ?? '-'),
                    'severity' => 'sedang',
                    'location' => optional($rack->greenhouse)->name . ' › ' . $rack->name,
                    'damaged_at' => now(),
                    'status' => 'open'
                ]);
            });

            return response()->json(['success' => true, 'message' => 'Berhasil melaporkan kerusakan ' . $jumlah . ' tanaman.']);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal lapor rusak: ' . $e->getMessage()
            ], 500);
        }
    }

    public function updateAge(Request $request, $id)
    {
        \Log::info("updateAge called for rack $id", $request->all());
        try {
            $request->validate([
                "plant_name" => "required|string",
                "usia_hari" => "required|integer|min:0"
            ]);

            $rack = Rack::with("rows.holes")->findOrFail($id);
            $plantName = $request->plant_name;
            $usiaHari = $request->usia_hari;
            $newPlantedAt = \Carbon\Carbon::now()->subDays($usiaHari);

            $updatedCount = 0;
            foreach ($rack->rows as $row) {
                foreach ($row->holes as $hole) {
                    if ($hole->status === "ditanam" && $hole->plant_name === $plantName) {
                        $hole->planted_at = $newPlantedAt;
                        $hole->save();
                        $updatedCount++;
                    }
                }
            }

            return response()->json([
                "success" => true,
                "message" => "Berhasil memperbarui usia $updatedCount tanaman $plantName menjadi $usiaHari hari.",
                "data" => ["updated_count" => $updatedCount]
            ]);
        } catch (\Exception $e) {
            \Log::error("updateAge error: " . $e->getMessage() . " \n " . $e->getTraceAsString());
            return response()->json(["success" => false, "message" => $e->getMessage()], 500);
        }
    }

    public function updateNote(Request $request, $id)
    {
        $rack = Rack::findOrFail($id);
        $rack->update([
            "catatan_lapangan" => $request->note,
            "catatan_lapangan_updated_at" => now(),
        ]);
        return response()->json([
            "success" => true,
            "message" => "Catatan lapangan berhasil disimpan"
        ]);
    }
}
