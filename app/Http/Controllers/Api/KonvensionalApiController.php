<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\KonvenLahanV2;
use App\Models\KonvenKodeV2;
use App\Models\KonvenZonaV2;
use App\Models\KonvenBedenganV2;
use App\Models\KonvenLubangTanamV2;
use App\Models\KonvenTanamLogV2;
use App\Models\KonvenPerawatanV2;
use App\Models\KonvenTanaman;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class KonvensionalApiController extends Controller
{
    public function dashboard()
    {
        try {
            $totalLahan = KonvenLahanV2::count();
            $totalBedengan = KonvenBedenganV2::count();
            $totalTitik = KonvenLubangTanamV2::count();

            $titikKosong = KonvenLubangTanamV2::where('status', 'kosong')->count();
            $titikDitanam = KonvenLubangTanamV2::where('status', 'ditanam')->count();
            $titikPanen = KonvenLubangTanamV2::where('status', 'panen')->count();
            $titikRusak = KonvenLubangTanamV2::where('status', 'rusak')->count();

            $totalJenisBibit = KonvenTanaman::count();

            $lahans = KonvenLahanV2::orderBy('nama')->get()->map(function ($lahan) {
                $stats = DB::table('konven_lubang_tanams')
                    ->join('konven_bedengans', 'konven_lubang_tanams.bedengan_id', '=', 'konven_bedengans.id')
                    ->join('konven_zonas', 'konven_bedengans.zona_id', '=', 'konven_zonas.id')
                    ->join('konven_kodes', 'konven_zonas.kode_id', '=', 'konven_kodes.id')
                    ->leftJoin('konven_posisis', 'konven_kodes.posisi_id', '=', 'konven_posisis.id')
                    ->where(function ($q) use ($lahan) {
                        $q->where('konven_kodes.lahan_id', $lahan->id)
                          ->orWhere('konven_posisis.lahan_id', $lahan->id);
                    })
                    ->select(
                        DB::raw('COUNT(konven_lubang_tanams.id) as total_titik'),
                        DB::raw("SUM(CASE WHEN konven_lubang_tanams.status = 'ditanam' THEN 1 ELSE 0 END) as ditanam"),
                        DB::raw('COUNT(DISTINCT konven_bedengans.id) as bedengan_count')
                    )->first();

                return [
                    'id' => $lahan->id,
                    'name' => $lahan->nama,
                    'location' => $lahan->catatan ?? '-',
                    'bedengan_count' => (int) ($stats->bedengan_count ?? 0),
                    'total_titik' => (int) ($stats->total_titik ?? 0),
                    'ditanam' => (int) ($stats->ditanam ?? 0),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => [
                        'total_lahan' => $totalLahan,
                        'total_bedengan' => $totalBedengan,
                        'total_titik' => $totalTitik,
                        'kosong' => $titikKosong,
                        'ditanam' => $titikDitanam,
                        'panen' => $titikPanen,
                        'rusak' => $titikRusak,
                        'jenis_bibit' => $totalJenisBibit,
                    ],
                    'lahans' => $lahans,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat dashboard konvensional: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function detailLahan($id)
    {
        $lahan = KonvenLahanV2::findOrFail($id);
        $kodes = KonvenKodeV2::where('lahan_id', $id)
            ->orWhereHas('posisi', fn($q) => $q->where('lahan_id', $id))
            ->withCount('zonas')
            ->orderByRaw('LENGTH(kode), kode')
            ->get()
            ->map(function ($k) {
                $stats = DB::table('konven_lubang_tanams')
                    ->join('konven_bedengans', 'konven_lubang_tanams.bedengan_id', '=', 'konven_bedengans.id')
                    ->join('konven_zonas', 'konven_bedengans.zona_id', '=', 'konven_zonas.id')
                    ->where('konven_zonas.kode_id', $k->id)
                    ->selectRaw('COUNT(DISTINCT konven_bedengans.id) as bedengan_count, COUNT(konven_lubang_tanams.id) as total_titik')
                    ->first();

                return [
                    'id' => $k->id,
                    'name' => $k->kode,
                    'kode' => $k->kode,
                    'label_posisi' => $k->label_posisi,
                    'zonas_count' => (int) $k->zonas_count,
                    'bedengan_count' => (int) ($stats->bedengan_count ?? 0),
                    'total_titik' => (int) ($stats->total_titik ?? 0),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $lahan->id,
                'name' => $lahan->nama,
                'lahan' => $lahan,
                'kodes' => $kodes,
            ],
        ]);
    }

    public function detailKode($id)
    {
        $kode = KonvenKodeV2::findOrFail($id);
        $zonas = KonvenZonaV2::where('kode_id', $id)
            ->withCount(['bedengans', 'lubangTanams as total_titik', 'lubangTanams as ditanam' => fn($q) => $q->where('status', 'ditanam')])
            ->orderByRaw('LENGTH(nama), nama')
            ->get()
            ->map(function ($z) {
                return [
                    'id' => $z->id,
                    'name' => $z->nama,
                    'nama' => $z->nama,
                    'bedengan_count' => (int) $z->bedengans_count,
                    'bedengans_count' => (int) $z->bedengans_count,
                    'total_titik' => (int) $z->total_titik,
                    'ditanam' => (int) $z->ditanam,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $kode->id,
                'name' => 'Kode ' . $kode->kode,
                'kode' => $kode,
                'zonas' => $zonas,
            ],
        ]);
    }

    public function detailZona($id)
    {
        $zona = KonvenZonaV2::findOrFail($id);
        $bedengans = KonvenBedenganV2::where('zona_id', $id)
            ->orderBy('nomor')
            ->get()
            ->map(function ($b) {
                $total = KonvenLubangTanamV2::where('bedengan_id', $b->id)->count();
                $ditanam = KonvenLubangTanamV2::where('bedengan_id', $b->id)->where('status', 'ditanam')->count();
                return [
                    'id' => $b->id,
                    'nomor' => $b->nomor,
                    'name' => $b->nama_display ?: ('Bedengan ' . $b->nomor),
                    'total_lubang' => $total,
                    'total_titik' => $total,
                    'ditanam' => $ditanam,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $zona->id,
                'name' => $zona->nama,
                'zona' => $zona,
                'bedengans' => $bedengans,
            ],
        ]);
    }

    public function detailBedengan($id)
    {
        $bedengan = KonvenBedenganV2::with('zona.kode.lahan')->findOrFail($id);
        $lubangs = KonvenLubangTanamV2::where('bedengan_id', $id)->get();

        $stats = [
            'total' => $lubangs->count(),
            'kosong' => $lubangs->where('status', 'kosong')->count(),
            'ditanam' => $lubangs->where('status', 'ditanam')->count(),
            'panen' => $lubangs->where('status', 'panen')->count(),
            'rusak' => $lubangs->where('status', 'rusak')->count(),
        ];

        $plantMap = [];
        $today = Carbon::today();
        foreach ($lubangs->where('status', 'ditanam') as $l) {
            if (empty($l->plant_name)) {
                continue;
            }
            $parts = array_unique(array_filter(array_map('trim', explode(',', $l->plant_name))));
            $plantedStr = $l->planted_at ? $l->planted_at->format('Y-m-d') : null;
            $ageDays = ($l->planted_at && !$l->planted_at->isFuture()) ? (int) $l->planted_at->startOfDay()->diffInDays($today) : 0;
            $estStr = $l->estimated_harvest_at ? $l->estimated_harvest_at->format('Y-m-d') : null;

            foreach ($parts as $pt) {
                if (!isset($plantMap[$pt])) {
                    $plantMap[$pt] = [
                        'name' => $pt,
                        'count' => 0,
                        'planted_at' => $plantedStr ?? '-',
                        'estimated_harvest_at' => $estStr,
                        'age_days' => $ageDays,
                    ];
                }
                $plantMap[$pt]['count']++;
            }
        }

        $title = $bedengan->nama_display ?: ('Bedengan #' . $bedengan->nomor);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $bedengan->id,
                'name' => $title,
                'total_titik' => $stats['total'],
                'ditanam' => $stats['ditanam'],
                'kosong' => $stats['kosong'],
                'panen' => $stats['panen'],
                'rusak' => $stats['rusak'],
                'bedengan' => $bedengan,
                'stats' => $stats,
                'plants' => array_values($plantMap),
            ],
        ]);
    }

    public function tanam(Request $r, $id)
    {
        $r->validate([
            'plant_name_1' => 'required|string|max:100',
            'plant_name_2' => 'nullable|string|max:100',
            'planted_at' => 'required|date',
            'estimated_harvest_at' => 'nullable|date',
        ]);

        KonvenBedenganV2::findOrFail($id);

        $combined = trim($r->plant_name_1);
        if ($r->filled('plant_name_2') && trim($r->plant_name_2) !== trim($r->plant_name_1)) {
            $combined .= ', ' . trim($r->plant_name_2);
        }

        $estHarvest = $r->estimated_harvest_at ?: KonvenTanaman::resolveEstimasiPanen($combined, $r->planted_at);

        $lubangs = KonvenLubangTanamV2::where('bedengan_id', $id)
            ->whereIn('status', ['kosong', 'panen'])
            ->get();

        if ($lubangs->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada lubang kosong/siap tanam ulang.'], 400);
        }

        $updated = 0;
        DB::transaction(function () use ($lubangs, $combined, $r, $estHarvest, &$updated) {
            foreach ($lubangs as $l) {
                $l->update([
                    'status' => 'ditanam',
                    'plant_name' => $combined,
                    'planted_at' => $r->planted_at,
                    'estimated_harvest_at' => $estHarvest,
                    'harvested_at' => null,
                ]);
                KonvenTanamLogV2::create([
                    'lubang_id' => $l->id,
                    'action_type' => 'tanam',
                    'plant_name' => $combined,
                    'details' => ['planted_at' => $r->planted_at, 'estimated_harvest_at' => $estHarvest],
                    'created_by' => Auth::id(),
                ]);
                $updated++;
            }
        });

        return response()->json(['success' => true, 'message' => "Berhasil menanam {$updated} lubang"]);
    }

    public function panen(Request $r, $id)
    {
        $r->validate(['plant_name' => 'required|string']);
        KonvenBedenganV2::findOrFail($id);
        $plantName = trim($r->plant_name);

        $lubangs = KonvenLubangTanamV2::where('bedengan_id', $id)->where('status', 'ditanam')->get();
        $harvestedCount = 0;

        DB::transaction(function () use ($lubangs, $plantName, &$harvestedCount) {
            foreach ($lubangs as $l) {
                if (!$l->plant_name) continue;

                $plants = array_map('trim', explode(',', $l->plant_name));
                $matchedKey = null;
                foreach ($plants as $k => $p) {
                    if (strcasecmp($p, $plantName) === 0) {
                        $matchedKey = $k;
                        break;
                    }
                }

                if ($matchedKey !== null) {
                    $harvestedLabel = $plants[$matchedKey];
                    unset($plants[$matchedKey]);

                    $newPlantName = implode(', ', $plants);
                    $newStatus = empty($newPlantName) ? 'panen' : 'ditanam';

                    $l->update([
                        'status' => $newStatus,
                        'plant_name' => empty($newPlantName) ? $harvestedLabel : $newPlantName,
                        'harvested_at' => empty($newPlantName) ? now() : $l->harvested_at,
                    ]);

                    KonvenTanamLogV2::create([
                        'lubang_id' => $l->id,
                        'action_type' => 'panen',
                        'plant_name' => $harvestedLabel,
                        'created_by' => Auth::id(),
                    ]);
                    $harvestedCount++;
                }
            }
        });

        if ($harvestedCount === 0) {
            return response()->json(['success' => false, 'message' => "Tanaman '{$plantName}' tidak ditemukan pada bedengan ini."], 404);
        }

        return response()->json(['success' => true, 'message' => "Berhasil memanen {$plantName} ({$harvestedCount} lubang)"]);
    }

    public function perawatan(Request $r, $id)
    {
        $rawJenis = strtolower(trim((string) $r->input('jenis', '')));
        if ($rawJenis === 'pupuk') {
            $rawJenis = 'pemupukan';
        } elseif ($rawJenis === 'semprot') {
            $rawJenis = 'penyemprotan';
        }
        $r->merge(['jenis' => $rawJenis]);

        $r->validate([
            'jenis' => 'required|in:pemupukan,penyemprotan',
            'nama_bahan' => 'required|string|max:150',
            'dosis' => 'nullable|string|max:150',
            'tanggal' => 'required|date',
        ]);

        KonvenBedenganV2::findOrFail($id);

        KonvenPerawatanV2::create([
            'bedengan_id' => $id,
            'jenis' => $r->jenis,
            'nama_bahan' => $r->nama_bahan,
            'dosis' => $r->dosis,
            'tanggal' => $r->tanggal,
            'keterangan' => $r->keterangan,
            'created_by' => Auth::id(),
        ]);

        return response()->json(['success' => true, 'message' => 'Perawatan berhasil dicatat']);
    }

    public function laporRusak(Request $r, $id)
    {
        KonvenBedenganV2::findOrFail($id);
        $lubangs = KonvenLubangTanamV2::where('bedengan_id', $id)->where('status', 'ditanam')->get();

        if ($lubangs->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada tanaman aktif untuk dilaporkan rusak.'], 400);
        }

        DB::transaction(function () use ($lubangs) {
            foreach ($lubangs as $l) {
                $oldPlant = $l->plant_name;
                $l->update(['status' => 'rusak']);
                KonvenTanamLogV2::create([
                    'lubang_id' => $l->id,
                    'action_type' => 'rusak',
                    'plant_name' => $oldPlant,
                    'created_by' => Auth::id(),
                ]);
            }
        });

        return response()->json(['success' => true, 'message' => 'Kerusakan berhasil dicatat']);
    }

    public function masterTanaman()
    {
        $master = KonvenTanaman::orderBy('nama')->get();
        return response()->json([
            'success' => true,
            'data' => $master,
        ]);
    }

    public function tanamZona(Request $r, $id)
    {
        $r->validate([
            'plant_name_1' => 'required|string|max:100',
            'plant_name_2' => 'nullable|string|max:100',
            'planted_at' => 'required|date',
            'estimated_harvest_at' => 'nullable|date',
            'jumlah' => 'required|integer|min:1',
        ]);

        KonvenZonaV2::findOrFail($id);

        $combined = trim($r->plant_name_1);
        if ($r->filled('plant_name_2') && trim($r->plant_name_2) !== trim($r->plant_name_1)) {
            $combined .= ', ' . trim($r->plant_name_2);
        }

        $estHarvest = $r->estimated_harvest_at ?: KonvenTanaman::resolveEstimasiPanen($combined, $r->planted_at);

        $lubangKosong = KonvenLubangTanamV2::whereHas('bedengan', function ($q) use ($id) {
            $q->where('zona_id', $id);
        })->whereIn('status', ['kosong', 'panen'])
          ->orderBy('bedengan_id')->orderBy('nomor_lubang')
          ->limit($r->jumlah)->get();

        if ($lubangKosong->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada lubang kosong di zona ini'], 400);
        }

        $updated = 0;
        DB::transaction(function () use ($lubangKosong, $r, $combined, $estHarvest, &$updated) {
            foreach ($lubangKosong as $lubang) {
                $lubang->update([
                    'status' => 'ditanam',
                    'plant_name' => $combined,
                    'planted_at' => $r->planted_at,
                    'estimated_harvest_at' => $estHarvest,
                    'harvested_at' => null,
                ]);
                KonvenTanamLogV2::create([
                    'lubang_id' => $lubang->id,
                    'action_type' => 'tanam',
                    'plant_name' => $combined,
                    'details' => ['planted_at' => $r->planted_at, 'estimated_harvest_at' => $estHarvest],
                    'created_by' => Auth::id() ?? 1,
                ]);
                $updated++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Berhasil menanam {$updated} tanaman di zona ini",
        ]);
    }
}
