<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaprikaBaris;
use App\Models\PaprikaFertilization;
use App\Models\PaprikaGh;
use App\Models\PaprikaLog;
use App\Models\PaprikaPot;
use App\Models\PaprikaSpraying;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaprikaApiController extends Controller
{
    public function dashboard()
    {
        $today = Carbon::today()->toDateString();

        $totalGh = PaprikaGh::count();
        $totalBaris = PaprikaBaris::count();
        $totalPots = PaprikaPot::count();
        $plantedPots = PaprikaPot::where('status', 'ditanam')->count();
        $readyPots = PaprikaPot::where('status', 'ditanam')
            ->whereNotNull('estimated_harvest_at')
            ->whereDate('estimated_harvest_at', '<=', $today)
            ->count();
        $harvestedPots = PaprikaPot::where('status', 'panen')->count();
        $damagedPots = PaprikaPot::where('status', 'rusak')->count();
        $emptyPots = PaprikaPot::where('status', 'kosong')->count();

        $fertilizationsMonth = PaprikaFertilization::whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->count();
        $sprayingsMonth = PaprikaSpraying::whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->count();

        $ghs = PaprikaGh::with(['baris' => function ($q) use ($today) {
            $q->orderBy('id')->withCount([
                'pots as total_pots',
                'pots as planted_pots' => fn ($p) => $p->where('status', 'ditanam'),
                'pots as ready_pots' => fn ($p) => $p->where('status', 'ditanam')->whereNotNull('estimated_harvest_at')->whereDate('estimated_harvest_at', '<=', $today),
                'pots as harvest_pots' => fn ($p) => $p->where('status', 'panen'),
                'pots as damaged_pots' => fn ($p) => $p->where('status', 'rusak'),
                'pots as empty_pots' => fn ($p) => $p->where('status', 'kosong'),
            ]);
        }])->orderBy('id')->get()->map(function ($gh) {
            return [
                'id' => $gh->id,
                'nama_gh' => $gh->nama_gh,
                'keterangan' => $gh->keterangan,
                'total_baris' => $gh->baris->count(),
                'total_pots' => $gh->baris->sum('total_pots'),
                'planted_pots' => $gh->baris->sum('planted_pots'),
                'ready_pots' => $gh->baris->sum('ready_pots'),
                'harvest_pots' => $gh->baris->sum('harvest_pots'),
                'damaged_pots' => $gh->baris->sum('damaged_pots'),
                'empty_pots' => $gh->baris->sum('empty_pots'),
            ];
        });

        $recentLogs = PaprikaLog::with(['pot.baris.gh'])
            ->latest('id')
            ->take(10)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'action_type' => $log->action_type,
                'details' => $log->details,
                'pot_nomor' => $log->pot?->nomor_pot,
                'baris_name' => $log->pot?->baris?->nama_baris,
                'gh_name' => $log->pot?->baris?->gh?->nama_gh,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total_gh' => $totalGh,
                    'total_baris' => $totalBaris,
                    'total_pots' => $totalPots,
                    'planted_pots' => $plantedPots,
                    'ready_pots' => $readyPots,
                    'harvested_pots' => $harvestedPots,
                    'damaged_pots' => $damagedPots,
                    'empty_pots' => $emptyPots,
                    'fertilizations_month' => $fertilizationsMonth,
                    'sprayings_month' => $sprayingsMonth,
                ],
                'ghs' => $ghs,
                'recent_logs' => $recentLogs,
            ],
        ]);
    }

    public function detailGh($id)
    {
        $today = Carbon::today()->toDateString();

        $gh = PaprikaGh::with(['baris' => function ($q) use ($today) {
            $q->orderBy('id')->withCount([
                'pots as total_pots',
                'pots as planted_pots' => fn ($p) => $p->where('status', 'ditanam'),
                'pots as ready_pots' => fn ($p) => $p->where('status', 'ditanam')->whereNotNull('estimated_harvest_at')->whereDate('estimated_harvest_at', '<=', $today),
                'pots as harvest_pots' => fn ($p) => $p->where('status', 'panen'),
                'pots as damaged_pots' => fn ($p) => $p->where('status', 'rusak'),
                'pots as empty_pots' => fn ($p) => $p->where('status', 'kosong'),
            ]);
        }])->findOrFail($id);

        $barisList = $gh->baris->map(function ($b) {
            $activePlant = PaprikaPot::where('baris_id', $b->id)
                ->where('status', 'ditanam')
                ->whereNotNull('plant_name')
                ->value('plant_name');

            return [
                'id' => $b->id,
                'gh_id' => $b->gh_id,
                'nama_baris' => $b->nama_baris,
                'active_plant' => $activePlant,
                'total_pots' => $b->total_pots,
                'planted_pots' => $b->planted_pots,
                'ready_pots' => $b->ready_pots,
                'harvest_pots' => $b->harvest_pots,
                'damaged_pots' => $b->damaged_pots,
                'empty_pots' => $b->empty_pots,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'gh' => [
                    'id' => $gh->id,
                    'nama_gh' => $gh->nama_gh,
                    'keterangan' => $gh->keterangan,
                ],
                'baris' => $barisList,
            ],
        ]);
    }

    public function detailBaris($id)
    {
        $baris = PaprikaBaris::with(['gh', 'pots' => fn ($q) => $q->orderBy('nomor_pot')])->findOrFail($id);
        $today = Carbon::today();

        $pots = $baris->pots->map(function ($p) use ($today) {
            $isReady = $p->status === 'ditanam'
                && $p->estimated_harvest_at
                && Carbon::parse($p->estimated_harvest_at)->lte($today);

            return [
                'id' => $p->id,
                'nomor_pot' => $p->nomor_pot,
                'status' => $p->status,
                'is_ready' => $isReady,
                'plant_name' => $p->plant_name,
                'planted_at' => $p->planted_at ? Carbon::parse($p->planted_at)->toDateString() : null,
                'estimated_harvest_at' => $p->estimated_harvest_at ? Carbon::parse($p->estimated_harvest_at)->toDateString() : null,
            ];
        });

        $logs = PaprikaLog::whereHas('pot', fn ($q) => $q->where('baris_id', $baris->id))
            ->with('pot')
            ->latest('id')
            ->take(20)
            ->get()
            ->map(fn ($l) => [
                'id' => $l->id,
                'pot_nomor' => $l->pot?->nomor_pot,
                'action_type' => $l->action_type,
                'details' => $l->details,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'baris' => [
                    'id' => $baris->id,
                    'gh_id' => $baris->gh_id,
                    'nama_gh' => $baris->gh?->nama_gh,
                    'nama_baris' => $baris->nama_baris,
                ],
                'stats' => [
                    'total' => $pots->count(),
                    'kosong' => $pots->where('status', 'kosong')->count(),
                    'ditanam' => $pots->where('status', 'ditanam')->count(),
                    'ready' => $pots->where('is_ready', true)->count(),
                    'panen' => $pots->where('status', 'panen')->count(),
                    'rusak' => $pots->where('status', 'rusak')->count(),
                ],
                'pots' => $pots->values(),
                'logs' => $logs,
            ],
        ]);
    }

    public function tanamBaris(Request $request, $id)
    {
        $validated = $request->validate([
            'plant_name' => 'required|string|max:255',
            'planted_at' => 'nullable|date',
            'estimated_harvest_at' => 'required|date',
        ]);

        PaprikaBaris::findOrFail($id);
        $plantedAt = !empty($validated['planted_at'])
            ? Carbon::parse($validated['planted_at'])->toDateString()
            : Carbon::today()->toDateString();
        $estimasi = Carbon::parse($validated['estimated_harvest_at'])->toDateString();

        $count = DB::transaction(function () use ($id, $validated, $plantedAt, $estimasi) {
            $pots = PaprikaPot::where('baris_id', $id)
                ->where('status', '!=', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update([
                'status' => 'ditanam',
                'plant_name' => $validated['plant_name'],
                'planted_at' => $plantedAt,
                'estimated_harvest_at' => $estimasi,
                'updated_at' => now(),
            ]);

            $now = now();
            $rows = array_map(fn ($potId) => [
                'pot_id' => $potId,
                'action_type' => 'tanam',
                'details' => 'Tanam massal ' . $validated['plant_name'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $ids);

            foreach (array_chunk($rows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        if ($count === 0) {
            return response()->json(['success' => false, 'message' => 'Semua pot pada baris ini sudah berstatus ditanam.'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Tanam massal berhasil untuk {$count} pot.",
            'count' => $count,
        ]);
    }

    public function panenBaris(Request $request, $id)
    {
        $validated = $request->validate(['notes' => 'nullable|string|max:500']);
        PaprikaBaris::findOrFail($id);

        $count = DB::transaction(function () use ($id, $validated) {
            $pots = PaprikaPot::where('baris_id', $id)
                ->where('status', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update(['status' => 'panen', 'updated_at' => now()]);

            $now = now();
            $suffix = !empty($validated['notes']) ? ' (' . $validated['notes'] . ')' : '';
            $rows = $pots->map(fn ($p) => [
                'pot_id' => $p->id,
                'action_type' => 'panen',
                'details' => 'Panen massal ' . ($p->plant_name ?? 'Paprika') . $suffix,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        if ($count === 0) {
            return response()->json(['success' => false, 'message' => 'Tidak ada pot ditanam untuk dipanen.'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Panen massal dicatat untuk {$count} pot.",
            'count' => $count,
        ]);
    }

    public function rusakBaris(Request $request, $id)
    {
        $validated = $request->validate(['reason' => 'required|string|max:500']);
        PaprikaBaris::findOrFail($id);

        $count = DB::transaction(function () use ($id, $validated) {
            $pots = PaprikaPot::where('baris_id', $id)
                ->where('status', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update(['status' => 'rusak', 'updated_at' => now()]);

            $now = now();
            $rows = array_map(fn ($potId) => [
                'pot_id' => $potId,
                'action_type' => 'rusak',
                'details' => 'Rusak massal: ' . $validated['reason'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $ids);

            foreach (array_chunk($rows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        if ($count === 0) {
            return response()->json(['success' => false, 'message' => 'Tidak ada pot ditanam untuk dilaporkan rusak.'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "{$count} pot ditandai rusak.",
            'count' => $count,
        ]);
    }

    public function resetBaris($id)
    {
        PaprikaBaris::findOrFail($id);

        $count = DB::transaction(function () use ($id) {
            $pots = PaprikaPot::where('baris_id', $id)
                ->whereIn('status', ['panen', 'rusak', 'ditanam'])
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update([
                'status' => 'kosong',
                'plant_name' => null,
                'planted_at' => null,
                'estimated_harvest_at' => null,
                'updated_at' => now(),
            ]);

            $now = now();
            $rows = array_map(fn ($potId) => [
                'pot_id' => $potId,
                'action_type' => 'kosong',
                'details' => 'Reset kosong massal (siap tanam ulang)',
                'created_at' => $now,
                'updated_at' => $now,
            ], $ids);

            foreach (array_chunk($rows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        return response()->json([
            'success' => true,
            'message' => "{$count} pot dikosongkan untuk tanam ulang.",
            'count' => $count,
        ]);
    }

    public function perawatanBaris(Request $request, $id)
    {
        $validated = $request->validate([
            'action_type' => 'required|in:pupuk,semprot,pemupukan,penyemprotan,Pupuk,Semprot',
            'material_name' => 'required|string|max:255',
            'dose' => 'nullable|string|max:255',
            'date' => 'nullable|date',
            'details' => 'nullable|string|max:500',
        ]);

        $baris = PaprikaBaris::with('gh')->findOrFail($id);
        $rawType = strtolower($validated['action_type']);
        $isPupuk = in_array($rawType, ['pupuk', 'pemupukan']);
        $date = $validated['date'] ?? Carbon::today()->toDateString();
        $dose = $validated['dose'] ?: '-';
        $worker = $request->user()?->name ?? 'Petugas Mobile';

        DB::transaction(function () use ($baris, $isPupuk, $validated, $dose, $date, $worker) {
            if ($isPupuk) {
                PaprikaFertilization::create([
                    'paprika_gh_id' => $baris->gh_id,
                    'paprika_baris_id' => $baris->id,
                    'fertilizer_name' => $validated['material_name'],
                    'dose' => $dose,
                    'date' => $date,
                    'worker_name' => $worker,
                ]);
            } else {
                PaprikaSpraying::create([
                    'paprika_gh_id' => $baris->gh_id,
                    'paprika_baris_id' => $baris->id,
                    'pesticide_name' => $validated['material_name'],
                    'dose' => $dose,
                    'date' => $date,
                    'worker_name' => $worker,
                ]);
            }

            $firstPot = PaprikaPot::where('baris_id', $baris->id)->orderBy('nomor_pot')->first();
            if ($firstPot) {
                $note = !empty($validated['details']) ? ' - ' . $validated['details'] : '';
                PaprikaLog::create([
                    'pot_id' => $firstPot->id,
                    'action_type' => $isPupuk ? 'pupuk' : 'semprot',
                    'details' => "[Baris {$baris->nama_baris}] {$validated['material_name']} ({$dose}) oleh {$worker}{$note}",
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => ($isPupuk ? 'Pemupukan' : 'Penyemprotan') . ' berhasil dicatat.',
        ]);
    }

    public function actionPot(Request $request, $id)
    {
        $validated = $request->validate([
            'action_type' => 'required|in:tanam,pupuk,semprot,panen,rusak,kosong',
            'plant_name' => 'nullable|string|max:255',
            'planted_at' => 'nullable|date',
            'estimated_harvest_at' => 'nullable|date',
            'details' => 'nullable|string|max:500',
        ]);

        $pot = PaprikaPot::findOrFail($id);
        $action = $validated['action_type'];
        $details = $validated['details'] ?? null;

        if ($action === 'tanam') {
            $plantName = !empty($validated['plant_name']) ? $validated['plant_name'] : 'Paprika';
            $plantedAt = !empty($validated['planted_at'])
                ? Carbon::parse($validated['planted_at'])->toDateString()
                : Carbon::today()->toDateString();
            $estimasi = !empty($validated['estimated_harvest_at'])
                ? Carbon::parse($validated['estimated_harvest_at'])->toDateString()
                : Carbon::parse($plantedAt)->addDays(75)->toDateString();

            $pot->update([
                'status' => 'ditanam',
                'plant_name' => $plantName,
                'planted_at' => $plantedAt,
                'estimated_harvest_at' => $estimasi,
            ]);
            $details = $details ?: "Tanam {$plantName}";
        } elseif ($action === 'panen') {
            $pot->update(['status' => 'panen']);
            $details = $details ?: ('Panen ' . ($pot->plant_name ?? 'Pot #' . $pot->nomor_pot));
        } elseif ($action === 'rusak') {
            $pot->update(['status' => 'rusak']);
            $details = $details ?: 'Pot dilaporkan rusak';
        } elseif ($action === 'kosong') {
            $pot->update([
                'status' => 'kosong',
                'plant_name' => null,
                'planted_at' => null,
                'estimated_harvest_at' => null,
            ]);
            $details = $details ?: 'Reset pot menjadi kosong';
        } else {
            $details = $details ?: ucfirst($action);
        }

        PaprikaLog::create([
            'pot_id' => $pot->id,
            'action_type' => $action,
            'details' => $details,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Aksi {$action} pada Pot #{$pot->nomor_pot} berhasil dicatat.",
        ]);
    }
}
