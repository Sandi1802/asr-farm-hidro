<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Rack;
use App\Models\RackMeasurement;
use App\Models\MaintenanceLog;
use Carbon\Carbon;

class RackMeasurementApiController extends Controller
{
    /**
     * Catat pengukuran sensor baru (PPM, pH, Suhu) dengan dual-write ke racks dan maintenance_logs.
     * POST /api/racks/{id}/measurements
     */
    public function store(Request $request, $id)
    {
        $rack = Rack::find($id);
        if (!$rack) {
            return response()->json(['success' => false, 'message' => 'Rak tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'ppm'         => 'required|numeric|min:0|max:5000',
            'ph'          => 'required|numeric|min:0|max:14',
            'suhu'        => 'nullable|numeric|min:0|max:60',
            'measured_at' => 'nullable|date',
            'notes'       => 'nullable|string|max:500',
        ]);

        $measuredAt = !empty($validated['measured_at']) 
            ? Carbon::parse($validated['measured_at']) 
            : now();

        $measurement = DB::transaction(function () use ($rack, $validated, $measuredAt) {
            // 1. Simpan ke deret waktu permanen (rack_measurements)
            $measurement = RackMeasurement::create([
                'rack_id'            => $rack->id,
                'rack_name_snapshot' => $rack->name,
                'ppm'                => (float) $validated['ppm'],
                'ph'                 => (float) $validated['ph'],
                'suhu'               => isset($validated['suhu']) && $validated['suhu'] !== null ? (float) $validated['suhu'] : null,
                'measured_at'        => $measuredAt,
                'recorded_at'        => now(),
                'notes'              => $validated['notes'] ?? null,
                'created_by'         => auth()->id(),
            ]);

            // 2. Perbarui snapshot cache instan pada tabel racks
            $updateData = [
                'ppm_level'         => (float) $validated['ppm'],
                'ph_level'          => (float) $validated['ph'],
                'ppm_ph_updated_at' => $measuredAt,
            ];
            if (array_key_exists('suhu', $validated) && $validated['suhu'] !== null) {
                $updateData['suhu'] = (float) $validated['suhu'];
            }
            $rack->update($updateData);

            // 3. Catat ke maintenance_logs untuk kompatibilitas riwayat lama
            $details = [
                'ppm' => (float) $validated['ppm'],
                'ph'  => (float) $validated['ph'],
            ];
            if (isset($validated['suhu']) && $validated['suhu'] !== null) {
                $details['suhu'] = (float) $validated['suhu'];
            }

            MaintenanceLog::create([
                'loggable_type' => 'App\Models\Rack',
                'loggable_id'   => $rack->id,
                'user_id'       => auth()->id() ?? 1,
                'action_type'   => 'isi_ab_mix',
                'notes'         => 'Pencatatan sensor nutrisi & lingkungan' . (!empty($validated['notes']) ? ': ' . $validated['notes'] : ''),
                'details'       => $details,
            ]);

            return $measurement;
        });

        return response()->json([
            'success' => true,
            'message' => 'Pengukuran sensor berhasil dicatat secara permanen.',
            'data'    => [
                'id'          => $measurement->id,
                'rack_id'     => $measurement->rack_id,
                'ppm'         => (float) $measurement->ppm,
                'status_ppm'  => $measurement->status_ppm,
                'ph'          => (float) $measurement->ph,
                'status_ph'   => $measurement->status_ph,
                'suhu'        => $measurement->suhu !== null ? (float) $measurement->suhu : null,
                'measured_at' => $measurement->measured_at->toIso8601String(),
                'notes'       => $measurement->notes,
            ],
        ], 201);
    }

    /**
     * Ambil histori deret waktu pengukuran sensor untuk visualisasi grafik.
     * GET /api/racks/{id}/measurements/history?days=7
     */
    public function history(Request $request, $id)
    {
        $rack = Rack::find($id);
        if (!$rack) {
            return response()->json(['success' => false, 'message' => 'Rak tidak ditemukan.'], 404);
        }

        $days = (int) $request->query('days', 7);
        $days = max(1, min(90, $days)); // batasi antara 1 s/d 90 hari
        $limit = (int) $request->query('limit', 100);

        $query = RackMeasurement::where('rack_id', $rack->id)
            ->where('measured_at', '>=', now()->subDays($days))
            ->orderBy('measured_at', 'asc');

        $measurements = $query->take($limit)->get();

        // Jika dalam rentang N hari kosong, ambil 15 data terbaru yang ada
        if ($measurements->isEmpty()) {
            $measurements = RackMeasurement::where('rack_id', $rack->id)
                ->orderBy('measured_at', 'desc')
                ->take(15)
                ->get()
                ->reverse()
                ->values();
        }

        $labels   = [];
        $ppmData  = [];
        $phData   = [];
        $suhuData = [];

        foreach ($measurements as $m) {
            $labels[]   = Carbon::parse($m->measured_at)->format('d M H:i');
            $ppmData[]  = (float) $m->ppm;
            $phData[]   = (float) $m->ph;
            $suhuData[] = $m->suhu !== null ? (float) $m->suhu : null;
        }

        $ppmValues = array_filter($ppmData, fn($v) => $v !== null);
        $phValues  = array_filter($phData, fn($v) => $v !== null);
        $suhuValues = array_filter($suhuData, fn($v) => $v !== null);

        $summary = [
            'total_measurements' => $measurements->count(),
            'avg_ppm' => count($ppmValues) > 0 ? round(array_sum($ppmValues) / count($ppmValues), 1) : null,
            'min_ppm' => count($ppmValues) > 0 ? min($ppmValues) : null,
            'max_ppm' => count($ppmValues) > 0 ? max($ppmValues) : null,
            'avg_ph'  => count($phValues) > 0 ? round(array_sum($phValues) / count($phValues), 2) : null,
            'min_ph'  => count($phValues) > 0 ? min($phValues) : null,
            'max_ph'  => count($phValues) > 0 ? max($phValues) : null,
            'avg_suhu'=> count($suhuValues) > 0 ? round(array_sum($suhuValues) / count($suhuValues), 1) : null,
        ];

        return response()->json([
            'success' => true,
            'data'    => [
                'rack_id'      => $rack->id,
                'rack_name'    => $rack->name,
                'days'         => $days,
                'summary'      => $summary,
                'chart_data'   => [
                    'labels'    => $labels,
                    'ppm_data'  => $ppmData,
                    'ph_data'   => $phData,
                    'suhu_data' => $suhuData,
                ],
                'measurements' => $measurements->map(function ($m) {
                    return [
                        'id'          => $m->id,
                        'ppm'         => (float) $m->ppm,
                        'status_ppm'  => $m->status_ppm,
                        'ph'          => (float) $m->ph,
                        'status_ph'   => $m->status_ph,
                        'suhu'        => $m->suhu !== null ? (float) $m->suhu : null,
                        'measured_at' => Carbon::parse($m->measured_at)->format('Y-m-d H:i:s'),
                        'measured_at_formatted' => Carbon::parse($m->measured_at)->translatedFormat('d M Y, H:i'),
                        'notes'       => $m->notes,
                    ];
                }),
            ],
        ]);
    }

    /**
     * Ambil pembacaan sensor paling mutakhir.
     * GET /api/racks/{id}/measurements/latest
     */
    public function latest($id)
    {
        $rack = Rack::find($id);
        if (!$rack) {
            return response()->json(['success' => false, 'message' => 'Rak tidak ditemukan.'], 404);
        }

        $latest = RackMeasurement::where('rack_id', $rack->id)
            ->orderBy('measured_at', 'desc')
            ->first();

        if (!$latest) {
            // Fallback ke kolom snapshot rak jika belum ada data di rack_measurements
            return response()->json([
                'success' => true,
                'data'    => [
                    'rack_id'      => $rack->id,
                    'rack_name'    => $rack->name,
                    'ppm'          => $rack->ppm_level !== null ? (float) $rack->ppm_level : null,
                    'status_ppm'   => $rack->ppm_level !== null ? ($rack->ppm_level >= 800 && $rack->ppm_level <= 1400 ? 'ideal' : 'waspada') : 'belum_ada_data',
                    'ph'           => $rack->ph_level !== null ? (float) $rack->ph_level : null,
                    'status_ph'    => $rack->ph_level !== null ? ($rack->ph_level >= 5.5 && $rack->ph_level <= 6.5 ? 'ideal' : 'waspada') : 'belum_ada_data',
                    'suhu'         => $rack->suhu !== null ? (float) $rack->suhu : null,
                    'measured_at'  => $rack->ppm_ph_updated_at ? Carbon::parse($rack->ppm_ph_updated_at)->toIso8601String() : null,
                    'measured_at_formatted' => $rack->ppm_ph_updated_at ? Carbon::parse($rack->ppm_ph_updated_at)->translatedFormat('d M Y, H:i') : 'Belum ada data',
                    'notes'        => 'Data snapshot rak',
                    'source'       => 'rack_cache',
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'rack_id'      => $rack->id,
                'rack_name'    => $rack->name,
                'ppm'          => (float) $latest->ppm,
                'status_ppm'   => $latest->status_ppm,
                'ph'           => (float) $latest->ph,
                'status_ph'    => $latest->status_ph,
                'suhu'         => $latest->suhu !== null ? (float) $latest->suhu : null,
                'measured_at'  => $latest->measured_at->toIso8601String(),
                'measured_at_formatted' => Carbon::parse($latest->measured_at)->translatedFormat('d M Y, H:i'),
                'notes'        => $latest->notes,
                'source'       => 'rack_measurements',
            ],
        ]);
    }
}
