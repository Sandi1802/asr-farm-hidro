<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rack;
use App\Models\Greenhouse;
use App\Models\Hole;
use App\Models\HydroPlantingCycle;
use App\Models\HydroHarvestRecord;
use App\Models\RackMeasurement;
use Carbon\Carbon;

class ScanApiController extends Controller
{
    /**
     * Lembar Informasi Lengkap Rak (Read-Only) untuk Tampilan Scan QR Mobile.
     * GET /api/scan/rack/{id}/info
     */
    public function rackInfo($id)
    {
        $rack = Rack::with(['greenhouse', 'rows.holes'])->find($id);
        if (!$rack) {
            return response()->json(['success' => false, 'message' => 'Rak tidak ditemukan.'], 404);
        }

        // 1. Kuantitas Kapasitas Lubang
        $allHoles = $rack->rows->flatMap->holes;
        $totalHoles = $allHoles->count();
        $emptyHoles = $allHoles->where('status', 'kosong')->count();
        $occupiedHoles = $totalHoles - $emptyHoles;

        // 2. Status Sensor Paling Baru
        $latestMeasurement = RackMeasurement::where('rack_id', $rack->id)
            ->orderBy('measured_at', 'desc')
            ->first();

        $currentPpm  = $latestMeasurement ? (float) $latestMeasurement->ppm : ($rack->ppm_level !== null ? (float) $rack->ppm_level : null);
        $currentPh   = $latestMeasurement ? (float) $latestMeasurement->ph : ($rack->ph_level !== null ? (float) $rack->ph_level : null);
        $currentSuhu = $latestMeasurement ? ($latestMeasurement->suhu !== null ? (float) $latestMeasurement->suhu : null) : ($rack->suhu !== null ? (float) $rack->suhu : null);
        $sensorUpdatedAt = $latestMeasurement 
            ? $latestMeasurement->measured_at 
            : ($rack->ppm_ph_updated_at ? Carbon::parse($rack->ppm_ph_updated_at) : null);

        // Status Agronomi
        $statusPpm = 'belum_ada_data';
        if ($currentPpm !== null) {
            if ($currentPpm >= 800 && $currentPpm <= 1400) {
                $statusPpm = 'ideal';
            } elseif ($currentPpm >= 600 && $currentPpm <= 1600) {
                $statusPpm = 'waspada';
            } else {
                $statusPpm = 'bahaya';
            }
        }

        $statusPh = 'belum_ada_data';
        if ($currentPh !== null) {
            if ($currentPh >= 5.5 && $currentPh <= 6.5) {
                $statusPh = 'ideal';
            } elseif ($currentPh >= 5.0 && $currentPh <= 7.0) {
                $statusPh = 'waspada';
            } else {
                $statusPh = 'bahaya';
            }
        }

        // Tren 7 Hari Terakhir (Sparkline)
        $pastMeasurements = RackMeasurement::where('rack_id', $rack->id)
            ->where('measured_at', '>=', now()->subDays(7))
            ->orderBy('measured_at', 'asc')
            ->take(30)
            ->get();

        $trendPpm  = $pastMeasurements->map(fn($m) => (float) $m->ppm)->values()->all();
        $trendPh   = $pastMeasurements->map(fn($m) => (float) $m->ph)->values()->all();
        $trendSuhu = $pastMeasurements->map(fn($m) => $m->suhu !== null ? (float) $m->suhu : null)->values()->all();

        // 3. Batch Penanaman yang Sedang Aktif
        $activeCycles = HydroPlantingCycle::where('rack_id', $rack->id)
            ->whereIn('status', ['aktif', 'panen_sebagian'])
            ->orderBy('planted_at', 'asc')
            ->get()
            ->map(fn($c) => [
                'id'                   => $c->id,
                'cycle_code'           => $c->cycle_code,
                'commodity_name'       => $c->commodity_name,
                'variety'              => $c->variety,
                'planted_at'           => $c->planted_at ? $c->planted_at->format('Y-m-d') : null,
                'planted_at_formatted' => $c->planted_at ? $c->planted_at->translatedFormat('d F Y') : '-',
                'initial_holes_count'  => $c->initial_holes_count,
                'active_holes_count'   => $c->active_holes_count,
                'harvested_holes_count'=> $c->harvested_holes_count,
                'hst'                  => $c->hst,
                'hss'                  => $c->hss,
                'days_remaining'       => $c->days_remaining,
                'progress_percent'     => $c->progress_percent,
                'is_ready'             => $c->is_ready,
                'estimated_harvest_at' => $c->estimated_harvest_at ? $c->estimated_harvest_at->translatedFormat('d M Y') : '-',
                'status'               => $c->status,
            ]);

        // 4. Histori Panen Terakhir (5 Transaksi Terakhir)
        $recentHarvests = HydroHarvestRecord::where('rack_id', $rack->id)
            ->with('cycle:id,commodity_name,cycle_code', 'recorder:id,name')
            ->orderBy('harvest_date', 'desc')
            ->take(5)
            ->get()
            ->map(fn($h) => [
                'id'              => $h->id,
                'commodity_name'  => $h->cycle->commodity_name ?? 'Hidroponik',
                'harvest_date'    => $h->harvest_date ? $h->harvest_date->translatedFormat('d M Y') : '-',
                'holes_harvested' => $h->holes_harvested,
                'weight_kg'       => (float) $h->weight_kg,
                'quality_grade'   => $h->quality_grade,
                'recorded_by'     => $h->recorder->name ?? 'Petugas',
            ]);

        // 5. Hak Aksi Petugas
        $userRole = auth()->user()->role_agri ?? 'viewer';
        $canWrite = in_array($userRole, ['produksi', 'produksi_gh', 'kepala_produksi', 'admin', 'super_admin']);

        return response()->json([
            'success' => true,
            'data'    => [
                'rack' => [
                    'id'              => $rack->id,
                    'name'            => $rack->name,
                    'greenhouse_id'   => $rack->greenhouse_id,
                    'greenhouse_name' => $rack->greenhouse->name ?? 'GH',
                    'location'        => $rack->greenhouse->location ?? '-',
                    'last_drained_at' => $rack->last_drained_at ? Carbon::parse($rack->last_drained_at)->translatedFormat('d M Y') : 'Belum pernah',
                ],
                'capacity' => [
                    'total_holes'     => $totalHoles,
                    'occupied_holes'  => $occupiedHoles,
                    'empty_holes'     => $emptyHoles,
                    'occupancy_pct'   => $totalHoles > 0 ? round(($occupiedHoles / $totalHoles) * 100, 1) : 0,
                ],
                'sensor' => [
                    'ppm'                   => $currentPpm,
                    'status_ppm'            => $statusPpm,
                    'ph'                    => $currentPh,
                    'status_ph'             => $statusPh,
                    'suhu'                  => $currentSuhu,
                    'measured_at'           => $sensorUpdatedAt ? $sensorUpdatedAt->toIso8601String() : null,
                    'measured_at_formatted' => $sensorUpdatedAt ? $sensorUpdatedAt->translatedFormat('d M Y, H:i') : 'Belum ada data',
                    'sparkline_7d'          => [
                        'ppm'  => $trendPpm,
                        'ph'   => $trendPh,
                        'suhu' => $trendSuhu,
                    ],
                ],
                'active_cycles'    => $activeCycles,
                'recent_harvests'  => $recentHarvests,
                'permissions'      => [
                    'can_write'          => $canWrite,
                    'can_record_measure' => $canWrite,
                    'can_plant'          => $canWrite && ($emptyHoles > 0),
                    'can_harvest'        => $canWrite && ($activeCycles->count() > 0),
                ],
            ],
        ]);
    }

