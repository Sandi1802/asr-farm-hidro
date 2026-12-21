<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hole;
use App\Models\Rack;
use App\Models\Semai;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Versi JSON dari lonceng notifikasi web (HydroponicController::getNotifications)
 * + peringatan pH/PPM dan semai siap pindah.
 */
class NotificationApiController extends Controller
{
    public const PH_MIN = 5.5;
    public const PH_MAX = 6.8;
    public const PPM_MIN = 500;
    public const PPM_MAX = 1500;

    public function index()
    {
        try {
            $siapPanen = self::siapPanenGroups();
            $alerts    = self::rackAlerts();

            $semai = Semai::where('status', 'aktif')
                ->whereNotNull('estimated_transfer_date')
                ->whereDate('estimated_transfer_date', '<=', Carbon::today()->toDateString())
                ->with('targetGreenhouse:id,name')
                ->orderBy('estimated_transfer_date')
                ->get()
                ->map(fn ($s) => [
                    'id'         => $s->id,
                    'plant'      => $s->plant_name,
                    'quantity'   => (int) $s->quantity,
                    'semai_date' => optional($s->semai_date)->toDateString(),
                    'target_gh'  => optional($s->targetGreenhouse)->name,
                    'days_old'   => $s->daysOld(),
                ])->values();

            return response()->json([
                'success' => true,
                'data' => [
                    'total'       => $siapPanen->count() + $alerts->count() + $semai->count(),
                    'siap_panen'  => $siapPanen,
                    'alerts'      => $alerts,
                    'semai_siap'  => $semai,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat notifikasi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /** Tanaman siap panen dikelompokkan per jenis (logika sama dengan web, agregasi SQL ringan). */
    public static function siapPanenGroups()
    {
        $defaultDays = 30;
        $today = Carbon::today();

        $rows = DB::table('holes')
            ->leftJoin('rows', 'holes.row_id', '=', 'rows.id')
            ->leftJoin('racks', 'rows.rack_id', '=', 'racks.id')
            ->leftJoin('greenhouses', 'racks.greenhouse_id', '=', 'greenhouses.id')
            ->leftJoin('plant_types', 'holes.plant_name', '=', 'plant_types.name')
            ->where('holes.status', 'ditanam')
            ->whereNotNull('holes.planted_at')
            ->whereRaw("DATE(holes.planted_at + (COALESCE(plant_types.growth_days, ?) * INTERVAL '1 day')) <= CURRENT_DATE", [$defaultDays])
            ->selectRaw("
                holes.plant_name,
                racks.id as rack_id,
                COALESCE(racks.name, 'Rak') as rack_name,
                greenhouses.id as gh_id,
                COALESCE(greenhouses.name, 'GH') as gh_name,
                MIN(holes.planted_at) as oldest_planted_at,
                COUNT(holes.id) as hole_count
            ")
            ->groupBy('holes.plant_name', 'racks.id', 'racks.name', 'greenhouses.id', 'greenhouses.name')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $name = $row->plant_name ?? 'Unknown';
            if (strtolower(trim($name)) === 'caisim/sawi') {
                $name = 'Caisim';
            }
            $maxAge = $row->oldest_planted_at
                ? (int) Carbon::parse($row->oldest_planted_at)->startOfDay()->diffInDays($today)
                : 0;

            if (!isset($grouped[$name])) {
                $grouped[$name] = [
                    'plant'     => $name,
                    'count'     => 0,
                    'locations' => [],
                ];
            }
            $grouped[$name]['count'] += (int) $row->hole_count;
            $grouped[$name]['locations'][] = [
                'rack_id'   => $row->rack_id,
                'rack_name' => $row->rack_name,
                'gh_id'     => $row->gh_id,
                'gh_name'   => $row->gh_name,
                'count'     => (int) $row->hole_count,
                'max_age'   => $maxAge,
            ];
        }

        return collect(array_values($grouped));
    }

    /** Rak dengan pH / PPM di luar batas ideal. */
    public static function rackAlerts()
    {
        return Rack::with('greenhouse:id,name')
            ->where(function ($q) {
                $q->where(function ($q1) {
                    $q1->whereNotNull('ph_level')
                       ->where(fn ($q2) => $q2->where('ph_level', '<', self::PH_MIN)->orWhere('ph_level', '>', self::PH_MAX));
                })->orWhere(function ($q1) {
                    $q1->whereNotNull('ppm_level')
                       ->where(fn ($q2) => $q2->where('ppm_level', '<', self::PPM_MIN)->orWhere('ppm_level', '>', self::PPM_MAX));
                });
            })
            ->orderBy('greenhouse_id')
            ->get()
            ->map(function ($rack) {
                $issues = [];
                $ph  = $rack->ph_level !== null ? (float) $rack->ph_level : null;
                $ppm = $rack->ppm_level !== null ? (float) $rack->ppm_level : null;
                if ($ph !== null && $ph < self::PH_MIN)  $issues[] = 'pH Rendah';
                if ($ph !== null && $ph > self::PH_MAX)  $issues[] = 'pH Tinggi';
                if ($ppm !== null && $ppm < self::PPM_MIN) $issues[] = 'PPM Rendah';
                if ($ppm !== null && $ppm > self::PPM_MAX) $issues[] = 'PPM Tinggi';

                return [
                    'rack_id'    => $rack->id,
                    'rack_name'  => $rack->name,
                    'gh_id'      => $rack->greenhouse_id,
                    'gh_name'    => optional($rack->greenhouse)->name,
                    'ph'         => $ph,
                    'ppm'        => $ppm,
                    'issues'     => $issues,
                    'updated_at' => optional($rack->ppm_ph_updated_at)->toIso8601String(),
                ];
            })->values();
    }
}