    /**
     * Universal QR Code Resolver (Anti-Crash & Read-Only).
     * Menerima string hasil scan dan mengidentifikasi apakah itu Rak Hidroponik, Bedengan Konvensional, atau GH.
     * GET /api/scan?code=...
     */
    public function resolveQr(Request $request)
    {
        $code = trim($request->query('code', ''));
        if (empty($code)) {
            return response()->json([
                'success'    => false,
                'recognized' => false,
                'message'    => 'Parameter "code" tidak boleh kosong.',
            ], 400);
        }

        // Normalisasi URL localhost / IP lokal
        $cleanCode = preg_replace('/https?:\/\/[^\/]+/', '', $code);

        // 1. Cek Pola Rak Hidroponik
        // Pola URL: /scan/rack/5 atau /hydroponics/scan/rack/5 atau /racks/5
        $rackMatch = null;
        if (preg_match('/(?:scan|hydroponics\/scan|racks?)\/(?:rack\/)?(\d+)/i', $cleanCode, $m)) {
            $rackMatch = (int) $m[1];
        } elseif (preg_match('/^(?:rack|rak)[-_\s:]*(\d+)$/i', $code, $m)) {
            $rackMatch = (int) $m[1];
        } elseif (is_numeric($code) && (int) $code > 0) {
            // Angka murni dicek ke ID rak
            if (Rack::where('id', (int) $code)->exists()) {
                $rackMatch = (int) $code;
            }
        }

        if ($rackMatch) {
            $rack = Rack::find($rackMatch);
            if ($rack) {
                // Delegasikan ke rackInfo
                return $this->rackInfo($rack->id);
            }
        }

        // 2. Cek Pola Greenhouse
        if (preg_match('/(?:gh|greenhouses?)\/(\d+)/i', $cleanCode, $m) || preg_match('/^(?:gh|greenhouse)[-_\s:]*(\d+)$/i', $code, $m)) {
            $ghId = (int) $m[1];
            $gh = Greenhouse::find($ghId);
            if ($gh) {
                return response()->json([
                    'success'    => true,
                    'recognized' => true,
                    'type'       => 'greenhouse',
                    'data'       => [
                        'id'       => $gh->id,
                        'name'     => $gh->name,
                        'location' => $gh->location,
                    ],
                ]);
            }
        }

        // 3. Cek Pola Bedengan Konvensional (contoh: ATAS-A-01, BAWAH-ZA-A-01, dll)
        if (class_exists(\App\Models\KonvenBedengan::class)) {
            $bedengan = \App\Models\KonvenBedengan::where('kode', $code)
                ->orWhere('kode_bedeng', $code)
                ->first();

            if (!$bedengan && class_exists(\App\Models\KonvenKode::class)) {
                $kodeModel = \App\Models\KonvenKode::where('kode', $code)->first();
                if ($kodeModel && $kodeModel->bedengan) {
                    $bedengan = $kodeModel->bedengan;
                }
            }

            if ($bedengan) {
                return response()->json([
                    'success'    => true,
                    'recognized' => true,
                    'type'       => 'konven_bedengan',
                    'data'       => [
                        'id'         => $bedengan->id,
                        'kode'       => $bedengan->kode ?? $code,
                        'nama'       => $bedengan->nama ?? $code,
                        'status'     => $bedengan->status ?? 'kosong',
                    ],
                ]);
            }
        }

        // 4. Cek Pola Paprika V2 Baris (/paprika/v2/baris/{id}/pot atau paprika_baris_{id})
        if (preg_match('/(?:\/paprika\/v2\/baris\/|paprika[_:-]?baris[_:-]?)(\d+)/i', $cleanCode, $mPaprika)) {
            $baris = \App\Models\PaprikaBaris::with('gh')->find($mPaprika[1]);
            if ($baris) {
                return response()->json([
                    'success'    => true,
                    'recognized' => true,
                    'type'       => 'paprika_baris',
                    'data'       => [
                        'id'         => $baris->id,
                        'nama_baris' => $baris->nama_baris,
                        'gh_id'      => $baris->gh_id,
                        'nama_gh'    => $baris->gh?->nama_gh,
                    ],
                ]);
            }
        }

        // 5. Jika tidak dikenali sama sekali (Anti-Crash)
        return response()->json([
            'success'    => false,
            'recognized' => false,
            'type'       => 'unknown',
            'scanned_code' => $code,
            'message'    => "Kode QR \"{$code}\" tidak dikenali sebagai unit hidroponik maupun konvensional.",
        ], 404);
    }
}
